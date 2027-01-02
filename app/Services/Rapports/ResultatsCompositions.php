<?php

namespace App\Services\Rapports;

use App\Models\Classe;
use App\Support\Ordres;
use App\Support\PropositionPassageDonnees;
use App\Support\SchemaExiste;
use App\Support\TrimestreFondamental1;
use Illuminate\Support\Facades\DB;

/**
 * Résultats des compositions d'un trimestre pour une classe, au modèle des CAP : les notes de composition de chaque
 * matière (pas les devoirs), la moyenne des compositions de chaque élève, pondérée par les coefficients, et les
 * trois tableaux : résultats garçons / filles / total, tableau statistique par matière, tableau d'analyse.
 * Une matière sans aucune note de composition au trimestre n'apparaît pas. Écoles privées : notes validées seulement,
 * comme pour les bulletins.
 */
class ResultatsCompositions
{
    /**
     * $mois : composition d'un mois (notes de composition du mois ; Fondamental I : moyenne des notes du mois, comme
     * le bulletin mensuel) ; null : compositions du trimestre.
     */
    public static function calculer(Classe $classe, int $idAnnee, int $idTrimestre, ?int $mois = null): array
    {
        $sur = Ordres::surDix($classe->ordreEnseignement) ? 10 : 20;
        $seuil = $sur / 2;
        $eleves = DB::table('eleve')->where('id_classe', $classe->id_classe)->where('id_annee', $idAnnee)->where('etat_dossier', 0)
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')->get(['id_eleve', 'prenom_eleve', 'nom_eleve', 'genre_eleve', 'id_matiere_lv2'])->keyBy('id_eleve');

        $prive = strtolower(trim((string) DB::table('ecole')->where('idEcole', $classe->idEcole)->value('statut'))) === 'prive';
        $notes = $eleves->isEmpty() ? collect() : DB::table('ligne_evaluation as le')->join('note as n', 'n.id_note', '=', 'le.id_note')
            ->whereIn('le.id_eleve', $eleves->keys())->where('le.id_annee_scolaire', $idAnnee)
            ->when($mois, fn ($q) => $q->where('le.mois', $mois), fn ($q) => $q->where('le.id_trimestre', $idTrimestre))
            ->where(fn ($q) => $q->whereRaw('LOWER(n.typeNote) = ?', ['composition'])->orWhereRaw('LOWER(n.codeNote) IN (?, ?)', ['cp', 'composition'])
                ->when($mois, fn ($q) => $q->orWhereRaw('LOWER(n.typeNote) = ?', ['nt10'])))
            ->whereNotNull('le.note')
            ->when($prive && SchemaExiste::colonne('ligne_evaluation', 'validation_status'), fn ($q) => $q->where('le.validation_status', 'valide'))
            ->orderBy('le.id_ligneEvaluation')
            ->get(['le.id_eleve', 'le.id_matiere', 'le.note', 'n.typeNote']);
        // Une note de composition par élève et par matière (la première saisie si plusieurs) ; mois du Fondamental I
        // sans note de composition : la moyenne des notes du mois (NT10).
        $parEleve = [];
        $nt10 = [];
        foreach ($notes as $n) {
            if (strtolower((string) $n->typeNote) === 'nt10') {
                $nt10[(int) $n->id_eleve][(int) $n->id_matiere][] = (float) $n->note;
            } else {
                $parEleve[(int) $n->id_eleve][(int) $n->id_matiere] ??= (float) $n->note;
            }
        }
        foreach ($nt10 as $idEleve => $parMatiere) {
            foreach ($parMatiere as $idMatiere => $valeurs) {
                $parEleve[$idEleve][$idMatiere] ??= array_sum($valeurs) / count($valeurs);
            }
        }

        // Matières de la classe, dans l'ordre de la classe ; 6e année du Fondamental I : matières et coefficients du trimestre.
        $lignes = DB::table('ligneclasse as lc')->join('matiere as m', 'm.id_matiere', '=', 'lc.id_matiere')->where('lc.id_classe', $classe->id_classe)
            ->orderBy('lc.id_ligneclasse')->get(['lc.id_matiere', 'm.nom_matiere', 'm.est_lv2', 'lc.coefficient'])->unique('id_matiere');
        $avecNotes = collect($parEleve)->flatMap(fn ($m) => array_keys($m))->unique()->all();
        $choisies = Ordres::surDix($classe->ordreEnseignement) && !$mois ? TrimestreFondamental1::matieres((int) $classe->id_classe) : [];
        $coefsTrimestre = $choisies !== [] ? TrimestreFondamental1::coefficients((int) $classe->id_classe) : [];
        $matieres = $lignes->filter(fn ($l) => in_array((int) $l->id_matiere, $avecNotes, true) && ($choisies === [] || in_array((int) $l->id_matiere, $choisies, true)))
            ->map(fn ($l) => (object) [
                'id' => (int) $l->id_matiere,
                'nom' => (string) $l->nom_matiere,
                'lv2' => (bool) $l->est_lv2,
                // Fondamental I : compositions sans coefficient (sauf ceux du trimestre de 6e) ; sinon le coefficient de la classe.
                'coef' => $choisies !== [] ? (float) ($coefsTrimestre[(int) $l->id_matiere] ?? 1)
                    : (Ordres::surDix($classe->ordreEnseignement) ? 1.0 : (max(0.0, (float) $l->coefficient) ?: 1.0)),
            ])->values();

        $resultats = [];
        foreach ($eleves as $id => $e) {
            $fille = PropositionPassageDonnees::fille($e->genre_eleve);
            $notesEleve = [];
            $total = 0.0;
            $coefs = 0.0;
            foreach ($matieres as $m) {
                // Une LV2 que l'élève n'a pas choisie ne le concerne pas.
                if ($m->lv2 && (int) $e->id_matiere_lv2 !== $m->id) {
                    $notesEleve[$m->id] = false;
                    continue;
                }
                $note = $parEleve[$id][$m->id] ?? null;
                $notesEleve[$m->id] = $note;
                if ($note !== null) {
                    $total += $note * $m->coef;
                    $coefs += $m->coef;
                }
            }
            $resultats[$id] = (object) [
                'nom' => trim($e->prenom_eleve.' '.mb_strtoupper((string) $e->nom_eleve)),
                'fille' => $fille,
                'notes' => $notesEleve,
                'a_compose' => $coefs > 0,
                'moyenne' => $coefs > 0 ? $total / $coefs : null,
            ];
        }

        return [
            'classe' => $classe,
            'sur' => $sur,
            'seuil' => $seuil,
            'matieres' => $matieres->all(),
            'eleves' => $resultats,
            'groupes' => self::groupes($resultats, $matieres->all(), $seuil),
            'statistiques' => self::statistiques($resultats, $matieres->all(), $seuil),
            'moyenne_des_moyennes' => self::moyenne(array_map(fn ($r) => $r->moyenne, $resultats)),
        ];
    }

