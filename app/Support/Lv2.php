<?php

namespace App\Support;

use App\Models\Classe;

/**
 * La LV2 (deuxième langue vivante) n'existe qu'au secondaire (général ou
 * technique) : pas au fondamental, ni dans une École de Santé (classes sans
 * ordre d'enseignement, organisées par filière).
 */
class Lv2
{
    public static function classeConcernee(?Classe $classe): bool
    {
        $ordre = strtolower((string) $classe?->ordreEnseignement);

        return str_starts_with($ordre, 'secondaire') || $ordre === 'technique';
    }

    /**
     * Langues LV2 réellement proposées par chaque classe concernée (matières LV2 de la classe) : [id_classe => [id_matiere…]].
     * Une classe du secondaire sans matière LV2 (école sans LV2) n'y figure pas : le choix de la LV2 n'est pas demandé.
     */
    public static function parClasse(iterable $classes): array
    {
        $ids = collect($classes)->filter(fn ($c) => self::classeConcernee($c))->pluck('id_classe')->all();
        if ($ids === []) {
            return [];
        }

        return \Illuminate\Support\Facades\DB::table('ligneclasse as lc')->join('matiere as m', 'm.id_matiere', '=', 'lc.id_matiere')
            ->whereIn('lc.id_classe', $ids)->where('m.est_lv2', true)
            ->get(['lc.id_classe', 'lc.id_matiere'])
            ->groupBy('id_classe')
            ->map(fn ($lignes) => $lignes->pluck('id_matiere')->map(fn ($id) => (int) $id)->unique()->values()->all())
            ->all();
    }
}
