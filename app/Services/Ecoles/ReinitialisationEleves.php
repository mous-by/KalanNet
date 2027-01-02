<?php

namespace App\Services\Ecoles;

use App\Models\Ecole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Réinitialisation des élèves d'une école (après une formation, avant de
 * réimporter les vraies listes) : les élèves disparaissent avec tout ce qui
 * les concerne : inscriptions, parents et leurs comptes, notes, moyennes,
 * bulletins, conduite, contrôles, paiements et leurs encaissements, tenues,
 * fournitures, listes de candidats, propositions de passage, photos.
 *
 * Restent : l'école, l'année, les classes et leurs matières, les enseignants et
 * leurs comptes, les autres comptes, les formules de paiement, les emplois du
 * temps, les présences et émargements des enseignants, les dépenses.
 *
 * La caisse perd exactement ce que les encaissements effacés y avaient mis
 * (paiements, garanties de fournitures, versements de la tenue ; un paiement
 * annulé y est déjà compté pour zéro). Tout se fait dans une transaction.
 */
class ReinitialisationEleves
{
    private const COMPTES_PLATEFORME = ['SupAdmin', 'revendeur', 'DAE', 'DCAP'];

    /** Ce qui sera effacé, pour la fenêtre de confirmation : libellé => nombre. */
    public function inventaire(Ecole $ecole): array
    {
        $ids = $this->identifiants($ecole);

        return array_filter([
            'Élèves' => count($ids['eleves']),
            'Parents' => count($ids['parents']),
            'Comptes parents' => count($ids['utilisateurs']),
            'Notes' => $this->compter('ligne_evaluation', ['id_eleve' => $ids['eleves']])
                + $this->compter('notes_modules', ['id_eleve' => $ids['eleves']])
                + $this->compter('lmd_notes', ['id_eleve' => $ids['eleves']]),
            'Paiements de frais scolaires' => count($ids['paiements']),
            'Tenues scolaires' => count($ids['ventes']),
            'Opérations de caisse liées aux élèves' => count($ids['encaissements']),
        ]);
    }

