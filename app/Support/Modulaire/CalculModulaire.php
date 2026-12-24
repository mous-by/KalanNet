<?php

namespace App\Support\Modulaire;

/**
 * Règles de calcul de la formation modulaire (IFP de Ségou, décembre 2026) ;
 * chaque école peut changer la note retenue et la moyenne (ReglesModulaires).
 *
 * - Notes sur 100. Un absent a 0.
 * - Sessions sans limite ; le document a deux colonnes : Session 1, et Session 2 que la 3e session et les
 *   suivantes écrasent. Note retenue : la meilleure des deux colonnes (par défaut), ou la dernière session si l'école
 *   le choisit.
 * - Observation : Validé si la note retenue atteint le seuil du module, sinon Session ;
 *   Non évalué tant que le module n'a pas été évalué dans la cohorte.
 * - Moyenne simple des notes retenues des modules évalués (par défaut), ou pondérée par les coefficients des
 *   catégories ; un module évalué sans note pour l'apprenant compte 0.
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
     * Par défaut la meilleure des deux colonnes du document (Session 1 et dernière session).
     *
     * @param  array<int, float|int|null|array{note: float|int|null, absent?: bool}>  $sessions
     */
    public static function noteRetenue(array $sessions, string $regle = ReglesModulaires::MEILLEURE): ?float
    {
        if ($sessions === []) {
            return null;
        }
        $colonnes = self::colonnes($sessions);
        if ($regle === ReglesModulaires::DERNIERE || $colonnes['session2'] === null) {
            return $colonnes['session2'] ?? $colonnes['session1'];
        }

        return max($colonnes['session1'], $colonnes['session2']);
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
     * Moyenne sur 100, arrondie à 2 décimales ; null si aucun module n'est évalué.
     * Simple par défaut ; pondérée par le coefficient de chaque module si l'école le choisit.
     *
     * @param  iterable<array{note: ?float, coefficient?: float, evalue: bool}>  $modules
     */
    public static function moyenne(iterable $modules, bool $ponderee = false): ?float
    {
        $points = 0.0;
        $coefficients = 0.0;
        foreach ($modules as $module) {
            if (empty($module['evalue'])) {
                continue;
            }
            $coefficient = $ponderee ? (float) ($module['coefficient'] ?? 1) : 1.0;
            $points += ((float) ($module['note'] ?? 0)) * $coefficient;
            $coefficients += $coefficient;
        }

        return $coefficients > 0 ? round($points / $coefficients, 2) : null;
    }
}
