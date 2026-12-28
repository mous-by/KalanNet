<?php

namespace App\Services\Abonnements;

use App\Models\Abonnement;
use App\Models\AbonnementOffre;
use App\Models\AbonnementPaiement;
use App\Models\AppNotification;
use App\Models\Ecole;
use App\Models\Revendeur;
use App\Models\RevendeurOffre;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class AbonnementPaymentService
{
    public const PROVIDERS = [
        'orange_money' => 'Orange Money',
        'mobile_money' => 'Mobile Money',
        'mobicash' => 'Mobicash',
        'wave' => 'Wave',
    ];

    public const MANUAL_MODES = [
        'Orange Money' => 'Orange Money - 74745669',
        'Wave' => 'Wave - 74745669',
        'MobiCash' => 'MobiCash - 67205736',
    ];

    public const PAYMENT_STATUS_LABELS = [
        'en_attente' => 'En attente',
        'paye' => 'Payé',
        'echec' => 'Échoué',
        'annule' => 'Annulé',
        'rembourse' => 'Remboursé',
    ];

    public function initiate(int $schoolId, AbonnementOffre $offre, string $provider, ?string $payerPhone): AbonnementPaiement
    {
        if (!array_key_exists($provider, self::PROVIDERS)) {
            throw new \InvalidArgumentException('Fournisseur de paiement non supporté.');
        }

        return DB::transaction(function () use ($schoolId, $offre, $provider, $payerPhone) {
            $abonnement = Abonnement::firstOrCreate(
                ['ecole_id' => $schoolId, 'statut' => 'en_attente'],
                ['offre_id' => $offre->id]
            );

            $abonnement->update(['offre_id' => $offre->id]);

            $paiement = AbonnementPaiement::create([
                'abonnement_id' => $abonnement->id,
                'ecole_id' => $schoolId,
                'offre_id' => $offre->id,
                'fournisseur' => $provider,
                'reference' => $this->reference(),
                'numero_payeur' => $payerPhone,
                'montant' => $this->montantAPayer($schoolId, $offre),
                'frais_adhesion' => $this->fraisAdhesionDus($schoolId) ?: null,
            ] + $this->trancheAdhesion($schoolId) + [
                'devise' => $offre->devise,
                'statut' => 'en_attente',
            ]);

            $gateway = $this->callProvider($paiement);
            $paiement->update([
                'reference_fournisseur' => $gateway['provider_reference'] ?? null,
                'checkout_url' => $gateway['checkout_url'] ?? null,
                'payload' => $gateway,
            ]);

            return $paiement;
        });
    }

    public function initiateManual(int $schoolId, AbonnementOffre $offre, array $data): AbonnementPaiement
    {
        if ($this->hasPendingManualPayment($schoolId)) {
            throw new RuntimeException('Une demande en attente existe déjà pour votre école.');
        }

        $paiement = DB::transaction(function () use ($schoolId, $offre, $data) {
            $anchor = Abonnement::create([
                'ecole_id' => $schoolId,
                'offre_id' => $offre->id,
                'statut' => 'en_attente',
            ]);

            return AbonnementPaiement::create([
                'abonnement_id' => $anchor->id,
                'ecole_id' => $schoolId,
                'offre_id' => $offre->id,
                'fournisseur' => $data['mode_paiement'],
                'mode_paiement' => 'MANUEL',
                'reference' => $this->manualReference(),
                'transaction_ref' => $data['transaction_ref'] ?? null,
                'owner_note' => $data['owner_note'] ?? null,
                'preuve_url' => $data['preuve_url'],
                'montant' => $this->montantAPayer($schoolId, $offre),
                'frais_adhesion' => $this->fraisAdhesionDus($schoolId) ?: null,
            ] + $this->trancheAdhesion($schoolId) + self::champsMontantLu($data) + $this->champEncaissement($schoolId) + [
                'devise' => $offre->devise,
                'statut' => 'en_attente',
            ]);
        });
        $this->signalerPaiementAValider($paiement);

        return $paiement;
    }

    /**
     * Si l'école a été apportée par un revendeur qui a ouvert cette formule à
     * son propre prix de revente, ce prix remplace le prix catalogue. Public
     * car aussi utilisé par AbonnementController pour AFFICHER le bon prix
     * dans la liste des formules (pas seulement au moment de facturer).
     */
    /** Frais d'adhésion encore dus par l'école (période d'essai), sinon 0. */
    public function fraisAdhesionDus(int $schoolId): float
    {
        return \App\Support\Adhesion::montant(Ecole::withoutGlobalScopes()->find($schoolId));
    }

    /**
     * École qui a un accord de paiement en tranches : une tranche d'adhésion payée seule, par dépôt avec preuve,
     * sans abonnement (pour ne pas attendre le renouvellement suivant). Validée par le SupAdmin comme les autres.
     */
    public function initiateTrancheAdhesion(int $schoolId, array $data): AbonnementPaiement
    {
        if ($this->hasPendingManualPayment($schoolId)) {
            throw new RuntimeException('Une demande en attente existe déjà pour votre école.');
        }

        $paiement = DB::transaction(function () use ($schoolId, $data) {
            $ecole = Ecole::withoutGlobalScopes()->lockForUpdate()->find($schoolId);
            $tranche = \App\Support\Adhesion::tranche($ecole);
            if (!$tranche) {
                throw new RuntimeException('Aucune tranche de frais d’adhésion n’est à payer pour votre école.');
            }

            return AbonnementPaiement::create([
                'abonnement_id' => null,
                'ecole_id' => $schoolId,
                'offre_id' => null,
                'fournisseur' => $data['mode_paiement'],
                'mode_paiement' => 'MANUEL',
                'reference' => $this->manualReference(),
                'transaction_ref' => $data['transaction_ref'] ?? null,
                'owner_note' => $data['owner_note'] ?? null,
                'preuve_url' => $data['preuve_url'],
                'montant' => $tranche['montant'],
                'frais_adhesion' => $tranche['montant'],
                'adhesion_tranche' => $tranche['numero'].'/'.$tranche['sur'],
                'devise' => 'XOF',
                'statut' => 'en_attente',
            ] + self::champsMontantLu($data) + $this->champEncaissement($schoolId));
        });
        $this->signalerPaiementAValider($paiement);

        return $paiement;
    }

    /**
     * Une preuve de paiement vient d'arriver : notification à ceux qui la valident (les SupAdmin, et le revendeur
     * quand l'école l'a payé sur ses numéros). Elle part aussi en push sur leurs téléphones et ordinateurs, même
     * application fermée, et par e-mail. Une panne ici ne bloque jamais l'envoi de la preuve.
     * Vérifier que les alertes arrivent : « php artisan kalannet:alertes --essai ».
     */
    protected function signalerPaiementAValider(AbonnementPaiement $paiement): void
    {
        try {
            $ecole = Ecole::withoutGlobalScopes()->find($paiement->ecole_id);
            $montant = number_format((float) $paiement->montant, 0, ',', ' ').' '.($paiement->devise ?: 'XOF');
            $objet = $paiement->adhesion_tranche
                ? 'tranche '.$paiement->adhesion_tranche.' des frais d’adhésion'
                : (AbonnementOffre::find($paiement->offre_id)?->nom ?? 'abonnement');
            $message = ($ecole->nomEcole ?? 'Une école').' a envoyé une preuve de paiement de '.$montant.' ('.$objet.', '
                .$paiement->fournisseur.'). À vérifier et valider.';

            $destinataires = User::withoutGlobalScopes()->where('droit', 'SupAdmin')->where('statut', 1)->get()
                ->map(fn ($u) => [$u, route('abonnements.index', [], false)]);
            if ($paiement->encaisse_revendeur && $ecole?->id_revendeur) {
                $destinataires = $destinataires->merge(
                    User::withoutGlobalScopes()->where('droit', 'revendeur')->where('id_revendeur', $ecole->id_revendeur)
                        ->where('statut', 1)->get()->map(fn ($u) => [$u, route('revendeur.dashboard', [], false)])
                );
            }

            $emails = [];
            foreach ($destinataires as [$user, $lien]) {
                AppNotification::create([
                    'user_id' => $user->idUtilisateur,
                    'type' => 'abonnement',
                    'title' => 'Nouveau paiement à valider',
                    'message' => $message,
                    'link' => $lien,
                    'data' => ['event' => 'SUBSCRIPTION_PAYMENT_SUBMITTED', 'paiement_id' => $paiement->id, 'ecole_id' => $paiement->ecole_id],
                ]);
                $email = trim((string) $user->email);
                if (filter_var($email, FILTER_VALIDATE_EMAIL) && !isset($emails[strtolower($email)])) {
                    $emails[strtolower($email)] = new \App\Mail\PaiementAValiderMail(
                        (string) ($user->nomPrenom ?: 'administrateur'), (string) ($ecole->nomEcole ?? 'Une école'), $montant, $objet,
                        (string) $paiement->fournisseur, (string) $paiement->reference, url($lien),
                    );
                }
            }

            // E-mail en plus de la cloche et du push, envoyé après la réponse : l'école n'attend pas le serveur de messagerie.
            if ($emails) {
                app()->terminating(function () use ($emails) {
                    foreach ($emails as $adresse => $mail) {
                        try {
                            \Illuminate\Support\Facades\Mail::to($adresse)->send($mail);
                        } catch (\Throwable $e) {
                            \Illuminate\Support\Facades\Log::warning('Alerte de paiement à valider non envoyée par e-mail : '.$e->getMessage());
                        }
                    }
                });
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Somme due pour une demande de paiement, toujours calculée ici (jamais reprise du navigateur) :
     * la formule (prix du revendeur s'il y en a un) + les frais d'adhésion encore dus (la tranche en cours
     * si l'école a un accord), ou la tranche en cours seule. Avec le détail, pour les messages.
     *
     * @return array{total: float, formule: ?string, prix_formule: float, adhesion: float, tranche: ?array{numero: int, sur: int}, detail: string}
     */
    public function montantDu(int $schoolId, ?AbonnementOffre $offre, bool $trancheSeule = false): array
    {
        $ecole = Ecole::withoutGlobalScopes()->find($schoolId);
        $tranche = \App\Support\Adhesion::tranche($ecole);
        $f = fn ($n) => number_format($n, 0, ',', ' ');

        if ($trancheSeule || !$offre) {
            $montant = $tranche ? (float) $tranche['montant'] : 0.0;

            return [
                'total' => $montant, 'formule' => null, 'prix_formule' => 0.0, 'adhesion' => $montant,
                'tranche' => $tranche ? ['numero' => $tranche['numero'], 'sur' => $tranche['sur']] : null,
                'detail' => $tranche ? 'tranche d’adhésion '.$tranche['numero'].'/'.$tranche['sur'].' : '.$f($montant) : 'frais d’adhésion',
            ];
        }

        $prix = (float) $this->resolveMontant($schoolId, $offre);
        $adhesion = $this->fraisAdhesionDus($schoolId);
        $detail = 'formule '.$offre->nom.' '.$f($prix);
        if ($adhesion > 0) {
            $detail .= $tranche
                ? ' + tranche d’adhésion '.$tranche['numero'].'/'.$tranche['sur'].' : '.$f($adhesion)
                : ' + frais d’adhésion '.$f($adhesion);
        }

        return [
            'total' => $prix + $adhesion, 'formule' => $offre->nom, 'prix_formule' => $prix, 'adhesion' => $adhesion,
            'tranche' => $tranche && $adhesion > 0 ? ['numero' => $tranche['numero'], 'sur' => $tranche['sur']] : null,
            'detail' => $detail,
        ];
    }

    /**
     * Refus d'une demande dont le reçu montre moins que la somme due (sauf si l'école conteste la lecture).
     * Null : la demande peut partir (montant suffisant, non lu, ou contesté).
     */
    public function refusMontantInsuffisant(array $du, $montantLu, bool $conteste): ?string
    {
        if ($montantLu === null || $montantLu === '' || $conteste) {
            return null;
        }
        $lu = (int) round((float) $montantLu);
        $total = (int) round((float) $du['total']);
        if ($lu >= $total) {
            return null;
        }
        $f = fn ($n) => number_format($n, 0, ',', ' ').' FCFA';

        return 'Le reçu montre '.$f($lu).', mais le montant à payer est de '.$f($total).' ('.$du['detail'].'). '
            .'Envoyez le complément ou choisissez la formule qui correspond à votre paiement.';
    }

    /** Qui reçoit l'argent de ce paiement par dépôt : le revendeur (autorisé) ou la plateforme. */
    private function champEncaissement(int $schoolId): array
    {
        if (!\App\Support\SchemaExiste::colonne('abonnement_paiements', 'encaisse_revendeur')) {
            return [];
        }

        return ['encaisse_revendeur' => $this->revendeurEncaisse(Ecole::withoutGlobalScopes()->find($schoolId))];
    }

    /** Champs du contrôle de montant à enregistrer avec la demande. */
    public static function champsMontantLu(array $data): array
    {
        if (!\App\Support\SchemaExiste::colonne('abonnement_paiements', 'montant_lu')) {
            return [];
        }
        $lu = $data['montant_lu'] ?? null;

        return [
            'montant_lu' => ($lu === null || $lu === '') ? null : round((float) $lu),
            'montant_conteste' => (bool) ($data['montant_conteste'] ?? false),
        ];
    }

    /** Tranche d'adhésion comprise dans ce paiement (« 1/3 »), si l'école a un accord de paiement en tranches. */
    private function trancheAdhesion(int $schoolId): array
    {
        if (!\App\Support\SchemaExiste::colonne('abonnement_paiements', 'adhesion_tranche')) {
            return [];
        }
        $tranche = \App\Support\Adhesion::tranche(Ecole::withoutGlobalScopes()->find($schoolId));

        return ['adhesion_tranche' => $tranche ? $tranche['numero'].'/'.$tranche['sur'] : null];
    }

    /** Montant du paiement : la formule, plus les frais d'adhésion au premier paiement (fin de l'essai). */
    public function montantAPayer(int $schoolId, AbonnementOffre $offre): float
    {
        return $this->resolveMontant($schoolId, $offre) + $this->fraisAdhesionDus($schoolId);
    }

    public function resolveMontant(int $schoolId, AbonnementOffre $offre): float
    {
        $ecole = Ecole::withoutGlobalScopes()->find($schoolId);

        if (!$ecole || !$ecole->id_revendeur) {
            return (float) $offre->montant;
        }

        $revendeurOffre = RevendeurOffre::where('id_revendeur', $ecole->id_revendeur)
            ->where('id_offre', $offre->id)
            ->where('actif', true)
            ->first();

        return $revendeurOffre ? (float) $revendeurOffre->montant_revente : (float) $offre->montant;
    }

    /**
     * Canaux de dépôt à montrer à l'école, actifs seulement : ceux réglés par le SupAdmin (numéro ou code marchand,
     * code QR facultatif). Pour l'école d'un revendeur, le numéro du revendeur remplace celui du canal quand il est
     * renseigné (sans code QR) : Orange Money et Wave prennent son numéro Orange/Wave, MobiCash son numéro MobiCash.
     *
     * @return array<string, array{canal: string, libelle: string, mode: string, type: string, valeur: string, qr: ?string, actif: bool}>
     */
    /**
     * L'école paie-t-elle son revendeur ? Seulement s'il est actif et que le SupAdmin l'a autorisé à valider
     * les paiements de ses écoles ; sinon elle paie la plateforme, qui verse ensuite sa commission au revendeur.
     */
    public function revendeurEncaisse(?Ecole $ecole): bool
    {
        if (!$ecole?->id_revendeur || !\App\Support\SchemaExiste::colonne('revendeurs', 'peut_valider_paiements')) {
            return false;
        }

        return (bool) Revendeur::whereKey($ecole->id_revendeur)->where('actif', true)->value('peut_valider_paiements');
    }

    public function canauxDepot(?Ecole $ecole): array
    {
        // Numéros du revendeur seulement s'il encaisse lui-même (autorisation du SupAdmin).
        $revendeur = $this->revendeurEncaisse($ecole) ? Revendeur::find($ecole->id_revendeur) : null;
        $numerosRevendeur = [
            'orange_money' => $revendeur?->numero_orange_wave,
            'wave' => $revendeur?->numero_orange_wave,
            'mobicash' => $revendeur?->numero_mobicash,
        ];

        $canaux = [];
        foreach (\App\Support\CanauxDepot::tous() as $canal => $info) {
            $numero = trim((string) ($numerosRevendeur[$canal] ?? ''));
            if ($numero !== '') {
                $canaux[$canal] = ['type' => 'numero', 'valeur' => $numero, 'qr' => null, 'actif' => true] + $info;
            } elseif ($info['actif'] && ($info['valeur'] !== '' || $info['qr'])) {
                $canaux[$canal] = $info;
            }
        }

        return $canaux;
    }

    /**
     * Ancien format (orange_wave, mobicash), gardé pour les versions de l'application mobile qui le lisent :
     * la valeur du premier canal actif de chaque groupe, vide sinon.
     */
    public function manualPaymentNumbers(?Ecole $ecole): array
    {
        $canaux = $this->canauxDepot($ecole);

        return [
            'orange_wave' => $canaux['orange_money']['valeur'] ?? $canaux['wave']['valeur'] ?? '',
            'mobicash' => $canaux['mobicash']['valeur'] ?? '',
        ];
    }

    /**
     * Choix du sélecteur « Canal de transfert » : les canaux actifs de l'école, avec leur numéro ou code marchand,
     * pour que le formulaire et les étapes « Comment payer » ne se contredisent jamais.
     */
    public function manualModesFor(?Ecole $ecole): array
    {
        return collect($this->canauxDepot($ecole))
            ->mapWithKeys(fn ($canal) => [$canal['mode'] => \App\Support\CanauxDepot::libelleMode($canal)])
            ->all();
    }

    public function hasPendingManualPayment(int $schoolId): bool
    {
        return AbonnementPaiement::query()
            ->where('ecole_id', $schoolId)
            ->where('mode_paiement', 'MANUEL')
            ->where('statut', 'en_attente')
            ->exists();
    }

    public function approveManualPayment(AbonnementPaiement $paiement, int $reviewerId, ?string $reviewNote = null): AbonnementPaiement
    {
        if ($paiement->statut !== 'en_attente') {
            throw new RuntimeException('Seuls les paiements en attente peuvent être validés.');
        }

        $valide = DB::transaction(function () use ($paiement, $reviewerId, $reviewNote) {
            $paiement->loadMissing('offre');

            // Tranche d'adhésion payée seule : aucun abonnement à créer ni prolonger.
            if (!$paiement->offre_id) {
                $this->adhesionReglee($paiement);
                $paiement->update(array_merge([
                    'statut' => 'paye',
                    'review_note' => $reviewNote,
                    'reviewed_by' => $reviewerId,
                    'reviewed_at' => now(),
                    'paye_at' => now(),
                ], $this->reversementFieldsFor($paiement)));

                return $paiement->fresh();
            }

            $start = now()->startOfDay();
            $latestEnd = Abonnement::query()
                ->where('ecole_id', $paiement->ecole_id)
                ->where('statut', 'actif')
                ->whereNotNull('fin_at')
                ->max('fin_at');

            if ($latestEnd && Carbon::parse($latestEnd)->isFuture()) {
                $start = Carbon::parse($latestEnd)->startOfDay();
            }

            // duree_jours <= 0 (ex: offre ACHAT) => licence à vie : pas de date de fin.
            $dureeJours = (int) $paiement->offre->duree_jours;
            $end = $dureeJours > 0 ? $start->copy()->addDays($dureeJours) : null;

            $abonnement = Abonnement::create([
                'ecole_id' => $paiement->ecole_id,
                'offre_id' => $paiement->offre_id,
                'statut' => 'actif',
                'debut_at' => $start,
                'fin_at' => $end,
                'dernier_paiement_id' => $paiement->id,
            ]);

            $this->adhesionReglee($paiement);
            $paiement->update(array_merge([
                'abonnement_id' => $abonnement->id,
                'statut' => 'paye',
                'review_note' => $reviewNote,
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
                'paye_at' => now(),
            ], $this->reversementFieldsFor($paiement)));

            return $paiement->fresh();
        });

        // Reçu envoyé tout de suite à l'école (notification et e-mail), une fois la validation enregistrée.
        app(RecuAbonnement::class)->envoyer($valide);

        return $valide;
    }

    /**
     * Quand un paiement d'une école apportée par un revendeur passe "payé",
     * l'argent est allé chez le revendeur (ses propres numéros de dépôt) — le
     * développeur reste créancier du prix de gros tant que ce n'est pas
     * marqué reversé. N'a d'effet que si l'école a un revendeur ; sinon []
     * (le paiement va directement au développeur, rien à suivre).
     */
    private function reversementFieldsFor(AbonnementPaiement $paiement): array
    {
        $ecole = Ecole::withoutGlobalScopes()->find($paiement->ecole_id);
        if (!$ecole || !$ecole->id_revendeur) {
            return [];
        }

        // Payé à la plateforme (revendeur non autorisé) : la plateforme doit au revendeur sa commission,
        // un pourcentage réglé par le SupAdmin, sur le total payé (frais d'adhésion compris).
        if (\App\Support\SchemaExiste::colonne('abonnement_paiements', 'encaisse_revendeur') && !$paiement->encaisse_revendeur) {
            $pourcent = (float) Revendeur::whereKey($ecole->id_revendeur)->value('commission_pourcent');
            $commission = round(max(0, (float) $paiement->montant) * $pourcent / 100);

            return $commission > 0 ? ['commission_revendeur' => $commission, 'commission_statut' => 'a_verser'] : [];
        }

        // Payé au revendeur sur ses numéros : il reverse à la plateforme le prix de gros et les frais d'adhésion.
        return [
            'montant_du_developpeur' => (float) ($paiement->offre->montant ?? 0) + (float) ($paiement->frais_adhesion ?? 0),
            'reverse_statut' => 'en_attente',
        ];
    }

    /**
     * Paiement validé : l'école a réglé ses frais d'adhésion et sort de la période d'essai. Avec un accord de
     * paiement en tranches, chaque paiement qui comprend une tranche la compte ; l'adhésion n'est réglée qu'à la dernière.
     */
    private function adhesionReglee(AbonnementPaiement $paiement): void
    {
        if (!\App\Support\SchemaExiste::colonne('ecole', 'adhesion_payee')) {
            return;
        }
        $ecole = Ecole::withoutGlobalScopes()->lockForUpdate()->find($paiement->ecole_id);
        $tranche = \App\Support\Adhesion::tranche($ecole);
        if (!$tranche) {
            Ecole::withoutGlobalScopes()->where('idEcole', $paiement->ecole_id)->update(['adhesion_payee' => true]);

            return;
        }
        $verse = (float) ($paiement->frais_adhesion ?? 0);
        if ($verse <= 0) {
            return; // paiement demandé avant l'accord ou sans adhésion : aucune tranche réglée
        }
        $payees = (int) $ecole->adhesion_tranches_payees + 1;
        // Un paiement qui couvre tout le reste (demandé avant l'accord, par exemple) solde l'adhésion.
        $solde = $payees >= $tranche['sur'] || $verse >= $tranche['reste'];
        Ecole::withoutGlobalScopes()->where('idEcole', $ecole->idEcole)->update([
            'adhesion_tranches_payees' => $solde ? $tranche['sur'] : $payees,
            'adhesion_payee' => $solde,
        ]);
    }

        public function rejectManualPayment(AbonnementPaiement $paiement, int $reviewerId, ?string $reviewNote = null): AbonnementPaiement
    {
        if ($paiement->statut !== 'en_attente') {
            throw new RuntimeException('Seuls les paiements en attente peuvent être rejetés.');
        }

        $paiement->update([
            'statut' => 'echec',
            'review_note' => $reviewNote,
            'reviewed_by' => $reviewerId,
            'reviewed_at' => now(),
        ]);

        return $paiement->fresh();
    }

    public static function statusLabel(?string $status): string
    {
        return self::PAYMENT_STATUS_LABELS[$status] ?? ucfirst((string) $status);
    }

    public function markAsPaid(AbonnementPaiement $paiement, array $payload = []): AbonnementPaiement
    {
        if ($paiement->statut === 'paye') {
            return $paiement;
        }

        $paye = DB::transaction(function () use ($paiement, $payload) {
            $paiement->loadMissing('offre', 'abonnement');
            $start = now();
            $currentEnd = $paiement->abonnement?->fin_at;

            if ($currentEnd && $currentEnd->isFuture()) {
                $start = $currentEnd->copy();
            }

            // duree_jours <= 0 (ex: offre ACHAT) => licence à vie : pas de date de fin.
            $dureeJours = (int) $paiement->offre->duree_jours;
            $end = $dureeJours > 0 ? Carbon::parse($start)->addDays($dureeJours) : null;

            $abonnement = $paiement->abonnement ?: Abonnement::create([
                'ecole_id' => $paiement->ecole_id,
                'offre_id' => $paiement->offre_id,
                'statut' => 'actif',
            ]);

            $this->adhesionReglee($paiement);
            $paiement->update(array_merge([
                'statut' => 'paye',
                'paye_at' => now(),
                'payload' => array_merge($paiement->payload ?? [], ['confirmation' => $payload]),
            ], $this->reversementFieldsFor($paiement)));

            $abonnement->update([
                'offre_id' => $paiement->offre_id,
                'statut' => 'actif',
                'debut_at' => $abonnement->debut_at ?: now(),
                'fin_at' => $end,
                'dernier_paiement_id' => $paiement->id,
            ]);

            return $paiement->fresh();
        });

        app(RecuAbonnement::class)->envoyer($paye);

        return $paye;
    }

    public function markFromWebhook(string $provider, array $payload): ?AbonnementPaiement
    {
        $reference = $payload['reference']
            ?? $payload['external_reference']
            ?? $payload['transaction_reference']
            ?? data_get($payload, 'data.client_reference')
            ?? data_get($payload, 'data.custom_fields.reference')
            ?? null;

        $providerReference = $payload['provider_reference']
            ?? $payload['transaction_id']
            ?? data_get($payload, 'data.id')
            ?? data_get($payload, 'data.transaction_id')
            ?? null;

        if (!$reference && !$providerReference) {
            return null;
        }

        $paiement = AbonnementPaiement::query()
            ->where('fournisseur', $provider)
            ->where(function ($query) use ($reference, $providerReference) {
                if ($reference) {
                    $query->where('reference', $reference);
                }
                if ($providerReference) {
                    $method = $reference ? 'orWhere' : 'where';
                    $query->{$method}('reference_fournisseur', $providerReference);
                }
            })
            ->first();

        if (!$paiement) {
            return null;
        }

        $status = strtolower((string) ($payload['status'] ?? $payload['statut'] ?? data_get($payload, 'data.payment_status') ?? $payload['type'] ?? ''));
        $eventType = strtolower((string) ($payload['type'] ?? ''));
        $checkoutStatus = strtolower((string) data_get($payload, 'data.checkout_status', ''));
        $paid = in_array($status, ['success', 'succeeded', 'paid', 'paye', 'merchant.payment_received'], true)
            || ($eventType === 'checkout.session.completed' && $checkoutStatus === 'complete')
            || (bool) ($payload['paid'] ?? false);

        if ($paid) {
            return $this->markAsPaid($paiement, $payload);
        }

        $paiement->update([
            'statut' => in_array($status, ['failed', 'cancelled', 'canceled', 'annule', 'error'], true)
                || $eventType === 'checkout.session.payment_failed'
                    ? 'echec'
                    : $paiement->statut,
            'payload' => array_merge($paiement->payload ?? [], ['webhook' => $payload]),
        ]);

        return $paiement->fresh();
    }

    private function callProvider(AbonnementPaiement $paiement): array
    {
        if ($paiement->fournisseur === 'wave') {
            return $this->callWave($paiement);
        }

        $provider = $paiement->fournisseur;
        $baseUrl = rtrim((string) config("services.abonnements.{$provider}.endpoint"), '/');
        $token = config("services.abonnements.{$provider}.token");

        $payload = [
            'reference' => $paiement->reference,
            'amount' => (float) $paiement->montant,
            'currency' => $paiement->devise,
            'payer_phone' => $paiement->numero_payeur,
            'success_url' => route('abonnements.paiements.show', $paiement->reference),
            'error_url' => route('abonnements.paiements.show', $paiement->reference),
            'callback_url' => route('abonnements.webhook', $provider),
            'description' => 'Abonnement KalanNet',
            'custom_fields' => [
                'reference' => $paiement->reference,
                'ecole_id' => (string) $paiement->ecole_id,
            ],
        ];

        if (!$baseUrl || !$token) {
            return [
                'mode' => 'configuration_manquante',
                'message' => 'Configurez le endpoint et le token du fournisseur pour activer le paiement automatique.',
                'request' => $payload,
            ];
        }

        $response = Http::withToken($token)
            ->acceptJson()
            ->post($baseUrl, $payload);

        $json = $response->json() ?: [];

        return [
            'mode' => 'api',
            'http_status' => $response->status(),
            'provider_reference' => $json['id'] ?? $json['reference'] ?? $json['transaction_id'] ?? null,
            'checkout_url' => $json['checkout_url'] ?? $json['payment_url'] ?? $json['url'] ?? null,
            'response' => $json,
            'request' => $payload,
        ];
    }

    /**
     * Le webhook est public : sans preuve que l'appel vient de l'opérateur, n'importe qui pourrait marquer payé un
     * paiement dont il connaît la référence (affichée à l'école qui l'a lancé). Aucun secret configuré = webhook refusé.
     *
     *  - Wave : en-tête Wave-Signature (t=…, v1=HMAC-SHA256 de « t + corps »), secret ABONNEMENT_WAVE_WEBHOOK_SECRET ;
     *  - autres opérateurs : en-tête X-Webhook-Signature = HMAC-SHA256 du corps brut, secret
     *    ABONNEMENT_{OPERATEUR}_WEBHOOK_SECRET (à convenir avec l'opérateur lors de son branchement).
     */
    public function verifyWebhook(string $provider, string $rawBody, ?string $waveSignature, ?string $signature): bool
    {
        if ($provider === 'wave') {
            return $this->verifyWaveWebhookSignature($rawBody, $waveSignature);
        }

        $secret = (string) config("services.abonnements.{$provider}.webhook_secret");
        if ($secret === '' || !$signature) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower(trim($signature)));
    }

    public function verifyWaveWebhookSignature(string $rawBody, ?string $header): bool
    {
        $secret = config('services.abonnements.wave.webhook_secret');

        if (!$secret) {
            return false;
        }

        $parts = collect(explode(',', $header ?: ''))
            ->mapWithKeys(function ($part) {
                [$key, $value] = array_pad(explode('=', trim($part), 2), 2, null);

                return $key ? [$key => $value] : [];
            });

        $timestamp = (int) $parts->get('t');
        $signature = (string) $parts->get('v1');

        if (!$timestamp || !$signature) {
            return false;
        }

        if (abs(time() - $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . $rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    private function callWave(AbonnementPaiement $paiement): array
    {
        $token = config('services.abonnements.wave.token');
        $endpoint = config('services.abonnements.wave.endpoint') ?: 'https://api.wave.com/v1/checkout/sessions';

        $payload = [
            'amount' => $this->formatAmountForWave($paiement),
            'currency' => strtoupper($paiement->devise),
            'client_reference' => $paiement->reference,
            'success_url' => route('abonnements.paiements.show', $paiement->reference),
            'error_url' => route('abonnements.paiements.show', $paiement->reference),
        ];

        if ($paiement->numero_payeur) {
            $payload['restrict_payer_mobile'] = $this->normalizePhone($paiement->numero_payeur, $paiement->ecole);
        }

        if (config('services.abonnements.wave.aggregated_merchant_id')) {
            $payload['aggregated_merchant_id'] = config('services.abonnements.wave.aggregated_merchant_id');
        }

        if (!$token) {
            return [
                'mode' => 'configuration_manquante',
                'message' => 'Configurez ABONNEMENT_WAVE_API_KEY pour activer Wave Checkout.',
                'request' => $payload,
            ];
        }

        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            throw new RuntimeException('Impossible de préparer la requête Wave.');
        }

        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        if (config('services.abonnements.wave.signing_secret')) {
            $timestamp = time();
            $headers['Wave-Signature'] = 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . $body, config('services.abonnements.wave.signing_secret'));
        }

        $response = Http::withHeaders($headers)
            ->timeout(10)
            ->withBody($body, 'application/json')
            ->post($endpoint);

        $json = $response->json() ?: [];

        return [
            'mode' => 'wave_checkout',
            'http_status' => $response->status(),
            'provider_reference' => $json['id'] ?? null,
            'checkout_url' => $json['wave_launch_url'] ?? null,
            'response' => $json,
            'request' => $payload,
        ];
    }

    private function formatAmountForWave(AbonnementPaiement $paiement): string
    {
        if (strtoupper($paiement->devise) === 'XOF') {
            return (string) (int) round((float) $paiement->montant);
        }

        return number_format((float) $paiement->montant, 2, '.', '');
    }

    private function normalizePhone(string $phone, ?Ecole $ecole = null): string
    {
        $phone = preg_replace('/\s+/', '', $phone) ?: $phone;

        if (str_starts_with($phone, '+')) {
            return $phone;
        }

        if (str_starts_with($phone, '00')) {
            return '+' . substr($phone, 2);
        }

        // Numero local sans indicatif : on prefixe celui du pays de l'ecole
        // qui paie (Mali par defaut si non resolu, comme avant).
        $indicatif = \App\Support\Devise::resolvePays($ecole)->indicatif_telephone;

        return $indicatif . ltrim($phone, '0');
    }

    private function reference(): string
    {
        return 'ABN-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(6));
    }

    private function manualReference(): string
    {
        return 'SUB-' . now()->format('Ymd') . '-' . Str::upper(Str::random(8));
    }
}
