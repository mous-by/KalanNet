<?php

namespace App\Support\Modulaire;

/**
 * Barème des mentions de l'IFP de Ségou, donné sur 20. Les notes des modules sont sur 100 :
 * la moyenne est divisée par 5 avant d'être comparée (60/100 = 12/20 = Assez Bien).
 */
class Mentions
{
    /** Seuil sur 20 (inclus) => mention, du plus haut au plus bas. */
    public const BAREME = [
        ['min' => 18, 'mention' => 'Excellent'],
        ['min' => 16, 'mention' => 'Très Bien'],
        ['min' => 14, 'mention' => 'Bien'],
        ['min' => 12, 'mention' => 'Assez Bien'],
        ['min' => 10, 'mention' => 'Passable'],
        ['min' => 8, 'mention' => 'Insuffisant'],
        ['min' => 6, 'mention' => 'Faible'],
        ['min' => 4, 'mention' => 'Médiocre'],
        ['min' => 2, 'mention' => 'Mal'],
        ['min' => 0, 'mention' => 'Nul'],
    ];

    /** Mention d'une moyenne sur 100 (celle affichée, arrondie à 2 décimales). */
    public static function pour(?float $moyenneSur100): ?string
    {
        if ($moyenneSur100 === null) {
            return null;
        }
        $surVingt = round($moyenneSur100, 2) / 5;
        foreach (self::BAREME as $tranche) {
            if ($surVingt >= $tranche['min']) {
                return $tranche['mention'];
            }
        }

        return 'Nul';
    }
}
