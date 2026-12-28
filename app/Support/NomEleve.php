<?php

namespace App\Support;

/** Nom d'un élève tel qu'on l'affiche : le prénom d'abord, puis le nom de famille en majuscules. */
final class NomEleve
{
    public static function complet(?object $eleve): string
    {
        if (!$eleve) {
            return '';
        }

        return trim(trim((string) ($eleve->prenom_eleve ?? '')).' '.mb_strtoupper(trim((string) ($eleve->nom_eleve ?? ''))));
    }
}
