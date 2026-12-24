<?php

namespace App\Support\Modulaire;

/**
 * Règles de calcul de la formation modulaire (confirmées par le DE de l'IFP de Ségou, décembre 2026).
 *
 * - Notes sur 100. Un absent a 0.
 * - Sessions sans limite ; la note retenue est celle de la dernière session passée
 *   (le document de saisie a deux colonnes : la 3e session et les suivantes écrasent la colonne 2).
 * - Observation : Validé si la note retenue atteint le seuil du module, sinon Session ;
 *   Non évalué tant que le module n'a pas été évalué dans la cohorte.
 * - Moyenne = Σ (note retenue × coefficient) ÷ Σ coefficients des modules évalués ;
 *   un module évalué sans note pour l'apprenant compte 0.
 */
class CalculModulaire
{
    public const VALIDE = 'valide';
    public const SESSION = 'session';
    public const NON_EVALUE = 'non_evalue';

    public const LIBELLES = [
        self::VALIDE => 'Validé',
        self::SESSION => 'Session',
        self::NON_EVALUE => 'Non évalué',
    ];

    /**
     * Note retenue parmi les sessions, rangées par numéro de session (1, 2, 3…).
     * Une session passée sans note (absent) vaut 0 ; null si l'apprenant n'a passé aucune session.
     *
     * @param  array<int, float|int|null|array{note: float|int|null, absent?: bool}>  $sessions
     */
    public static function noteRetenue(array $sessions): ?float
    {
        if ($sessions === []) {
            return null;
        }
        ksort($sessions);
        $derniere = end($sessions);
        if (is_array($derniere)) {
            return !empty($derniere['absent']) || $derniere['note'] === null ? 0.0 : (float) $derniere['note'];
        }

        return $derniere === null ? 0.0 : (float) $derniere;
    }

    /** Les deux colonnes du document : Session 1, et Session 2 = la dernière session après la première. */
    public static function colonnes(array $sessions): array
    {
        ksort($sessions);
        $notes = array_map(fn ($s) => is_array($s) ? (!empty($s['absent']) || $s['note'] === null ? 0.0 : (float) $s['note']) : ($s === null ? 0.0 : (float) $s), $sessions);
        $premiere = $notes === [] ? null : reset($notes);

        return ['session1' => $premiere, 'session2' => count($notes) > 1 ? end($notes) : null];
    }

    /** Observation d'un module pour un apprenant. */
    public static function observation(?float $noteRetenue, float $seuil, bool $moduleEvalue): string
    {
        if (!$moduleEvalue) {
            return self::NON_EVALUE;
        }

        return ($noteRetenue ?? 0.0) >= $seuil ? self::VALIDE : self::SESSION;
    }

    /**
     * Moyenne pondérée sur 100, arrondie à 2 décimales ; null si aucun module n'est évalué.
     *
     * @param  iterable<array{note: ?float, coefficient: float, evalue: bool}>  $modules
     */
    public static function moyenne(iterable $modules): ?float
    {
        $points = 0.0;
        $coefficients = 0.0;
        foreach ($modules as $module) {
            if (empty($module['evalue'])) {
                continue;
            }
            $coefficient = (float) ($module['coefficient'] ?? 1);
            $points += ((float) ($module['note'] ?? 0)) * $coefficient;
            $coefficients += $coefficient;
        }

        return $coefficients > 0 ? round($points / $coefficients, 2) : null;
    }
}
