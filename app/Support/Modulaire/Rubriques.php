<?php

namespace App\Support\Modulaire;

/**
 * Catégorie d'un module (approche par compétences), comme à l'IFP de Ségou :
 *  - particulière : les compétences du métier ;
 *  - générale (ou transversale) : métier et formation, santé et sécurité, communication, recherche d'emploi, stage… ;
 *  - disciplinaire : l'enseignement général (maths, physique-chimie, français, anglais, EPS, ECM…), absent du
 *    relevé de compétences, de la moyenne et de la condition du diplôme.
 *
 * Coefficients par défaut 3 / 1,5 / 1,5 : ils pèsent les copies dans les frais de correction (et la moyenne si
 * l'école choisit la moyenne pondérée). Chaque école peut les changer (ReglesModulaires).
 */
class Rubriques
{
    public const PARTICULIERE = 'particuliere';
    public const GENERALE = 'generale';
    public const TRANSVERSALE = 'transversale';
    public const DISCIPLINAIRE = 'disciplinaire';

    public const COEFFICIENTS = [
        self::PARTICULIERE => 3.0,
        self::GENERALE => 1.5,
        self::TRANSVERSALE => 1.5,
        self::DISCIPLINAIRE => 1.5,
    ];

    public const LIBELLES = [
        self::PARTICULIERE => 'Compétence particulière',
        self::GENERALE => 'Compétence générale',
        self::TRANSVERSALE => 'Compétence transversale',
        self::DISCIPLINAIRE => 'Disciplinaire (enseignement général)',
    ];

    /** Catégories réglables par l'école (la transversale suit la générale). */
    public const REGLABLES = [self::PARTICULIERE, self::GENERALE, self::DISCIPLINAIRE];

    /** @param  array<string, float>|null  $coefficients  coefficients de l'école (ReglesModulaires) */
    public static function coefficient(?string $rubrique, ?array $coefficients = null): float
    {
        $coefficients = ($coefficients ?? []) + self::COEFFICIENTS;
        $rubrique = $rubrique === self::TRANSVERSALE ? self::GENERALE : $rubrique;

        return (float) ($coefficients[$rubrique ?? ''] ?? $coefficients[self::PARTICULIERE]);
    }

    public static function valide(?string $rubrique): bool
    {
        return isset(self::COEFFICIENTS[$rubrique ?? '']);
    }

    public static function estDisciplinaire(?string $rubrique): bool
    {
        return $rubrique === self::DISCIPLINAIRE;
    }
}
