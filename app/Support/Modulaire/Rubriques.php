<?php

namespace App\Support\Modulaire;

/**
 * Rubrique d'un module (approche par compétences) et son coefficient, d'après l'IFP de Ségou :
 * compétence particulière × 3, compétence générale ou transversale × 1,5.
 */
class Rubriques
{
    public const PARTICULIERE = 'particuliere';
    public const GENERALE = 'generale';
    public const TRANSVERSALE = 'transversale';

    public const COEFFICIENTS = [
        self::PARTICULIERE => 3.0,
        self::GENERALE => 1.5,
        self::TRANSVERSALE => 1.5,
    ];

    public const LIBELLES = [
        self::PARTICULIERE => 'Compétence particulière',
        self::GENERALE => 'Compétence générale',
        self::TRANSVERSALE => 'Compétence transversale',
    ];

    public static function coefficient(?string $rubrique): float
    {
        return self::COEFFICIENTS[$rubrique ?? ''] ?? self::COEFFICIENTS[self::PARTICULIERE];
    }

    public static function valide(?string $rubrique): bool
    {
        return isset(self::COEFFICIENTS[$rubrique ?? '']);
    }
}
