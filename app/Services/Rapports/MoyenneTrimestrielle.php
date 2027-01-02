<?php

namespace App\Services\Rapports;

use App\Models\Classe;
use App\Services\Bulletins\CalculBulletin;
use App\Support\ModelesBulletin;
use Illuminate\Support\Facades\DB;

/**
 * Moyenne trimestrielle d'une classe du Fondamental I, au modèle des CAP : moyenne de la composition de chacun des
 * deux mois, moyenne du test du trimestre, moyenne générale (moyenne des notes présentes) et rang. Chaque moyenne est
 * celle du bulletin de la période (même calcul, mêmes notes retenues).
 */
class MoyenneTrimestrielle
{
    /** Deux mois proposés pour chaque trimestre (année d'octobre à juin). */
    public const MOIS_PAR_TRIMESTRE = [1 => [10, 11], 2 => [1, 2], 3 => [4, 5]];

    public static function calculer(Classe $classe, int $idAnnee, int $idTrimestre, int $mois1, int $mois2): array
    {
        $calcul = ModelesBulletin::calcul(ModelesBulletin::pourClasse($classe));
        $moyennes = fn (?int $trimestre, ?int $mois) => CalculBulletin::pour($classe, $idAnnee, $trimestre, $mois, $calcul)->resultats()
            ->map(fn ($r) => ($m = (float) ($r['moyenne_periode'] ?? 0)) > 0 ? $m : null);
        $m1 = $moyennes(null, $mois1);
        $m2 = $moyennes(null, $mois2);
        $test = $moyennes($idTrimestre, null);

        $eleves = DB::table('eleve')->where('id_classe', $classe->id_classe)->where('id_annee', $idAnnee)->where('etat_dossier', 0)
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')->get(['id_eleve', 'prenom_eleve', 'nom_eleve']);
        $lignes = [];
        foreach ($eleves as $e) {
            $notes = [$m1->get($e->id_eleve), $m2->get($e->id_eleve), $test->get($e->id_eleve)];
            $presentes = array_values(array_filter($notes, fn ($v) => $v !== null));
            $lignes[(int) $e->id_eleve] = (object) [
                'nom' => trim($e->prenom_eleve.' '.mb_strtoupper((string) $e->nom_eleve)),
                'mois1' => $notes[0], 'mois2' => $notes[1], 'test' => $notes[2],
                'generale' => $presentes === [] ? null : array_sum($presentes) / count($presentes),
                'rang' => null,
            ];
        }

        // Rang : moyenne générale décroissante, ex æquo au même rang.
        $classees = array_filter($lignes, fn ($l) => $l->generale !== null);
        uasort($classees, fn ($a, $b) => $b->generale <=> $a->generale);
        $rang = 0;
        $precedente = null;
        $position = 0;
        foreach ($classees as $l) {
            $position++;
            $valeur = round($l->generale, 2);
            if ($valeur !== $precedente) {
                $rang = $position;
                $precedente = $valeur;
            }
            $l->rang = $rang;
        }

        return ['classe' => $classe, 'lignes' => $lignes, 'sur' => 10];
    }
}
