<?php

namespace App\Services\TenueScolaire;

use App\Models\Caisse;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Encaissement;
use App\Models\User;
use App\Support\AnneeAffichee;
use App\Support\ProfilEcole;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tenue scolaire (établissements privés), version simple :
 * - un prix de tenue par classe (pas de stock, pas de tailles) ;
 * - on encaisse pour un élève : la première fois, sa « vente » est créée au prix de sa classe ; ensuite chaque
 *   paiement diminue le reste (une ou plusieurs fois, reçu à chaque fois) ;
 * - l'argent reçu va dans la caisse Tenue (créée toute seule au premier paiement ; recettes seulement) ;
 * - la personne qui vend verse dans la grande caisse ; le versement reste en attente jusqu'à ce que la grande caisse
 *   confirme l'avoir reçu : c'est alors seulement qu'il y entre (encaissement + solde de la caisse).
 *
 * Solde de la caisse Tenue = paiements reçus − versements en attente ou confirmés (un versement refusé ou annulé y
 * revient). Les anciennes ventes par article restent lisibles.
 */
class TenueScolaire
{
    public const TYPE_ENCAISSEMENT = 'Versement tenue scolaire';

    public static function concerne(?Ecole $ecole): bool
    {
        return ProfilEcole::estPrive($ecole);
    }

    // ───────────── Prix par classe ─────────────

    /** @return array<int, float> [id_classe => prix] */
    public function tarifs(int $idEcole): array
    {
        return DB::table('tenues_tarifs')->where('id_ecole', $idEcole)->pluck('prix', 'id_classe')->map(fn ($p) => (float) $p)->all();
    }

    /** @param array<int|string, mixed> $prix [id_classe => prix] ; vide = pas de tenue pour cette classe */
    public function enregistrerTarifs(int $idEcole, array $prix): int
    {
        $classes = DB::table('classe')->where('idEcole', $idEcole)->pluck('id_classe')->map(fn ($i) => (int) $i)->flip();
        $n = 0;
        foreach ($prix as $idClasse => $valeur) {
            $idClasse = (int) $idClasse;
            if (!$classes->has($idClasse)) {
                continue;
            }
            $valeur = trim(str_replace([' ', "\u{a0}", "\u{202f}"], '', (string) $valeur));
            if ($valeur === '' || (float) $valeur <= 0) {
                DB::table('tenues_tarifs')->where('id_ecole', $idEcole)->where('id_classe', $idClasse)->delete();
                continue;
            }
            DB::table('tenues_tarifs')->updateOrInsert(['id_ecole' => $idEcole, 'id_classe' => $idClasse],
                ['prix' => round((float) $valeur, 2), 'updated_at' => now(), 'created_at' => now()]);
            $n++;
        }

        return $n;
    }

    // ───────────── Ventes et paiements ─────────────

    /** Vente en cours (non annulée) de l'élève pour l'année. */
    public function venteEnCours(int $idEcole, int $idEleve, ?int $idAnnee): ?object
    {
        return DB::table('tenues_ventes')->where('id_ecole', $idEcole)->where('id_eleve', $idEleve)
            ->when($idAnnee, fn ($q) => $q->where('id_annee', $idAnnee))->where('statut', 'active')->orderByDesc('id')->first();
    }

