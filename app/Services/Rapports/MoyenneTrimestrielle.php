<?php

namespace App\Services\Rapports;

use App\Models\Classe;
use App\Services\Bulletins\CalculBulletin;
use App\Support\ModelesBulletin;
use Illuminate\Support\Facades\DB;

/**
 * Moyenne trimestrielle d'une classe du Fondamental II (sur 20) ou de 6e année (sur 10), au modèle des CAP :
 * - les compositions des deux mois (tests internes à l'école, pour suivre la tendance des élèves) ;
 * - « Moy Teste » : la moyenne de ces deux tests ;
 * - « Moyenne générale » : (Moy Teste + moyenne du trimestre) ÷ 2, et le rang sur cette moyenne.
 * Chaque moyenne est celle du bulletin de la période (même calcul, mêmes notes retenues) ; une moyenne absente
 * est laissée de côté (un seul mois : Moy Teste = ce mois ; pas de trimestre : Moyenne générale = Moy Teste).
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
        $trimestre = $moyennes($idTrimestre, null);

        $eleves = DB::table('eleve')->where('id_classe', $classe->id_classe)->where('id_annee', $idAnnee)->where('etat_dossier', 0)
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')->get(['id_eleve', 'prenom_eleve', 'nom_eleve']);
        $lignes = [];
        $moyenneDe = function (array $valeurs): ?float {
            $presentes = array_values(array_filter($valeurs, fn ($v) => $v !== null));

            return $presentes === [] ? null : array_sum($presentes) / count($presentes);
        };
        foreach ($eleves as $e) {
            $mois1 = $m1->get($e->id_eleve);
            $mois2 = $m2->get($e->id_eleve);
            $moyTest = $moyenneDe([$mois1, $mois2]);
            $duTrimestre = $trimestre->get($e->id_eleve);
            $lignes[(int) $e->id_eleve] = (object) [
                'nom' => trim($e->prenom_eleve.' '.mb_strtoupper((string) $e->nom_eleve)),
                'mois1' => $mois1, 'mois2' => $mois2, 'test' => $moyTest, 'trimestre' => $duTrimestre,
                'generale' => $moyenneDe([$moyTest, $duTrimestre]),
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

        return ['classe' => $classe, 'lignes' => $lignes, 'sur' => \App\Support\Ordres::surDix($classe->ordreEnseignement) ? 10 : 20];
    }
}
