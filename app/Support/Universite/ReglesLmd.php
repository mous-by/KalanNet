<?php

namespace App\Support\Universite;

use App\Models\Ecole;

/**
 * Règles de calcul d'une école LMD, modifiables par l'école (valeurs par défaut entre parenthèses) :
 * - note d'un élément : (devoir × 1 + examen × 2) ÷ 3 ; le rattrapage garde la meilleure note, ou remplace l'examen ;
 * - UE acquise à 10/20 ; compensation des UE dans le semestre, et des deux semestres de l'année ;
 * - une UE « non compensable » (projet tutoré, stage) doit être acquise pour elle-même ;
 * - passage au niveau suivant avec 45 crédits sur 60 au moins (les UE manquantes restent dues : dettes) ;
 * - le jury peut ajouter jusqu'à 1 point à la moyenne d'un semestre, avec un motif ;
 * - documents : tutelle (en-tête) et signataire des relevés et du procès-verbal.
 */
class ReglesLmd
{
    public const DEFAUT = [
        'poids_devoir' => 1.0,
        'poids_examen' => 2.0,
        'rattrapage' => 'meilleure',
        'seuil' => 10.0,
        'compensation_ue' => true,
        'compensation_semestres' => true,
        'credits_passage' => 45,
        'points_jury_max' => 1.0,
        'tutelle' => self::TUTELLE,
        'signataire_titre' => 'Le Directeur des études',
        'signataire_nom' => '',
    ];

    public const TUTELLE = 'MINISTÈRE DE L’ENSEIGNEMENT SUPÉRIEUR ET DE LA RECHERCHE SCIENTIFIQUE';

    public const RATTRAPAGES = [
        'meilleure' => 'La meilleure note est gardée (rattrapage ou première session)',
        'remplace' => 'La note de rattrapage remplace celle de l\'examen',
    ];

    public static function lire(?Ecole $ecole): array
    {
        $regles = $ecole?->lmd_regles;
        if (is_string($regles)) {
            $regles = json_decode($regles, true);
        }

        $r = array_replace(self::DEFAUT, array_intersect_key(is_array($regles) ? $regles : [], self::DEFAUT));

        return [
            'poids_devoir' => (float) $r['poids_devoir'],
            'poids_examen' => (float) $r['poids_examen'],
            'rattrapage' => isset(self::RATTRAPAGES[$r['rattrapage']]) ? $r['rattrapage'] : self::DEFAUT['rattrapage'],
            'seuil' => (float) $r['seuil'],
            'compensation_ue' => (bool) $r['compensation_ue'],
            'compensation_semestres' => (bool) $r['compensation_semestres'],
            'credits_passage' => (int) $r['credits_passage'],
            'points_jury_max' => (float) $r['points_jury_max'],
            'tutelle' => trim((string) $r['tutelle']) ?: self::TUTELLE,
            'signataire_titre' => trim((string) $r['signataire_titre']) ?: self::DEFAUT['signataire_titre'],
            'signataire_nom' => trim((string) $r['signataire_nom']),
        ];
    }

    public static function validation(): array
    {
        return [
            'poids_devoir' => 'required|numeric|min:0|max:10',
            'poids_examen' => 'required|numeric|min:0.5|max:10',
            'rattrapage' => 'required|in:'.implode(',', array_keys(self::RATTRAPAGES)),
            'seuil' => 'required|numeric|min:1|max:20',
            'compensation_ue' => 'nullable|boolean',
            'compensation_semestres' => 'nullable|boolean',
            'credits_passage' => 'required|integer|min:0|max:60',
            'points_jury_max' => 'nullable|numeric|min:0|max:5',
            'tutelle' => 'nullable|string|max:200',
            'signataire_titre' => 'nullable|string|max:100',
            'signataire_nom' => 'nullable|string|max:100',
        ];
    }

    public static function normaliser(array $data): array
    {
        return [
            'poids_devoir' => (float) $data['poids_devoir'],
            'poids_examen' => (float) $data['poids_examen'],
            'rattrapage' => $data['rattrapage'],
            'seuil' => (float) $data['seuil'],
            'compensation_ue' => !empty($data['compensation_ue']),
            'compensation_semestres' => !empty($data['compensation_semestres']),
            'credits_passage' => (int) $data['credits_passage'],
            'points_jury_max' => (float) ($data['points_jury_max'] ?? self::DEFAUT['points_jury_max']),
            'tutelle' => trim((string) ($data['tutelle'] ?? '')) ?: self::TUTELLE,
            'signataire_titre' => trim((string) ($data['signataire_titre'] ?? '')) ?: self::DEFAUT['signataire_titre'],
            'signataire_nom' => trim((string) ($data['signataire_nom'] ?? '')),
        ];
    }

    /** « (devoir × 1 + examen × 2) ÷ 3 » pour l'écran. */
    public static function formule(array $r): string
    {
        $f = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');

        return '(devoir × '.$f($r['poids_devoir']).' + examen × '.$f($r['poids_examen']).') ÷ '.$f($r['poids_devoir'] + $r['poids_examen']);
    }
}
