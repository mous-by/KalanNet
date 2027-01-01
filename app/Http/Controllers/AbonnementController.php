<?php

namespace App\Http\Controllers;

use App\Models\Abonnement;
use App\Models\AbonnementOffre;
use App\Models\AbonnementPaiement;
use App\Models\Ecole;
use App\Models\RevendeurOffre;
use App\Services\Abonnements\AbonnementPaymentService;
use App\Support\SubscriptionGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class AbonnementController extends Controller
{
    public function index(AbonnementPaymentService $payments)
    {
        $user = Auth::user();
        $schoolId = session('idEcole') ?: $user->idEcole;

        if (!$this->canManageAbonnements($user)) {
            abort(403);
        }

        $ecole = $schoolId ? Ecole::withoutGlobalScopes()->find($schoolId) : null;
        $allOffres = AbonnementOffre::orderBy('montant')->get();
        // Self-service (réabonnement école) : on exclut les offres à vie (duree_jours = 0, ex: ACHAT),
        // attribuées par le SuperAdmin uniquement, et les offres réservées à l'autre type d'école
        // (public/privé). $allOffres reste complet pour la configuration admin.
        $offres = $allOffres->where('actif', true)->where('duree_jours', '>', 0)
            ->filter(fn (AbonnementOffre $offre) => $this->offreMatchesEcole($offre, $ecole))
            ->values();

        // Le prix affiché à l'école doit être celui qu'elle paiera réellement —
        // le prix de revente de son revendeur s'il y en a un, sinon le catalogue.
        if ($schoolId) {
            $offres->each(function (AbonnementOffre $offre) use ($payments, $schoolId) {
                // Premier paiement (fin de l'essai) : la formule plus les frais d'adhésion.
                $offre->montant_effectif = $payments->montantAPayer((int) $schoolId, $offre);
                // Détail de la somme due, comparé au montant lu sur la photo du reçu.
                $offre->montant_du_detail = $payments->montantDu((int) $schoolId, $offre)['detail'];
            });
        } else {
            $offres->each(fn (AbonnementOffre $offre) => $offre->montant_effectif = (float) $offre->montant);
        }
        $abonnement = Abonnement::with('offre')
            ->where('ecole_id', $schoolId)
            ->orderByDesc('id')
            ->first();
        $paiements = AbonnementPaiement::with('offre')
            ->where('ecole_id', $schoolId)
            ->orderByDesc('id')
            ->limit(12)
            ->get();
        // Reçus de l'école : tous ses paiements validés, le plus récent d'abord.
        $recus = $schoolId ? AbonnementPaiement::with(['offre', 'abonnement'])
            ->where('ecole_id', $schoolId)->where('statut', 'paye')
            ->orderByDesc('paye_at')->orderByDesc('id')->get() : collect();
        $canConfigure = $this->canConfigureAbonnements($user);
        $canReview = $this->canReviewAbonnements($user);
        // Les numéros de dépôt affichés (formulaire + carrousel) sont ceux du
        // revendeur de l'école s'il en a un, sinon ceux de la plateforme.
        $manualModes = $payments->manualModesFor($ecole);
        // Codes QR de dépôt (plateforme) à montrer à l'école, dans le carrousel « Comment payer ».
        $canauxDepot = $payments->canauxDepot($ecole);
        $adminPaiements = collect();
        $canSubmitManual = (bool) $schoolId;
        // Période d'essai : les montants affichés incluent les frais d'adhésion, détaillés à l'écran.
        $fraisAdhesion = $schoolId ? $payments->fraisAdhesionDus((int) $schoolId) : 0.0;
        // Accord de paiement en tranches (cas d'exception) : seule l'école concernée en voit le détail.
        $trancheAdhesion = $schoolId ? \App\Support\Adhesion::tranche(Ecole::withoutGlobalScopes()->find($schoolId)) : null;

        // Un Admin/Gestionnaire d'une école bloquée, sans droit de configuration
        // ni de validation, ne doit voir qu'un écran de réabonnement minimal —
        // pas l'historique complet ni les autres sections de cette page.
        if ($schoolId && !$canConfigure && !$canReview && SubscriptionGate::isBlocked((int) $schoolId)) {
            return view('abonnements.blocked', compact('offres', 'manualModes', 'canauxDepot', 'canSubmitManual', 'fraisAdhesion', 'trancheAdhesion'));
        }

        if ($canReview) {
            $adminPaiements = AbonnementPaiement::with(['offre', 'ecole'])
                ->when(request('status'), fn ($query, $status) => $query->where('statut', $status))
                ->orderByRaw("CASE WHEN statut = 'en_attente' THEN 0 ELSE 1 END")
                ->orderByDesc('id')
                ->limit(80)
                ->get();
        }

        // Frais d'adhésion et ce que paie une nouvelle école (message de bienvenue), réglés par le SupAdmin.
        $tarifsAdhesion = $canConfigure ? [
            'public' => \App\Support\TarifsBienvenue::pour((new Ecole())->forceFill(['statut' => 'public'])),
            'prive' => \App\Support\TarifsBienvenue::pour((new Ecole())->forceFill(['statut' => 'prive'])),
        ] : [];
        // Numéros de dépôt et codes QR de la plateforme, modifiables par le SupAdmin.
        $depotPlateforme = $canConfigure ? \App\Support\CanauxDepot::tous() : null;

        return view('abonnements.index', compact('offres', 'allOffres', 'abonnement', 'paiements', 'canConfigure', 'canReview', 'manualModes', 'canauxDepot', 'recus', 'adminPaiements', 'canSubmitManual', 'tarifsAdhesion', 'fraisAdhesion', 'trancheAdhesion', 'depotPlateforme'));
    }

    public function payer(Request $request, AbonnementPaymentService $payments)
    {
        $user = Auth::user();
        $schoolId = session('idEcole') ?: $user->idEcole;

        if (!$this->canManageAbonnements($user)) {
            abort(403);
        }

        $data = $request->validate([
            'offre_id' => 'required|integer|exists:abonnement_offres,id',
            'fournisseur' => 'required|string|in:' . implode(',', array_keys(AbonnementPaymentService::PROVIDERS)),
            'numero_payeur' => 'nullable|string|max:40',
        ]);

        $offre = AbonnementOffre::where('actif', true)->findOrFail($data['offre_id']);
        // La licence à vie (duree_jours = 0, ex: ACHAT) est attribuée par le SuperAdmin uniquement.
        abort_if($offre->duree_jours <= 0, 422, "Cette offre n'est pas disponible à la souscription en ligne.");
        abort_unless($this->offreMatchesEcole($offre, Ecole::withoutGlobalScopes()->find($schoolId)), 422, "Cette offre n'est pas disponible pour votre type d'école.");
        $paiement = $payments->initiate($schoolId, $offre, $data['fournisseur'], $data['numero_payeur'] ?? null);

        if ($paiement->checkout_url) {
            return redirect()->away($paiement->checkout_url);
        }

        return redirect()->route('abonnements.paiements.show', $paiement->reference)
            ->with('success', 'Paiement initié. Configurez le fournisseur ou validez le callback pour activer automatiquement l’abonnement.');
    }

    public function manualSubmit(Request $request, AbonnementPaymentService $payments)
    {
        $user = Auth::user();
        $schoolId = session('idEcole') ?: $user->idEcole;

        if (!$this->canManageAbonnements($user) || !$schoolId) {
            abort(403);
        }

        // « adhesion » : tranche des frais d'adhésion payée seule (école qui a un accord de paiement en tranches).
        $trancheSeule = $request->input('offre_id') === 'adhesion';
        $data = $request->validate([
            'offre_id' => $trancheSeule ? 'required|string' : 'required|integer|exists:abonnement_offres,id',
            // Seuls les canaux actifs de l'école (réglés par le SupAdmin, ou numéros du revendeur).
            'mode_paiement' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($payments->manualModesFor(Ecole::withoutGlobalScopes()->find($schoolId))))],
            'transaction_ref' => 'nullable|string|max:120',
            'owner_note' => 'nullable|string|max:1000',
            'receipt' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            // Montant lu sur la photo du reçu, chez l'école ; l'école peut contester une lecture fausse.
            'montant_lu' => 'nullable|numeric|min:0|max:100000000',
            'montant_conteste' => 'nullable|boolean',
        ]);
        $data['montant_conteste'] = $request->boolean('montant_conteste');

        if ($trancheSeule) {
            if (!\App\Support\Adhesion::tranche(Ecole::withoutGlobalScopes()->find($schoolId))) {
                return back()->withErrors('Aucune tranche de frais d’adhésion n’est à payer pour votre école.')->withInput();
            }
            // Avant d'enregistrer la photo : un reçu qui montre moins que la somme due est refusé.
            $refus = $payments->refusMontantInsuffisant($payments->montantDu((int) $schoolId, null, true), $data['montant_lu'] ?? null, $data['montant_conteste']);
            if ($refus) {
                return back()->withErrors(['montant_lu' => $refus])->withInput()->with('montant_refuse', true);
            }
            $data['preuve_url'] = $this->storeReceipt($request);
            try {
                $paiement = $payments->initiateTrancheAdhesion((int) $schoolId, $data);
            } catch (RuntimeException $exception) {
                return back()->withErrors($exception->getMessage())->withInput();
            }

            return redirect()->route('abonnements.paiements.show', $paiement->reference)
                ->with('success', 'Paiement reçu. Votre abonnement sera activé dès la confirmation du dépôt.');
        }

        $offre = AbonnementOffre::where('actif', true)->findOrFail($data['offre_id']);
        // La licence à vie (duree_jours = 0, ex: ACHAT) est attribuée par le SuperAdmin uniquement.
        abort_if($offre->duree_jours <= 0, 422, "Cette offre n'est pas disponible à la souscription en ligne.");
        abort_unless($this->offreMatchesEcole($offre, Ecole::withoutGlobalScopes()->find($schoolId)), 422, "Cette offre n'est pas disponible pour votre type d'école.");
        $refus = $payments->refusMontantInsuffisant($payments->montantDu((int) $schoolId, $offre), $data['montant_lu'] ?? null, $data['montant_conteste']);
        if ($refus) {
            return back()->withErrors(['montant_lu' => $refus])->withInput()->with('montant_refuse', true);
        }
        $data['preuve_url'] = $this->storeReceipt($request);

        try {
            $paiement = $payments->initiateManual($schoolId, $offre, $data);
        } catch (RuntimeException $exception) {
            return back()->withErrors($exception->getMessage())->withInput();
        }

        return redirect()->route('abonnements.paiements.show', $paiement->reference)
            ->with('success', 'Paiement reçu. Votre abonnement sera activé dès la confirmation du dépôt.');
    }

    public function paiement($reference)
    {
        $user = Auth::user();
        $schoolId = session('idEcole') ?: $user->idEcole;

        if (!$this->canManageAbonnements($user)) {
            abort(403);
        }

        $paiement = AbonnementPaiement::with(['offre', 'abonnement'])
            ->where('ecole_id', $schoolId)
            ->where('reference', $reference)
            ->firstOrFail();

        return view('abonnements.paiement', compact('paiement'));
    }

    /** Reçu PDF d'un paiement validé : l'école qui a payé, son revendeur ou le SupAdmin. ?telecharger=1 : en fichier. */
    public function recu(Request $request, AbonnementPaiement $paiement, \App\Services\Abonnements\RecuAbonnement $recus)
    {
        $user = Auth::user();
        $schoolId = (int) (session('idEcole') ?: $user->idEcole);
        $autorise = $user->droit === 'SupAdmin'
            || ($user->droit === 'revendeur' && $user->id_revendeur
                && (int) Ecole::withoutGlobalScopes()->whereKey($paiement->ecole_id)->value('id_revendeur') === (int) $user->id_revendeur)
            || ($this->canManageAbonnements($user) && $schoolId === (int) $paiement->ecole_id);
        abort_unless($autorise, 403);
        abort_unless($recus->disponible($paiement), 404, 'Le reçu est disponible une fois le paiement validé.');

        $pdf = $recus->pdf($paiement);

        return $request->boolean('telecharger') ? $pdf->download($recus->nomFichier($paiement)) : $pdf->stream($recus->nomFichier($paiement));
    }

    /** Renvoyer le reçu à l'école (notification et e-mail) : SupAdmin, ou le revendeur pour ses écoles. */
    public function renvoyerRecu(AbonnementPaiement $paiement, \App\Services\Abonnements\RecuAbonnement $recus)
    {
        $user = Auth::user();
        abort_unless($this->canReviewAbonnements($user), 403);
        $this->authorizePaiementReview($user, $paiement);
        if (!$recus->disponible($paiement)) {
            return back()->withErrors('Le reçu n’existe qu’une fois le paiement validé.');
        }

        $bilan = $recus->envoyer($paiement, true);
        if ($bilan['notifications'] === 0) {
            return back()->withErrors('Aucun Admin ni Gestionnaire actif dans cette école : le reçu n’a pas pu être renvoyé.');
        }

        return back()->with('success', 'Reçu n° '.$recus->numero($paiement).' renvoyé à l’école : '.$bilan['notifications'].' notification(s)'
            .($bilan['emails'] ? ' et '.$bilan['emails'].' e-mail(s) avec le PDF.' : ', aucune adresse e-mail valide.'));
    }

    /** Page publique du QR code : le reçu est authentique si la clé correspond au paiement validé. */
    public function verifierRecu(string $numero, string $cle, \App\Services\Abonnements\RecuAbonnement $recus)
    {
        $paiement = $recus->parNumero($numero);
        $d = $paiement && $recus->cleValide($paiement, $cle) ? $recus->donnees($paiement) : null;

        return response()->view('abonnements.recu-verification', ['d' => $d], $d ? 200 : 404);
    }

    public function approvePaiement(Request $request, AbonnementPaiement $paiement, AbonnementPaymentService $payments)
    {
        $user = Auth::user();
        if (!$this->canReviewAbonnements($user)) {
            abort(403);
        }
        $this->authorizePaiementReview($user, $paiement);

        $data = $request->validate([
            'review_note' => 'nullable|string|max:1000',
        ]);

        try {
            $payments->approveManualPayment($paiement, Auth::id(), $data['review_note'] ?? null);
        } catch (RuntimeException $exception) {
            return back()->withErrors($exception->getMessage());
        }

        return back()->with('success', 'Paiement validé avec succès. L’abonnement est activé et le reçu a été envoyé à l’école (notification et e-mail).');
    }

    public function rejectPaiement(Request $request, AbonnementPaiement $paiement, AbonnementPaymentService $payments)
    {
        $user = Auth::user();
        if (!$this->canReviewAbonnements($user)) {
            abort(403);
        }
        $this->authorizePaiementReview($user, $paiement);

        $data = $request->validate([
            'review_note' => 'nullable|string|max:1000',
        ]);

        try {
            $payments->rejectManualPayment($paiement, Auth::id(), $data['review_note'] ?? null);
        } catch (RuntimeException $exception) {
            return back()->withErrors($exception->getMessage());
        }

        return back()->with('success', 'Paiement rejeté.');
    }

    /**
     * SupAdmin reviews pending payments across every school by design (the
     * SupAdmin dashboard's global pending-validations list). But
     * abonnements_validation is an ordinary assignable permission — an
     * Admin/Gestionnaire granted it must only review their OWN school's
     * payments, never one guessed via a foreign AbonnementPaiement id.
     */
    protected function authorizePaiementReview($user, AbonnementPaiement $paiement): void
    {
        if ($user->droit === 'SupAdmin') {
            return;
        }

        // Un revendeur ne valide que les paiements des écoles qu'il a apportées.
        if ($user->droit === 'revendeur') {
            // Autorisé par le SupAdmin, et seulement pour l'argent qu'il a lui-même reçu sur ses numéros.
            abort_unless($this->revendeurPeutValider($user) && $paiement->encaisse_revendeur, 403);
            $ecole = Ecole::withoutGlobalScopes()->find($paiement->ecole_id);
            if ($ecole && $user->id_revendeur && (int) $ecole->id_revendeur === (int) $user->id_revendeur) {
                return;
            }
            abort(403);
        }

        $idEcole = session('idEcole') ?: $user->idEcole;
        if ((int) $paiement->ecole_id !== (int) $idEcole) {
            abort(403);
        }
    }

    /** SupAdmin : annule un paiement payé, et l'abonnement qu'il a créé (motif obligatoire). */
    public function annulerPaiement(Request $request, AbonnementPaiement $paiement, \App\Services\Abonnements\AnnulationAbonnement $annulation)
    {
        abort_unless(Auth::user()?->droit === 'SupAdmin', 403);
        $data = $request->validate(['motif' => 'required|string|min:3|max:255']);
        try {
            $n = $annulation->annulerPaiement($paiement, trim($data['motif']), (int) Auth::id());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Paiement {$paiement->reference} annulé".($paiement->abonnement_id ? ", avec son abonnement" : '')
            .($n > 1 ? " ({$n} paiements)" : '').'. Vous pouvez maintenant le supprimer.');
    }

    /** SupAdmin : supprime un paiement annulé (avec son abonnement annulé et leurs preuves). */
    public function supprimerPaiement(AbonnementPaiement $paiement, \App\Services\Abonnements\AnnulationAbonnement $annulation)
    {
        abort_unless(Auth::user()?->droit === 'SupAdmin', 403);
        try {
            $annulation->supprimerPaiement($paiement);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Paiement {$paiement->reference} supprimé.");
    }

    public function webhook(Request $request, string $provider, AbonnementPaymentService $payments)
    {
        if (!array_key_exists($provider, AbonnementPaymentService::PROVIDERS)) {
            abort(404);
        }

        if (!$payments->verifyWebhook($provider, $request->getContent(), $request->header('Wave-Signature'), $request->header('X-Webhook-Signature'))) {
            return response()->json(['ok' => false, 'message' => 'Signature invalide ou webhook non configuré.'], 401);
        }

        $paiement = $payments->markFromWebhook($provider, $request->all());

        return response()->json([
            'ok' => (bool) $paiement,
            'reference' => $paiement?->reference,
            'status' => $paiement?->statut,
        ]);
    }

    public function storeOffre(Request $request)
    {
        if (!$this->canConfigureAbonnements(Auth::user())) {
            abort(403);
        }

        AbonnementOffre::create($this->validatedOffre($request));

        return back()->with('success', 'Formule d’abonnement créée.');
    }

    public function updateOffre(Request $request, AbonnementOffre $offre)
    {
        if (!$this->canConfigureAbonnements(Auth::user())) {
            abort(403);
        }

        $offre->update($this->validatedOffre($request, $offre->id));

        return back()->with('success', 'Formule d’abonnement mise à jour.');
    }

    /** Frais d'adhésion d'une nouvelle école, publique ou privée (SupAdmin). */
    public function updateFraisAdhesion(Request $request)
    {
        if (!$this->canConfigureAbonnements(Auth::user())) {
            abort(403);
        }
        $data = $request->validate([
            'public' => 'required|integer|min:0|max:100000000',
            'prive' => 'required|integer|min:0|max:100000000',
        ], [], ['public' => 'frais d’adhésion des écoles publiques', 'prive' => 'frais d’adhésion des écoles privées']);

        foreach (['public', 'prive'] as $statut) {
            \Illuminate\Support\Facades\DB::table('frais_adhesion')->updateOrInsert(
                ['statut' => $statut],
                ['montant' => $data[$statut], 'modifie_par' => Auth::id(), 'updated_at' => now()]
            );
        }

        return back()->with('success', 'Frais d’adhésion mis à jour : ils s’appliquent au message de bienvenue des nouvelles écoles.');
    }

    /** Canaux de dépôt de la plateforme (SupAdmin) : numéro ou code marchand, code QR facultatif, actif ou non. */
    public function updateNumerosDepot(Request $request)
    {
        if (!$this->canConfigureAbonnements(Auth::user())) {
            abort(403);
        }
        $canaux = \App\Support\CanauxDepot::CANAUX;
        $regles = ['retirer_qr' => ['nullable', 'array'], 'retirer_qr.*' => [Rule::in(array_keys($canaux))]];
        $messages = [];
        $noms = [];
        foreach ($canaux as $canal => $info) {
            $regles["canaux.$canal.type"] = ['required', Rule::in(array_keys(\App\Support\CanauxDepot::TYPES))];
            $regles["canaux.$canal.valeur"] = ['nullable', 'string', 'max:40', "required_if:canaux.$canal.type,marchand",
                // Numéro : chiffres, espaces, « + » ; code marchand : aussi lettres, « * », « # » et tirets.
                fn ($attribut, $valeur, $echec) => preg_match(
                    $request->input("canaux.$canal.type") === 'marchand' ? '/^[0-9A-Za-z+*# -]*$/' : '/^[0-9+ ]*$/', (string) $valeur
                ) ? null : $echec('Le '.($request->input("canaux.$canal.type") === 'marchand' ? 'code marchand' : 'numéro')." {$info['libelle']} contient des caractères non permis."),
            ];
            $regles["canaux.$canal.actif"] = ['nullable', 'boolean'];
            $regles["qr.$canal"] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
            $messages["canaux.$canal.valeur.required_if"] = "Indiquez le code marchand {$info['libelle']}.";
            $noms["canaux.$canal.valeur"] = ($request->input("canaux.$canal.type") === 'marchand' ? 'code marchand ' : 'numéro ').$info['libelle'];
            $noms["qr.$canal"] = "code QR {$info['libelle']}";
        }
        $request->validate($regles, $messages, $noms);

        if (!collect($canaux)->keys()->contains(fn ($canal) => $request->boolean("canaux.$canal.actif"))) {
            return back()->withInput()->withErrors(['canaux' => 'Gardez au moins un canal actif : sinon les écoles ne savent pas où payer.']);
        }

        \App\Support\CanauxDepot::enregistrer(
            (array) $request->input('canaux', []),
            collect(array_keys($canaux))->mapWithKeys(fn ($canal) => [$canal => $request->file("qr.$canal")])->all(),
            (array) $request->input('retirer_qr', []),
            Auth::id()
        );

        return back()->with('success', 'Canaux de dépôt mis à jour : les écoles ne voient que les canaux actifs (formulaire de paiement et étapes « Comment payer »).');
    }

    public function toggleOffre(AbonnementOffre $offre)
    {
        if (!$this->canConfigureAbonnements(Auth::user())) {
            abort(403);
        }

        $active = !$offre->actif;
        $offre->update(['actif' => $active]);

        return back()->with('success', $active ? 'Formule activée.' : 'Formule désactivée.');
    }

    /**
     * type_ecole_cible = null => offre valable pour tout type d'école, sinon elle
     * doit correspondre au statut (public/prive) de l'école. Et si l'école a été
     * apportée par un revendeur, elle ne doit voir QUE les formules que ce
     * revendeur lui a explicitement ouvertes — jamais le catalogue complet.
     */
    protected function offreMatchesEcole(AbonnementOffre $offre, ?Ecole $ecole): bool
    {
        if ($offre->type_ecole_cible && (!$ecole || $offre->type_ecole_cible !== $ecole->statut)) {
            return false;
        }

        if ($ecole?->id_revendeur) {
            return RevendeurOffre::where('id_revendeur', $ecole->id_revendeur)
                ->where('id_offre', $offre->id)
                ->where('actif', true)
                ->exists();
        }

        return true;
    }

    protected function canManageAbonnements($user): bool
    {
        return in_array($user?->droit, ['SupAdmin', 'Admin', 'Gestionnaire'], true)
            || $user?->userHasAnyPermission(['abonnements_apercu', 'abonnements_paiement']);
    }

    /**
     * Fixer les tarifs des formules est une action plateforme, jamais délégable
     * à un Admin/Gestionnaire d'école — même via la permission
     * 'abonnements_configuration', qui reste dans le catalogue pour ne pas
     * casser d'éventuelles attributions existantes mais n'accorde plus cet
     * accès (le badge "Superadmin" affiché sur cette section doit être exact).
     */
    protected function canConfigureAbonnements($user): bool
    {
        return $user?->droit === 'SupAdmin';
    }

    protected function canReviewAbonnements($user): bool
    {
        if ($user?->droit === 'revendeur') {
            // Un revendeur ne valide les paiements de ses écoles qu'avec l'autorisation du SupAdmin
            // (portée vérifiée par authorizePaiementReview). Le SupAdmin garde toujours le contrôle total.
            return $this->revendeurPeutValider($user);
        }

        return $user?->droit === 'SupAdmin'
            || $user?->userHasPermission('abonnements_validation');
    }

    /** Autorisation accordée par le SupAdmin à ce revendeur (désactivée par défaut). */
    protected function revendeurPeutValider($user): bool
    {
        return $user?->droit === 'revendeur'
            && $user->id_revendeur
            && \App\Support\SchemaExiste::colonne('revendeurs', 'peut_valider_paiements')
            && (bool) \App\Models\Revendeur::whereKey($user->id_revendeur)->where('actif', true)->value('peut_valider_paiements');
    }

    protected function storeReceipt(Request $request): string
    {
        $file = $request->file('receipt');
        $directory = public_path('uploads/subscription_receipts');

        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $filename = \App\Support\FichierTeleverse::nom($file, 'receipt_' . (int) (session('idEcole') ?: Auth::user()->idEcole) . '_' . Str::random(8) . '_', \App\Support\FichierTeleverse::IMAGES, 'receipt');
        $file->move($directory, $filename);

        return '/uploads/subscription_receipts/' . $filename;
    }

    protected function validatedOffre(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'code' => [
                'required',
                'string',
                'max:40',
                Rule::unique('abonnement_offres', 'code')->ignore($ignoreId),
            ],
            'nom' => 'required|string|max:120',
            'description' => 'nullable|string|max:1000',
            // montant=0 et duree_jours=0 autorisés = licence à vie (offre ACHAT).
            'montant' => 'required|numeric|min:0',
            'devise' => 'required|string|max:8',
            'duree_jours' => 'required|integer|min:0|max:3650',
            'type_ecole_cible' => 'nullable|in:public,prive',
            'actif' => 'nullable|boolean',
        ]);

        $data['code'] = strtolower(trim($data['code']));
        $data['devise'] = strtoupper(trim($data['devise']));
        $data['actif'] = $request->boolean('actif');

        return $data;
    }
}