    /** @return array{lignes: int, caisse: float} lignes effacées et montant retiré des caisses */
    public function reinitialiser(Ecole $ecole): array
    {
        $ids = $this->identifiants($ecole);
        $e = [(int) $ecole->idEcole];
        $el = $ids['eleves'];
        $photos = $this->photos($el);
        $total = 0;
        $retire = 0.0;

        DB::transaction(function () use ($ids, $e, $el, &$total, &$retire) {
            // Caisse : on retire ce que les encaissements effacés y avaient ajouté.
            if ($ids['encaissements'] !== []) {
                $parCaisse = DB::table('encaissement')->whereIn('id_encaissement', $ids['encaissements'])
                    ->whereNotNull('id_caisse')->groupBy('id_caisse')
                    ->selectRaw('id_caisse, SUM(montant_encaissement) as montant')->pluck('montant', 'id_caisse');
                foreach ($parCaisse as $idCaisse => $montant) {
                    DB::table('caisse')->where('id_caisse', $idCaisse)->where('id_ecole', $e[0])->lockForUpdate()->first();
                    DB::table('caisse')->where('id_caisse', $idCaisse)->where('id_ecole', $e[0])
                        ->update(['montant_net' => DB::raw('montant_net - '.number_format((float) $montant, 2, '.', ''))]);
                    $retire += (float) $montant;
                }
            }

            // Évaluations qui n'auront plus aucune note : effacées avec les notes.
            $evaluations = $el === [] ? [] : DB::table('ligne_evaluation')->whereIn('id_eleve', $el)->distinct()->pluck('id_evaluation')->filter()->map(fn ($v) => (int) $v)->all();

            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            try {
                $suppressions = [
                    // Notes, résultats, vie scolaire
                    ['ligne_evaluation', ['id_eleve' => $el]],
                    ['moyenne_eleve', ['id_eleve' => $el]],
                    ['conduite', ['id_eleve' => $el]],
                    ['resultats_def_terminal', ['id_eleve' => $el]],
                    ['bulletin', ['id_eleve' => $el]],
                    ['bulletin_publications', ['id_ecole' => $e]],
                    ['controle_eleve', ['id_eleve' => $el]],
                    ['controle', ['id_eleve' => $el]],
                    ['indiscipline', ['id_eleve' => $el]],
                    ['propositions_passage', ['id_ecole' => $e]],
                    ['candidats_def', ['id_ecole' => $e]],
                    ['candidats_bac', ['id_ecole' => $e]],
                    // Formation modulaire et supérieur
                    ['notes_modules_historique', ['id_note_module' => $ids['notes_modules']]],
                    ['notes_modules', ['id_eleve' => $el]],
                    ['attestations_modulaires', ['id_eleve' => $el]],
                    ['transmissions_modulaires', ['id_ecole' => $e]],
                    ['anciens_apprenants', ['id_eleve' => $el]],
                    ['eleves_etp', ['id_eleve' => $el]],
                    ['lmd_notes', ['id_eleve' => $el]],
                    ['lmd_points_jury', ['id_eleve' => $el]],
                    ['lmd_resultats_ue', ['id_eleve' => $el]],
                    ['lmd_deliberations', ['id_ecole' => $e]],
                    // Inscriptions et parents
                    ['ligne_inscription', ['id_eleve' => $el]],
                    ['inscription', ['id_eleve' => $el]],
                    ['reinscription', ['id_reinscription' => $ids['reinscriptions']]],
                    ['ligne_reinscription', ['id_eleve' => $el]],
                    ['transfert', ['id_eleve' => $el]],
                    ['subvention_etat_eleve', ['id_eleve' => $el]],
                    ['ligneparents_eleves', ['id_eleve' => $el, 'id_parent' => $ids['parents']]],
                    // Fournitures
                    ['garanties_fournitures', ['id_eleve' => $el]],
                    ['remises_fournitures', ['id_eleve' => $el]],
                    // Frais scolaires
                    ['encaissement', ['id_encaissement' => $ids['encaissements']]],
                    ['paiement_journal', ['id_paiement' => $ids['paiements']]],
                    ['ligne_paiement_eleve', ['id_eleve' => $el, 'id_paiement' => $ids['paiements']]],
                    ['paiement', ['id_paiement' => $ids['paiements']]],
                    ['echeances_paiement', ['plan_paiement_id' => $ids['plans']]],
                    ['plans_paiement', ['id' => $ids['plans']]],
                    // Tenue scolaire (les prix par classe restent)
                    ['tenues_mouvements_stock', ['id_vente' => $ids['ventes']]],
                    ['tenues_paiements', ['id_vente' => $ids['ventes']]],
                    ['tenues_ventes_lignes', ['id_vente' => $ids['ventes']]],
                    ['tenues_ventes', ['id' => $ids['ventes']]],
                    ['tenues_versements', ['id_ecole' => $e]],
                    // Comptes des parents
                    ['app_notifications', ['user_id' => $ids['utilisateurs']]],
                    ['connexions_appareils', ['user_id' => $ids['utilisateurs']]],
                    ['push_abonnements', ['user_id' => $ids['utilisateurs']]],
                    ['annonces_lues', ['id_utilisateur' => $ids['utilisateurs']]],
                    ['user_permission', ['user_id' => $ids['utilisateurs']]],
                    ['user_role', ['user_id' => $ids['utilisateurs']]],
                    ['sessions', ['user_id' => $ids['utilisateurs']]],
                    ['utilisateurs', ['idUtilisateur' => $ids['utilisateurs']]],
                    ['parents', ['id_parent' => $ids['parents']]],
                    // Les élèves
                    ['eleve', ['id_eleve' => $el]],
                ];

                foreach ($suppressions as [$table, $conditions]) {
                    $total += $this->requete($table, $conditions)?->delete() ?? 0;
                }

                if ($evaluations !== []) {
                    $vides = DB::table('evaluation')->whereIn('id_evaluation', $evaluations)
                        ->whereNotExists(fn ($q) => $q->from('ligne_evaluation')->whereColumn('ligne_evaluation.id_evaluation', 'evaluation.id_evaluation'))
                        ->pluck('id_evaluation')->all();
                    if ($vides !== []) {
                        $total += DB::table('evaluationprof')->whereIn('id_evaluation', $vides)->delete();
                        $total += DB::table('evaluation')->whereIn('id_evaluation', $vides)->delete();
                    }
                }

                // Un enseignant aussi parent garde son compte, sans le lien vers la fiche parent effacée.
                if ($ids['parents'] !== []) {
                    DB::table('utilisateurs')->whereIn('id_parent', $ids['parents'])->update(['id_parent' => null]);
                }

                if ($ids['utilisateurs'] !== []) {
                    $total += DB::table('personal_access_tokens')->where('tokenable_type', \App\Models\User::class)
                        ->whereIn('tokenable_id', $ids['utilisateurs'])->delete();
                }
            } finally {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }
        });

        // Photos : seulement une fois l'effacement en base validé.
        foreach ($photos as $chemin) {
            File::delete($chemin);
        }

        return ['lignes' => $total, 'caisse' => round($retire, 2)];
    }

