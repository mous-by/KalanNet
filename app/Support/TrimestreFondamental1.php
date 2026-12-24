<?php

namespace App\Support;

use App\Models\Classe;
use Illuminate\Support\Facades\DB;

/**
 * Fondamental I, 6e année : compositions mensuelles (sur 10) et, en plus, des trimestres (sur 10) où seules
 * certaines matières sont composées. L'école coche ces matières pour chaque classe de 6e ; tant qu'aucune n'est
 * cochée, le trimestre retient les matières qui ont des notes. La moyenne annuelle est celle des trimestres.
 */
class TrimestreFondamental1
{
    /** Classe de 6e année du Fondamental I (d'après son nom ou celui de sa classe officielle : « 6ème année A »). */
    public static function concerne(?Classe $classe): bool
    {
        if (!$classe || $classe->ordreEnseignement !== 'fondamentale1') {
            return false;
        }
        $niveau = ClasseSuivante::niveau($classe->nom_classe);
        if ($niveau === null && $classe->id_classe_officielle) {
            $niveau = ClasseSuivante::niveau(DB::table('classes_officielles')->where('id_classe_officielle', $classe->id_classe_officielle)->value('nom_classe_officielle'));
        }

        return $niveau === 6;
    }

    /** Évaluation de trimestre d'une classe du Fondamental I (notée sur 10, au lieu d'une composition mensuelle). */
    public static function trimestre(?Classe $classe, mixed $mois): bool
    {
        return $classe !== null && $classe->ordreEnseignement === 'fondamentale1' && empty($mois);
    }

    /** Matières cochées pour le trimestre (vide : aucune choisie). @return array<int> */
    public static function matieres(int $idClasse): array
    {
        return DB::table('matieres_trimestre_classe')->where('id_classe', $idClasse)->pluck('id_matiere')->map(fn ($v) => (int) $v)->all();
    }

    /** La matière peut-elle être composée au trimestre ? Oui tant qu'aucune matière n'est cochée. */
    public static function matiereComposee(Classe $classe, int $idMatiere): bool
    {
        $choisies = self::matieres((int) $classe->id_classe);

        return $choisies === [] || in_array($idMatiere, $choisies, true);
    }

    /** Remplace la liste des matières composées au trimestre (seulement des matières de la classe). */
    public static function enregistrer(Classe $classe, array $idsMatieres): int
    {
        $deLaClasse = DB::table('ligneclasse')->where('id_classe', $classe->id_classe)->pluck('id_matiere')->map(fn ($v) => (int) $v)->all();
        $retenues = array_values(array_intersect(array_map('intval', $idsMatieres), $deLaClasse));
        DB::transaction(function () use ($classe, $retenues) {
            DB::table('matieres_trimestre_classe')->where('id_classe', $classe->id_classe)->delete();
            foreach ($retenues as $id) {
                DB::table('matieres_trimestre_classe')->insert(['id_classe' => $classe->id_classe, 'id_matiere' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return count($retenues);
    }
}
