<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Modes de règlement des frais scolaires : quatre valeurs connues, écrites toujours de la même façon. */
class ModeReglement
{
    public const MODES = ['especes', 'mobile_money', 'cheque', 'virement'];

    /** Valeur reconnue (« Espèces », « Orange Money »… compris), ou null. */
    public static function normaliser(?string $valeur): ?string
    {
        $v = Str::of((string) $valeur)->ascii()->lower()->replaceMatches('/[^a-z]+/', ' ')->trim()->value();
        if ($v === '') {
            return null;
        }

        return match (true) {
            in_array($v, ['especes', 'espece', 'cash', 'liquide'], true) => 'especes',
            str_contains($v, 'mobile') || str_contains($v, 'orange') || str_contains($v, 'moov')
                || str_contains($v, 'wave') || str_contains($v, 'om') && strlen($v) <= 3 => 'mobile_money',
            str_contains($v, 'cheque') => 'cheque',
            str_contains($v, 'virement') || str_contains($v, 'banque') => 'virement',
            default => null,
        };
    }

    public static function libelle(?string $mode): string
    {
        return match ($mode) {
            'especes' => 'Espèces',
            'mobile_money' => 'Mobile money (Orange Money, Moov…)',
            'cheque' => 'Chèque',
            'virement' => 'Virement',
            default => (string) $mode,
        };
    }
}
