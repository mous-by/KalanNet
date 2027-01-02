<?php

namespace App\Support;

use App\Models\AnneeScolaire;
use Illuminate\Support\Carbon;

/**
 * Mois payés d'un paiement de frais scolaires : choisis par le caissier parmi
 * les mois de l'année scolaire, enregistrés « 2026-10,2026-11 » et imprimés
 * sur le reçu (« Octobre – Novembre 2026 »).
 */
class MoisPayes
{
    /** Mois de l'année scolaire : ['2026-10' => 'Octobre 2026', …] (12 mois par défaut). */
    public static function options(?AnneeScolaire $annee): array
    {
        $debut = self::date($annee?->date_debut);
        $fin = self::date($annee?->date_fin);
        if (!$debut || !$fin || $fin->lt($debut)) {
            $debut = now()->month >= 9 ? now()->setMonth(9) : now()->subYear()->setMonth(9);
            $fin = $debut->copy()->addMonths(11);
        }
        $options = [];
        for ($mois = $debut->copy()->startOfMonth(), $n = 0; $mois->lte($fin) && $n < 24; $mois->addMonth(), $n++) {
            $options[$mois->format('Y-m')] = self::nom($mois);
        }

        return $options;
    }

    /** Mois reçus du formulaire, gardés seulement s'ils sont dans la liste ; null si aucun. */
    public static function normaliser($valeurs, array $options): ?string
    {
        $choisis = collect(is_array($valeurs) ? $valeurs : explode(',', (string) $valeurs))
            ->map(fn ($m) => trim((string) $m))
            ->filter(fn ($m) => isset($options[$m]))
            ->unique()->sort()->values();

        return $choisis->isEmpty() ? null : $choisis->implode(',');
    }

    /** « Octobre 2026 », « Octobre – Décembre 2026 » (mois qui se suivent) ou « Octobre 2026, Janvier 2027 ». */
    public static function libelle(?string $valeur): ?string
    {
        $mois = collect(explode(',', (string) $valeur))->map(fn ($m) => trim($m))
            ->filter(fn ($m) => preg_match('/^\d{4}-\d{2}$/', $m))->unique()->sort()->values()
            ->map(fn ($m) => Carbon::createFromFormat('Y-m-d', $m.'-01'));
        if ($mois->isEmpty()) {
            return null;
        }
        if ($mois->count() === 1) {
            return self::nom($mois[0]);
        }
        $suivis = $mois->keys()->every(fn ($i) => $i === 0 || $mois[$i - 1]->copy()->addMonth()->format('Y-m') === $mois[$i]->format('Y-m'));
        if ($suivis) {
            $premier = $mois->first();
            $dernier = $mois->last();

            return ($premier->year === $dernier->year ? self::nomSeul($premier) : self::nom($premier)).' – '.self::nom($dernier);
        }

        return $mois->map(fn ($m) => self::nom($m))->implode(', ');
    }

    private static function nom(Carbon $mois): string
    {
        return self::nomSeul($mois).' '.$mois->year;
    }

    private static function nomSeul(Carbon $mois): string
    {
        return \Illuminate\Support\Str::ucfirst($mois->copy()->locale(app()->getLocale())->translatedFormat('F'));
    }

    private static function date($valeur): ?Carbon
    {
        try {
            return $valeur ? Carbon::parse((string) $valeur)->startOfMonth() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
