<?php

namespace App\Support;

/**
 * Rang écrit comme sur les bulletins maliens : 1er pour un garçon, 1ère pour une
 * fille, puis 2ème, 3ème… ; « ex » pour un ex aequo.
 */
class Rang
{
    public static function texte(?int $rang, ?string $genre = null, bool $exaequo = false): string
    {
        if (!$rang) {
            return '-';
        }

        // Bulletin dans une autre langue que le français : le nombre seul, comme avant.
        if (!str_starts_with((string) app()->getLocale(), 'fr')) {
            return (string) $rang;
        }

        $suffixe = $rang === 1 ? (self::estFille($genre) ? 'ère' : 'er') : 'ème';

        return $rang.$suffixe.($exaequo ? ' ex' : '');
    }

    /** « Féminin », « F », « Fille »… */
    public static function estFille(?string $genre): bool
    {
        return str_starts_with(mb_strtolower(trim((string) $genre)), 'f');
    }
}
