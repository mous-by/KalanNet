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
 * Tenue scolaire (établissements privés) :
 * - articles par taille, avec prix et stock ; une vente est refusée si le stock ne suffit pas ;
 * - une vente à un élève se paie en une ou plusieurs fois (reçu à chaque paiement) ;
 * - l'argent reçu va dans la caisse Tenue (recettes seulement, pas de dépenses) ;
 * - le responsable verse dans la grande caisse ; le versement reste en attente jusqu'à ce que la grande caisse
 *   confirme l'avoir reçu : c'est alors seulement qu'il y entre (encaissement + solde de la caisse).
 *
 * Solde de la caisse Tenue = paiements reçus − versements en attente ou confirmés (un versement refusé ou
 * annulé y revient).
 */
class TenueScolaire
{
    public const TYPE_ENCAISSEMENT = 'Versement tenue scolaire';

    public static function concerne(?Ecole $ecole): bool
    {
        return ProfilEcole::estPrive($ecole);
    }

    // ───────────── Caisse Tenue ─────────────

    public function caisse(int $idEcole): ?object
    {
        return DB::table('tenues_caisses')->where('id_ecole', $idEcole)->first();
    }

    public function creerCaisse(int $idEcole, string $libelle, User $user): void
    {
        if ($this->caisse($idEcole)) {
            throw ValidationException::withMessages(['libelle' => 'La caisse Tenue existe déjà.']);
        }
        DB::table('tenues_caisses')->insert(['id_ecole' => $idEcole, 'libelle' => trim($libelle), 'cree_par' => $user->idUtilisateur,
            'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{recu: float, verse: float, en_attente: float, solde: float} */
    public function soldes(int $idEcole): array
    {
        $recu = (float) DB::table('tenues_paiements')->where('id_ecole', $idEcole)->where('statut', 'paye')->sum('montant');
        $verse = (float) DB::table('tenues_versements')->where('id_ecole', $idEcole)->where('statut', 'confirme')->sum('montant');
        $attente = (float) DB::table('tenues_versements')->where('id_ecole', $idEcole)->where('statut', 'en_attente')->sum('montant');

        return ['recu' => $recu, 'verse' => $verse, 'en_attente' => $attente, 'solde' => round($recu - $verse - $attente, 2)];
    }

    /** Verrou de l'école pour les opérations qui lisent puis changent le solde de la caisse Tenue. */
    private function verrouiller(int $idEcole): object
    {
        $caisse = DB::table('tenues_caisses')->where('id_ecole', $idEcole)->lockForUpdate()->first();
        if (!$caisse) {
            throw ValidationException::withMessages(['caisse' => 'Créez d\'abord la caisse Tenue.']);
        }

        return $caisse;
    }

    // ───────────── Articles et stock ─────────────

    public function articles(int $idEcole, bool $actifsSeulement = false): Collection
    {
        return DB::table('tenues_articles')->where('id_ecole', $idEcole)->when($actifsSeulement, fn ($q) => $q->where('actif', 1))
            ->orderBy('libelle')->orderBy('taille')->get();
    }

    public function enregistrerArticle(int $idEcole, array $data, ?int $id = null): int
    {
        $valeurs = ['libelle' => trim($data['libelle']), 'taille' => trim((string) ($data['taille'] ?? '')) ?: null,
            'prix' => $data['prix'], 'actif' => (bool) ($data['actif'] ?? true), 'updated_at' => now()];
        $doublon = DB::table('tenues_articles')->where('id_ecole', $idEcole)->where('libelle', $valeurs['libelle'])
            ->where(fn ($q) => $valeurs['taille'] === null ? $q->whereNull('taille') : $q->where('taille', $valeurs['taille']))
            ->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
        if ($doublon) {
            throw ValidationException::withMessages(['libelle' => 'Cet article existe déjà dans cette taille.']);
        }
        if ($id) {
            DB::table('tenues_articles')->where('id_ecole', $idEcole)->where('id', $id)->update($valeurs);

            return $id;
        }

        return (int) DB::table('tenues_articles')->insertGetId($valeurs + ['id_ecole' => $idEcole, 'stock' => 0, 'created_at' => now()]);
    }

    /** Entrée en stock (quantité positive) ou correction d'inventaire (positive ou négative, motif obligatoire). */
    public function mouvementStock(int $idEcole, int $idArticle, int $quantite, string $type, ?string $motif, User $user): void
    {
        if ($quantite === 0 || !in_array($type, ['entree', 'ajustement'], true) || ($type === 'entree' && $quantite < 0)) {
            throw ValidationException::withMessages(['quantite' => 'Quantité invalide.']);
        }
        DB::transaction(function () use ($idEcole, $idArticle, $quantite, $type, $motif, $user) {
            $article = DB::table('tenues_articles')->where('id_ecole', $idEcole)->where('id', $idArticle)->lockForUpdate()->first();
            if (!$article) {
                throw ValidationException::withMessages(['id_article' => 'Article introuvable.']);
            }
            if ($article->stock + $quantite < 0) {
                throw ValidationException::withMessages(['quantite' => "Le stock de {$article->libelle} ne peut pas devenir négatif (stock actuel : {$article->stock})."]);
            }
            DB::table('tenues_articles')->where('id', $idArticle)->update(['stock' => $article->stock + $quantite, 'updated_at' => now()]);
            $this->noterMouvement($idEcole, $idArticle, $quantite, $type, null, $motif, $user);
        });
    }

    private function noterMouvement(int $idEcole, int $idArticle, int $quantite, string $type, ?int $idVente, ?string $motif, ?User $user): void
    {
        DB::table('tenues_mouvements_stock')->insert(['id_ecole' => $idEcole, 'id_article' => $idArticle, 'quantite' => $quantite, 'type' => $type,
            'id_vente' => $idVente, 'motif' => $motif ? mb_substr(trim($motif), 0, 255) : null, 'id_utilisateur' => $user?->idUtilisateur,
            'created_at' => now(), 'updated_at' => now()]);
    }

    // ───────────── Ventes et paiements ─────────────

    /**
     * Vend des articles à un élève de l'école (stock vérifié et diminué), avec un premier paiement facultatif.
     *
     * @param array<int, int> $quantites [id_article => quantité]
     * @return array{vente: int, paiement: ?int}
     */
    public function vendre(int $idEcole, Eleve $eleve, array $quantites, float $premierPaiement, User $user): array
    {
        $quantites = array_filter(array_map('intval', $quantites), fn ($q) => $q > 0);
        if ($quantites === []) {
            throw ValidationException::withMessages(['quantites' => 'Choisissez au moins un article.']);
        }
        if ((int) $eleve->id_ecole !== $idEcole) {
            throw ValidationException::withMessages(['id_eleve' => 'Élève introuvable.']);
        }

        return DB::transaction(function () use ($idEcole, $eleve, $quantites, $premierPaiement, $user) {
            $this->verrouiller($idEcole);
            $articles = DB::table('tenues_articles')->where('id_ecole', $idEcole)->whereIn('id', array_keys($quantites))->lockForUpdate()->get()->keyBy('id');
            $total = 0.0;
            foreach ($quantites as $id => $q) {
                $a = $articles->get($id);
                if (!$a || !$a->actif) {
                    throw ValidationException::withMessages(['quantites' => 'Un article choisi n\'est plus disponible.']);
                }
                if ($a->stock < $q) {
                    throw ValidationException::withMessages(['quantites' => "Stock insuffisant pour {$this->nomArticle($a)} : {$a->stock} en stock, {$q} demandé(s)."]);
                }
                $total += $q * (float) $a->prix;
            }
            if ($premierPaiement < 0 || $premierPaiement > $total) {
                throw ValidationException::withMessages(['montant' => 'Le montant payé ne peut pas dépasser le total de la vente ('.number_format($total, 0, ',', ' ').').']);
            }
            $idVente = (int) DB::table('tenues_ventes')->insertGetId([
                'id_ecole' => $idEcole, 'id_annee' => $eleve->id_annee, 'id_eleve' => $eleve->id_eleve, 'id_classe' => $eleve->id_classe,
                'montant_total' => $total, 'statut' => 'active', 'id_utilisateur' => $user->idUtilisateur, 'date_vente' => now()->toDateString(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($quantites as $id => $q) {
                $a = $articles->get($id);
                DB::table('tenues_ventes_lignes')->insert(['id_vente' => $idVente, 'id_article' => $id, 'libelle' => $this->nomArticle($a),
                    'quantite' => $q, 'prix_unitaire' => $a->prix, 'montant' => $q * (float) $a->prix]);
                DB::table('tenues_articles')->where('id', $id)->update(['stock' => $a->stock - $q, 'updated_at' => now()]);
                $this->noterMouvement($idEcole, $id, -$q, 'vente', $idVente, null, $user);
            }
            $idPaiement = $premierPaiement > 0 ? $this->insererPaiement($idEcole, $idVente, $premierPaiement, $user) : null;

            return ['vente' => $idVente, 'paiement' => $idPaiement];
        });
    }

    /**
     * Vente groupée (une classe) : une vente par élève, tout ou rien. Si un élève bloque (stock épuisé, montant trop
     * grand), rien n'est enregistré et le message dit lequel.
     *
     * @param array<int, array{eleve: Eleve, quantites: array<int, int>, montant: float}> $lignes
     * @return array<int, array{vente: int, paiement: ?int}>
     */
    public function vendreEnGroupe(int $idEcole, array $lignes, User $user): array
    {
        if ($lignes === []) {
            throw ValidationException::withMessages(['eleves' => 'Cochez au moins un élève.']);
        }

        return DB::transaction(function () use ($idEcole, $lignes, $user) {
            $resultats = [];
            foreach ($lignes as $l) {
                try {
                    $resultats[] = $this->vendre($idEcole, $l['eleve'], $l['quantites'], $l['montant'], $user);
                } catch (ValidationException $e) {
                    $nom = trim($l['eleve']->nom_eleve.' '.$l['eleve']->prenom_eleve);
                    throw ValidationException::withMessages(['eleves' => $nom.' : '.collect($e->errors())->flatten()->first().' Rien n\'a été enregistré.']);
                }
            }

            return $resultats;
        });
    }

    public function nomArticle(object $article): string
    {
        return $article->libelle.($article->taille ? ' ('.$article->taille.')' : '');
    }

    /** Montant payé (paiements non annulés) d'une vente. */
    public function paye(int $idVente): float
    {
        return (float) DB::table('tenues_paiements')->where('id_vente', $idVente)->where('statut', 'paye')->sum('montant');
    }

    public function payer(int $idEcole, int $idVente, float $montant, User $user): int
    {
        return DB::transaction(function () use ($idEcole, $idVente, $montant, $user) {
            $this->verrouiller($idEcole);
            $vente = DB::table('tenues_ventes')->where('id_ecole', $idEcole)->where('id', $idVente)->lockForUpdate()->first();
            if (!$vente || $vente->statut !== 'active') {
                throw ValidationException::withMessages(['montant' => 'Vente introuvable ou annulée.']);
            }
            $reste = round((float) $vente->montant_total - $this->paye($idVente), 2);
            if ($montant <= 0 || $montant > $reste) {
                throw ValidationException::withMessages(['montant' => 'Le montant doit être compris entre 1 et le reste à payer ('.number_format($reste, 0, ',', ' ').').']);
            }

            return $this->insererPaiement($idEcole, $idVente, $montant, $user);
        });
    }

    private function insererPaiement(int $idEcole, int $idVente, float $montant, User $user): int
    {
        return (int) DB::table('tenues_paiements')->insertGetId(['id_ecole' => $idEcole, 'id_vente' => $idVente, 'montant' => $montant,
            'date_paiement' => now()->toDateString(), 'statut' => 'paye', 'id_utilisateur' => $user->idUtilisateur,
            'created_at' => now(), 'updated_at' => now()]);
    }

    /** Annule un paiement (erreur de saisie) : possible tant que l'argent est encore dans la caisse Tenue. */
    public function annulerPaiement(int $idEcole, int $idPaiement, string $motif, User $user): void
    {
        DB::transaction(function () use ($idEcole, $idPaiement, $motif) {
            $this->verrouiller($idEcole);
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

    /** Annule une vente sans paiement en cours : les articles reviennent en stock. */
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
            foreach (DB::table('tenues_ventes_lignes')->where('id_vente', $idVente)->get() as $l) {
                DB::table('tenues_articles')->where('id_ecole', $idEcole)->where('id', $l->id_article)->increment('stock', $l->quantite);
                $this->noterMouvement($idEcole, (int) $l->id_article, (int) $l->quantite, 'annulation', $idVente, $motif, $user);
            }
            DB::table('tenues_ventes')->where('id', $idVente)->update(['statut' => 'annulee', 'motif_annulation' => mb_substr(trim($motif), 0, 255), 'updated_at' => now()]);
        });
    }

    // ───────────── Versements vers la grande caisse ─────────────

    public function verser(int $idEcole, float $montant, ?string $motif, User $user): int
    {
        return DB::transaction(function () use ($idEcole, $montant, $motif, $user) {
            $this->verrouiller($idEcole);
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
