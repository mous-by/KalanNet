<?php

namespace App\Support\Modulaire;

use App\Models\Ecole;

/**
 * Règles de calcul de la formation modulaire d'une école, publique ou privée. Sans réglage, ce sont celles de
 * l'IFP de Ségou : meilleure des deux colonnes (session 1, dernière session), moyenne simple
 * des modules évalués, coefficients 3 / 1,5 / 1,5 réservés aux frais de correction.
 */
class ReglesModulaires
{
    public const MEILLEURE = 'meilleure';
    public const DERNIERE = 'derniere';
    public const SIMPLE = 'simple';
    public const PONDEREE = 'ponderee';

    public const NOTES_RETENUES = [
        self::MEILLEURE => 'Meilleure note entre la 1re session et la dernière',
        self::DERNIERE => 'Note de la dernière session passée',
    ];

    public const MOYENNES = [
        self::SIMPLE => 'Moyenne simple des modules évalués',
        self::PONDEREE => 'Moyenne pondérée par les coefficients des catégories',
    ];

    /** @var array<int, self> une lecture par école et par requête */
    private static array $cache = [];

    /** @param  array<string, float>  $coefficients */
    public function __construct(public string $noteRetenue = self::MEILLEURE, public string $moyenne = self::SIMPLE, public array $coefficients = [])
    {
        $this->coefficients = array_intersect_key($coefficients, array_flip(Rubriques::REGLABLES)) + array_intersect_key(Rubriques::COEFFICIENTS, array_flip(Rubriques::REGLABLES));
    }

    public static function pour(?int $idEcole): self
    {
        if (!$idEcole) {
            return new self();
        }

        return self::$cache[$idEcole] ??= self::depuis(Ecole::withoutGlobalScopes()->find($idEcole));
    }

    public static function depuis(?Ecole $ecole): self
    {
        $coefficients = $ecole?->modulaire_coefficients;
        if (is_string($coefficients)) {
            $coefficients = json_decode($coefficients, true);
        }

        return new self(
            isset(self::NOTES_RETENUES[$ecole?->modulaire_note_retenue ?? '']) ? $ecole->modulaire_note_retenue : self::MEILLEURE,
            isset(self::MOYENNES[$ecole?->modulaire_moyenne ?? '']) ? $ecole->modulaire_moyenne : self::SIMPLE,
            array_map('floatval', array_filter((array) $coefficients, fn ($v) => is_numeric($v) && $v > 0)),
        );
    }

    /** Après un changement de réglage. */
    public static function oublier(?int $idEcole = null): void
    {
        if ($idEcole) {
            unset(self::$cache[$idEcole]);
        } else {
            self::$cache = [];
        }
    }

    public function coefficient(?string $rubrique): float
    {
        return Rubriques::coefficient($rubrique, $this->coefficients);
    }

    public function parDefaut(): bool
    {
        return $this->noteRetenue === self::MEILLEURE && $this->moyenne === self::SIMPLE
            && $this->coefficients == array_intersect_key(Rubriques::COEFFICIENTS, array_flip(Rubriques::REGLABLES));
    }
}
