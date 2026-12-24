<?php

namespace App\Support;

use App\Models\Classe;
use Illuminate\Support\Facades\DB;

/**
 * Fondamental I, 6e année : compositions mensuelles (sur 10) et, en plus, des trimestres (sur 10) où seules
 * certaines matières sont composées. L'école coche ces matières pour chaque classe de 6e ; tant qu'aucune n'est
 * cochée, le trimestre retient les matières qui ont des notes. Chaque matière cochée a son coefficient au
 * trimestre (1 par défaut) ; les compositions mensuelles restent sans coefficient. La moyenne annuelle est celle
 * des trimestres.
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

    /** Coefficients au trimestre des matières cochées : [id_matiere => coefficient]. @return array<int, float> */
    public static function coefficients(int $idClasse): array
    {
        return DB::table('matieres_trimestre_classe')->where('id_classe', $idClasse)->pluck('coefficient', 'id_matiere')
            ->mapWithKeys(fn ($c, $id) => [(int) $id => max(0.0, (float) $c) ?: 1.0])->all();
    }

    /** La matière peut-elle être composée au trimestre ? Oui tant qu'aucune matière n'est cochée. */
    public static function matiereComposee(Classe $classe, int $idMatiere): bool
    {
        $choisies = self::matieres((int) $classe->id_classe);

        return $choisies === [] || in_array($idMatiere, $choisies, true);
    }

    /**
     * Remplace la liste des matières composées au trimestre (seulement des matières de la classe), avec leur
     * coefficient ($coefficients : [id_matiere => coefficient], 1 si absent).
     */
    public static function enregistrer(Classe $classe, array $idsMatieres, array $coefficients = []): int
    {
        $deLaClasse = DB::table('ligneclasse')->where('id_classe', $classe->id_classe)->pluck('id_matiere')->map(fn ($v) => (int) $v)->all();
        $retenues = array_values(array_unique(array_intersect(array_map('intval', $idsMatieres), $deLaClasse)));
        DB::transaction(function () use ($classe, $retenues, $coefficients) {
            DB::table('matieres_trimestre_classe')->where('id_classe', $classe->id_classe)->delete();
            foreach ($retenues as $id) {
                $coef = is_numeric($coefficients[$id] ?? null) ? round((float) $coefficients[$id], 2) : 1.0;
                DB::table('matieres_trimestre_classe')->insert(['id_classe' => $classe->id_classe, 'id_matiere' => $id,
                    'coefficient' => $coef > 0 ? min($coef, 20) : 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return count($retenues);
    }
}