    /**
     * Encaisse pour un élève : crée sa vente au prix de sa classe si elle n'existe pas encore, puis enregistre le
     * paiement (0 = la tenue est donnée, le parent paiera plus tard).
     *
     * @return array{vente: int, paiement: ?int}
     */
    public function encaisser(int $idEcole, Eleve $eleve, float $montant, User $user): array
    {
        if ((int) $eleve->id_ecole !== $idEcole) {
            throw ValidationException::withMessages(['eleves' => 'Élève introuvable.']);
        }
        $montant = round($montant, 2);
        if ($montant < 0) {
            throw ValidationException::withMessages(['eleves' => 'Le montant ne peut pas être négatif.']);
        }

        return DB::transaction(function () use ($idEcole, $eleve, $montant, $user) {
            DB::table('eleve')->where('id_eleve', $eleve->id_eleve)->lockForUpdate()->first();
            $vente = $this->venteEnCours($idEcole, (int) $eleve->id_eleve, $eleve->id_annee ? (int) $eleve->id_annee : null);
            if (!$vente) {
                $prix = $this->tarifs($idEcole)[(int) $eleve->id_classe] ?? null;
                if (!$prix) {
                    throw ValidationException::withMessages(['eleves' => 'Fixez d\'abord le prix de la tenue de sa classe.']);
                }
                $idVente = (int) DB::table('tenues_ventes')->insertGetId([
                    'id_ecole' => $idEcole, 'id_annee' => $eleve->id_annee, 'id_eleve' => $eleve->id_eleve, 'id_classe' => $eleve->id_classe,
                    'montant_total' => $prix, 'statut' => 'active', 'id_utilisateur' => $user->idUtilisateur, 'date_vente' => now()->toDateString(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $nomClasse = (string) DB::table('classe')->where('id_classe', $eleve->id_classe)->value('nom_classe');
                DB::table('tenues_ventes_lignes')->insert(['id_vente' => $idVente, 'id_article' => null,
                    'libelle' => 'Tenue scolaire'.($nomClasse !== '' ? ' — '.$nomClasse : ''), 'quantite' => 1, 'prix_unitaire' => $prix, 'montant' => $prix]);
                $vente = DB::table('tenues_ventes')->where('id', $idVente)->first();
            }
            if ($montant == 0) {
                return ['vente' => (int) $vente->id, 'paiement' => null];
            }
            $reste = round((float) $vente->montant_total - $this->paye((int) $vente->id), 2);
            if ($reste <= 0) {
                throw ValidationException::withMessages(['eleves' => 'La tenue est déjà entièrement payée.']);
            }
            if ($montant > $reste) {
                throw ValidationException::withMessages(['eleves' => 'Le montant dépasse le reste à payer ('.number_format($reste, 0, ',', ' ').').']);
            }

            return ['vente' => (int) $vente->id, 'paiement' => $this->insererPaiement($idEcole, $vente, $montant, $user)];
        });
    }

    /**
     * Encaissement pour plusieurs élèves d'une classe, tout ou rien : si un élève bloque, rien n'est enregistré et le
     * message dit lequel.
     *
     * @param array<int, array{eleve: Eleve, montant: float}> $lignes
     * @return array<int, array{vente: int, paiement: ?int}>
     */
    public function encaisserPlusieurs(int $idEcole, array $lignes, User $user): array
    {
        if ($lignes === []) {
            throw ValidationException::withMessages(['eleves' => 'Cochez au moins un élève.']);
        }

        return DB::transaction(function () use ($idEcole, $lignes, $user) {
            $resultats = [];
            foreach ($lignes as $l) {
                try {
                    $resultats[] = $this->encaisser($idEcole, $l['eleve'], $l['montant'], $user);
                } catch (ValidationException $e) {
                    $nom = trim($l['eleve']->prenom_eleve.' '.$l['eleve']->nom_eleve);
                    throw ValidationException::withMessages(['eleves' => $nom.' : '.collect($e->errors())->flatten()->first().' Rien n\'a été enregistré.']);
                }
            }

            return $resultats;
        });
    }

    /** Montant payé (paiements non annulés) d'une vente. */
    public function paye(int $idVente): float
    {
        return (float) DB::table('tenues_paiements')->where('id_vente', $idVente)->where('statut', 'paye')->sum('montant');
    }

    /** Paiement d'une vente depuis sa fiche. */
    public function payer(int $idEcole, int $idVente, float $montant, User $user): int
    {
        return DB::transaction(function () use ($idEcole, $idVente, $montant, $user) {
            $vente = DB::table('tenues_ventes')->where('id_ecole', $idEcole)->where('id', $idVente)->lockForUpdate()->first();
            if (!$vente || $vente->statut !== 'active') {
                throw ValidationException::withMessages(['montant' => 'Vente introuvable ou annulée.']);
            }
            $reste = round((float) $vente->montant_total - $this->paye($idVente), 2);
            if ($montant <= 0 || $montant > $reste) {
                throw ValidationException::withMessages(['montant' => 'Le montant doit être compris entre 1 et le reste à payer ('.number_format($reste, 0, ',', ' ').').']);
            }

            return $this->insererPaiement($idEcole, $vente, round($montant, 2), $user);
        });
    }

    /** Paiement reçu dans la caisse Tenue (créée au premier paiement). */
    private function insererPaiement(int $idEcole, object $vente, float $montant, User $user): int
    {
        $this->verrouiller($idEcole, $user);

        return (int) DB::table('tenues_paiements')->insertGetId(['id_ecole' => $idEcole, 'id_vente' => $vente->id, 'montant' => $montant,
            'date_paiement' => now()->toDateString(), 'statut' => 'paye', 'id_utilisateur' => $user->idUtilisateur,
            'created_at' => now(), 'updated_at' => now()]);
    }

    /** Annule un paiement (erreur de saisie) : possible tant que l'argent est encore dans la caisse Tenue. */
    public function annulerPaiement(int $idEcole, int $idPaiement, string $motif, User $user): void
    {
        DB::transaction(function () use ($idEcole, $idPaiement, $motif, $user) {
            $this->verrouiller($idEcole, $user);
            $p = DB::table('tenues_paiements')->where('id_ecole', $idEcole)->where('id', $idPaiement)->lockForUpdate()->first();
            if (!$p || $p->statut !== 'paye') {
                throw ValidationException::withMessages(['motif' => 'Paiement introuvable ou déjà annulé.']);
            }
            if ((float) $p->montant > $this->soldes($idEcole)['solde']) {
                throw ValidationException::withMessages(['motif' => 'Cet argent a déjà été versé dans la grande caisse : le paiement ne peut plus être annulé ici.']);
            }
            DB::table('tenues_paiements')->where('id', $idPaiement)->update(['statut' => 'annule', 'motif_annulation' => mb_substr(trim($motif), 0, 255), 'updated_at' => now()]);
        });
    }

    /** Annule une vente sans paiement en cours (anciennes ventes par article : les articles reviennent en stock). */
    public function annulerVente(int $idEcole, int $idVente, string $motif, User $user): void
    {
        DB::transaction(function () use ($idEcole, $idVente, $motif, $user) {
            $vente = DB::table('tenues_ventes')->where('id_ecole', $idEcole)->where('id', $idVente)->lockForUpdate()->first();
            if (!$vente || $vente->statut !== 'active') {
                throw ValidationException::withMessages(['motif' => 'Vente introuvable ou déjà annulée.']);
            }
            if ($this->paye($idVente) > 0) {
                throw ValidationException::withMessages(['motif' => 'Annulez d\'abord les paiements de cette vente.']);
            }
            foreach (DB::table('tenues_ventes_lignes')->where('id_vente', $idVente)->whereNotNull('id_article')->get() as $l) {
                DB::table('tenues_articles')->where('id_ecole', $idEcole)->where('id', $l->id_article)->increment('stock', $l->quantite);
                DB::table('tenues_mouvements_stock')->insert(['id_ecole' => $idEcole, 'id_article' => $l->id_article, 'quantite' => $l->quantite,
                    'type' => 'annulation', 'id_vente' => $idVente, 'motif' => mb_substr(trim($motif), 0, 255), 'id_utilisateur' => $user->idUtilisateur,
                    'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('tenues_ventes')->where('id', $idVente)->update(['statut' => 'annulee', 'motif_annulation' => mb_substr(trim($motif), 0, 255), 'updated_at' => now()]);
        });
    }

    // ───────────── Caisse Tenue ─────────────

    public function caisse(int $idEcole): ?object
    {
        return DB::table('tenues_caisses')->where('id_ecole', $idEcole)->first();
    }

    /** @return array{recu: float, verse: float, en_attente: float, solde: float} */
    public function soldes(int $idEcole): array
    {
        $recu = (float) DB::table('tenues_paiements')->where('id_ecole', $idEcole)->where('statut', 'paye')->sum('montant');
        $verse = (float) DB::table('tenues_versements')->where('id_ecole', $idEcole)->where('statut', 'confirme')->sum('montant');
        $attente = (float) DB::table('tenues_versements')->where('id_ecole', $idEcole)->where('statut', 'en_attente')->sum('montant');

        return ['recu' => $recu, 'verse' => $verse, 'en_attente' => $attente, 'solde' => round($recu - $verse - $attente, 2)];
    }

    /** Verrou de l'école sur la caisse Tenue, créée si elle n'existe pas encore (pas d'étape « créer la caisse »). */
    private function verrouiller(int $idEcole, ?User $user = null): object
    {
        $caisse = DB::table('tenues_caisses')->where('id_ecole', $idEcole)->lockForUpdate()->first();
        if (!$caisse) {
            DB::table('tenues_caisses')->insertOrIgnore(['id_ecole' => $idEcole, 'libelle' => 'Caisse Tenue scolaire', 'cree_par' => $user?->idUtilisateur,
                'created_at' => now(), 'updated_at' => now()]);
            $caisse = DB::table('tenues_caisses')->where('id_ecole', $idEcole)->lockForUpdate()->first();
        }

        return $caisse;
    }

    // ───────────── Versements vers la grande caisse ─────────────

    public function verser(int $idEcole, float $montant, ?string $motif, User $user): int
    {
        return DB::transaction(function () use ($idEcole, $montant, $motif, $user) {
            $this->verrouiller($idEcole, $user);
            $solde = $this->soldes($idEcole)['solde'];
            if ($montant <= 0 || $montant > $solde) {
                throw ValidationException::withMessages(['montant' => 'Le montant doit être compris entre 1 et le solde de la caisse Tenue ('.number_format($solde, 0, ',', ' ').').']);
            }

            return (int) DB::table('tenues_versements')->insertGetId(['id_ecole' => $idEcole, 'montant' => $montant,
                'motif' => $motif ? mb_substr(trim($motif), 0, 255) : null, 'statut' => 'en_attente', 'verse_par' => $user->idUtilisateur,
                'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** L'auteur d'un versement ne confirme pas lui-même sa réception, sauf l'Admin. */
    public static function peutConfirmer(User $user, object $versement): bool
    {
        if (!in_array($user->droit, ['SupAdmin', 'Admin'], true) && !$user->userHasPermission('tenues_versements_confirmer')) {
            return false;
        }

        return in_array($user->droit, ['SupAdmin', 'Admin'], true) || (int) $versement->verse_par !== (int) $user->idUtilisateur;
    }

    /** Confirmation par la grande caisse : l'argent y entre (encaissement + solde). */
    public function confirmer(int $idEcole, int $idVersement, User $user): void
    {
        DB::transaction(function () use ($idEcole, $idVersement, $user) {
            $v = DB::table('tenues_versements')->where('id_ecole', $idEcole)->where('id', $idVersement)->lockForUpdate()->first();
            if (!$v || $v->statut !== 'en_attente') {
                throw ValidationException::withMessages(['versement' => 'Versement introuvable ou déjà traité.']);
            }
            if (!self::peutConfirmer($user, $v)) {
                throw ValidationException::withMessages(['versement' => 'Vous ne pouvez pas confirmer votre propre versement : la grande caisse doit le faire.']);
            }
            $caisse = Caisse::withoutGlobalScopes()->where('id_ecole', $idEcole)->where('status', 1)->lockForUpdate()->first();
            if (!$caisse) {
                throw ValidationException::withMessages(['versement' => 'Aucune grande caisse ouverte : ouvrez la caisse dans Finances.']);
            }
            $encaissement = Encaissement::withoutGlobalScopes()->create([
                'type_operation' => self::TYPE_ENCAISSEMENT,
                'date_encaissement' => now()->toDateString(),
                'motif_encaissement' => 'Versement de la caisse Tenue scolaire'.($v->motif ? ' : '.$v->motif : ''),
                'montant_encaissement' => $v->montant,
                'id_annee_scolaire' => AnneeAffichee::id($idEcole),
                'id_caisse' => $caisse->id_caisse,
                'idUtilisateur' => $user->idUtilisateur,
                'statut' => 'valide',
            ]);
            $caisse->increment('montant_net', (float) $v->montant);
            DB::table('tenues_versements')->where('id', $idVersement)->update(['statut' => 'confirme', 'traite_par' => $user->idUtilisateur,
                'traite_le' => now(), 'id_encaissement' => $encaissement->id_encaissement, 'updated_at' => now()]);
        });
    }

    /** Refus (argent non reçu) par la grande caisse, ou annulation par son auteur : l'argent revient dans la caisse Tenue. */
    public function refuser(int $idEcole, int $idVersement, User $user, ?string $motif, bool $parAuteur = false): void
    {
        $v = DB::table('tenues_versements')->where('id_ecole', $idEcole)->where('id', $idVersement)->first();
        if (!$v || $v->statut !== 'en_attente') {
            throw ValidationException::withMessages(['versement' => 'Versement introuvable ou déjà traité.']);
        }
        if ($parAuteur ? (int) $v->verse_par !== (int) $user->idUtilisateur : !self::peutConfirmer($user, $v)) {
            throw ValidationException::withMessages(['versement' => 'Action non autorisée sur ce versement.']);
        }
        DB::table('tenues_versements')->where('id', $idVersement)->where('statut', 'en_attente')->update([
            'statut' => $parAuteur ? 'annule' : 'refuse', 'traite_par' => $user->idUtilisateur, 'traite_le' => now(),
            'motif_refus' => $motif ? mb_substr(trim($motif), 0, 255) : null, 'updated_at' => now()]);
    }

    public function versementsEnAttente(int $idEcole): int
    {
        return DB::table('tenues_versements')->where('id_ecole', $idEcole)->where('statut', 'en_attente')->count();
    }
}