    private static function moyenne(array $valeurs): ?float
    {
        $valeurs = array_values(array_filter($valeurs, fn ($v) => $v !== null && $v !== false));

        return $valeurs === [] ? null : array_sum($valeurs) / count($valeurs);
    }

    /** Tableau 1 : garçons, filles, total. */
    private static function groupes(array $resultats, array $matieres, float $seuil): array
    {
        $groupes = [];
        foreach (['Garçons' => false, 'Filles' => true, 'Total' => null] as $libelle => $fille) {
            $r = array_filter($resultats, fn ($x) => $fille === null || $x->fille === $fille);
            $groupes[$libelle] = [
                'effectif' => count($r),
                'ont_compose' => count(array_filter($r, fn ($x) => $x->a_compose)),
                'moyenne_obtenue' => count(array_filter($r, fn ($x) => $x->moyenne !== null && $x->moyenne >= $seuil)),
                'matieres' => array_combine(array_map(fn ($m) => $m->id, $matieres), array_map(fn ($m) => self::moyenne(array_map(fn ($x) => $x->notes[$m->id] ?? null, $r)), $matieres)),
                'moyenne' => self::moyenne(array_map(fn ($x) => $x->moyenne, $r)),
            ];
        }

        return $groupes;
    }

    /** Tableau 2 : par matière, puis la moyenne générale ; effectif, ont composé, ont la moyenne, taux (G, F, T). */
    private static function statistiques(array $resultats, array $matieres, float $seuil): array
    {
        $ligne = function (callable $concerne, callable $note) use ($resultats, $seuil) {
            $cases = [];
            foreach (['G' => false, 'F' => true, 'T' => null] as $g => $fille) {
                $r = array_filter($resultats, fn ($x) => ($fille === null || $x->fille === $fille) && $concerne($x));
                $composes = array_filter($r, fn ($x) => $note($x) !== null);
                $reussis = array_filter($composes, fn ($x) => $note($x) >= $seuil);
                $cases[$g] = ['effectif' => count($r), 'ont_compose' => count($composes), 'moyenne_obtenue' => count($reussis),
                    'taux' => count($composes) ? round(100 * count($reussis) / count($composes), 2) : null];
            }

            return $cases;
        };
        $lignes = [];
        foreach ($matieres as $m) {
            $lignes[$m->nom] = $ligne(fn ($x) => ($x->notes[$m->id] ?? null) !== false, fn ($x) => $x->notes[$m->id] ?? null);
        }
        $lignes['Moyenne générale'] = $ligne(fn ($x) => true, fn ($x) => $x->moyenne);

        return $lignes;
    }
}