    /** @return array<string, int[]> */
    private function identifiants(Ecole $ecole): array
    {
        $id = (int) $ecole->idEcole;
        $pluck = fn (string $table, string $col, callable $where) => Schema::hasTable($table) && Schema::hasColumn($table, $col)
            ? DB::table($table)->where($where)->pluck($col)->filter()->map(fn ($v) => (int) $v)->unique()->values()->all()
            : [];
        $dans = fn (array $ids) => $ids ?: [0];

        $eleves = $pluck('eleve', 'id_eleve', fn ($q) => $q->where('id_ecole', $id));
        // Parents de l'école, et ceux sans école qui n'ont d'enfants que parmi ces élèves.
        $parentsLies = $pluck('ligneparents_eleves', 'id_parent', fn ($q) => $q->whereIn('id_eleve', $dans($eleves)));
        $parentsAilleurs = $pluck('ligneparents_eleves', 'id_parent', fn ($q) => $q->whereIn('id_parent', $dans($parentsLies))->whereNotIn('id_eleve', $dans($eleves)));
        $parents = array_values(array_unique(array_merge(
            $pluck('parents', 'id_parent', fn ($q) => $q->where('idEcole', $id)),
            array_diff($pluck('parents', 'id_parent', fn ($q) => $q->whereIn('id_parent', $dans($parentsLies))->whereNull('idEcole')), $parentsAilleurs)
        )));
        $utilisateurs = $pluck('utilisateurs', 'idUtilisateur', fn ($q) => $q->whereIn('id_parent', $dans($parents))
            ->whereNull('id_enseignant')
            ->where(fn ($inner) => $inner->whereNull('droit')->orWhereNotIn('droit', self::COMPTES_PLATEFORME)));

        $paiements = $pluck('paiement', 'id_paiement', fn ($q) => $q->where('idEcole', $id)->whereIn('id_eleve', $dans($eleves)));
        $ventes = $pluck('tenues_ventes', 'id', fn ($q) => $q->where('id_ecole', $id));
        $encaissements = array_values(array_unique(array_merge(
            $pluck('encaissement', 'id_encaissement', fn ($q) => $q->whereIn('paiement_id', $dans($paiements))),
            $pluck('paiement', 'encaissement_id', fn ($q) => $q->whereIn('id_paiement', $dans($paiements))),
            $pluck('garanties_fournitures', 'id_encaissement', fn ($q) => $q->whereIn('id_eleve', $dans($eleves))),
            $pluck('tenues_versements', 'id_encaissement', fn ($q) => $q->where('id_ecole', $id)),
        )));

        return [
            'eleves' => $eleves,
            'parents' => $parents,
            'utilisateurs' => $utilisateurs,
            'paiements' => $paiements,
            'ventes' => $ventes,
            'encaissements' => $encaissements,
            'plans' => $pluck('plans_paiement', 'id', fn ($q) => $q->whereIn('eleve_id', $dans($eleves))),
            'reinscriptions' => $pluck('ligne_reinscription', 'id_reinscription', fn ($q) => $q->whereIn('id_eleve', $dans($eleves))),
            'notes_modules' => $pluck('notes_modules', 'id_note_module', fn ($q) => $q->whereIn('id_eleve', $dans($eleves))),
        ];
    }

    /** Requête « table où colonne1 IN (...) OU colonne2 IN (...) », null si rien à cibler. */
    private function requete(string $table, array $conditions)
    {
        if (!Schema::hasTable($table)) {
            return null;
        }
        $conditions = array_filter($conditions, fn ($valeurs, $colonne) => $valeurs !== [] && Schema::hasColumn($table, $colonne), ARRAY_FILTER_USE_BOTH);
        if ($conditions === []) {
            return null;
        }

        return DB::table($table)->where(function ($q) use ($conditions) {
            foreach ($conditions as $colonne => $valeurs) {
                foreach (array_chunk($valeurs, 5000) as $paquet) {
                    $q->orWhereIn($colonne, $paquet);
                }
            }
        });
    }

    private function compter(string $table, array $conditions): int
    {
        return $this->requete($table, $conditions)?->count() ?? 0;
    }

    /** Photos des élèves (dossier d'envoi seulement, jamais les images par défaut). */
    private function photos(array $eleves): array
    {
        if ($eleves === []) {
            return [];
        }

        return DB::table('eleve')->whereIn('id_eleve', $eleves)->pluck('image')
            ->filter()
            ->map(fn ($chemin) => ltrim((string) $chemin, '/'))
            ->filter(fn ($chemin) => str_starts_with($chemin, 'image_eleves/') && !str_contains($chemin, '..'))
            ->map(fn ($chemin) => public_path($chemin))
            ->filter(fn ($chemin) => is_file($chemin))
            ->unique()
            ->values()
            ->all();
    }
}
