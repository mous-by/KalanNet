<?php

namespace App\Support;

/** Durée en heures décimales -> libellé lisible : 0,75 -> « 45 min », 1,5 -> « 1 h 30 ». */
class Duree
{
    public static function libelle(float|int|string|null $heures): string
    {
        $minutes = (int) round(((float) $heures) * 60);
        if ($minutes <= 0) {
            return '0 min';
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        if ($h === 0) {
            return $m.' min';
        }

        return $m === 0 ? $h.' h' : $h.' h '.str_pad((string) $m, 2, '0', STR_PAD_LEFT);
    }
}
