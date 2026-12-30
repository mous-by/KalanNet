<?php

namespace App\Support\Universite;

use App\Models\AnneeScolaire;
use App\Models\Ecole;
use App\Models\Enseignant;
use App\Models\LmdSeance;
use App\Support\SchemaExiste;
use Carbon\Carbon;

/**
 * Service des enseignants de licence et leur rémunération (grille de l'établissement, valeurs par défaut modifiables) :
 * - séances validées (CM, TD, TP) ; équivalent TD : 1 h de CM = 1,5 h TD, 1 h de TP = 1 h TD ;
 * - vacataire (VCT) : chaque heure est payée au tarif de son grade pour ce type de cours ;
 * - permanent (CDI, CDD) : son salaire couvre ses heures dues (en équivalent TD, sur l'année universitaire) ;
 *   au-delà, les heures complémentaires sont payées au taux complémentaire de son grade, le mois où elles sont faites.
 * Les tarifs sont à 0 tant que l'établissement ne les a pas renseignés : rien n'est inventé.
 */
class ServiceEnseignants
{
    public const TYPES = ['CM' => 'Cours magistral', 'TD' => 'Travaux dirigés', 'TP' => 'Travaux pratiques'];

    public const GRADES = [
        'assistant' => 'Assistant',
        'maitre_assistant' => 'Maître-assistant',
        'maitre_conferences' => 'Maître de conférences',
        'professeur' => 'Professeur',
        'autre' => 'Autre intervenant',
    ];

    public const PERMANENTS = ['CDI', 'CDD'];

    public const EQUIVALENCES = ['CM' => 1.5, 'TD' => 1.0, 'TP' => 1.0];

    public const HEURES_DUES = 192.0;

    /** Grille de l'établissement : équivalences et, par grade, heures dues et tarifs (F par heure). */
    public static function grille(?Ecole $ecole): array
    {
        $brut = $ecole?->lmd_remuneration;
        if (is_string($brut)) {
            $brut = json_decode($brut, true);
        }
        $brut = is_array($brut) ? $brut : [];

        $equivalences = [];
        foreach (self::EQUIVALENCES as $type => $defaut) {
            $v = $brut['equivalences'][$type] ?? null;
            $equivalences[$type] = is_numeric($v) && $v > 0 ? (float) $v : $defaut;
        }
        $grades = [];
        foreach (self::GRADES as $cle => $libelle) {
            $g = $brut['grades'][$cle] ?? [];
            $grades[$cle] = ['libelle' => $libelle, 'heures_dues' => is_numeric($g['heures_dues'] ?? null) ? (float) $g['heures_dues'] : self::HEURES_DUES];
            foreach ([...array_keys(self::TYPES), 'complementaire'] as $tarif) {
                $grades[$cle][$tarif] = is_numeric($g[$tarif] ?? null) ? max(0.0, (float) $g[$tarif]) : 0.0;
            }
        }

        return ['equivalences' => $equivalences, 'grades' => $grades];
    }

    public static function validation(): array
    {
        $regles = ['equivalences' => 'required|array'];
        foreach (array_keys(self::TYPES) as $type) {
            $regles["equivalences.{$type}"] = 'required|numeric|min:0.1|max:5';
        }
        foreach (array_keys(self::GRADES) as $cle) {
            $regles["grades.{$cle}.heures_dues"] = 'required|numeric|min:0|max:1000';
            foreach ([...array_keys(self::TYPES), 'complementaire'] as $tarif) {
                $regles["grades.{$cle}.{$tarif}"] = 'nullable|numeric|min:0|max:1000000';
            }
        }

        return $regles;
    }

    public static function normaliser(array $data): array
    {
        $grille = ['equivalences' => [], 'grades' => []];
        foreach (array_keys(self::TYPES) as $type) {
            $grille['equivalences'][$type] = (float) $data['equivalences'][$type];
        }
        foreach (array_keys(self::GRADES) as $cle) {
            $grille['grades'][$cle]['heures_dues'] = (float) $data['grades'][$cle]['heures_dues'];
            foreach ([...array_keys(self::TYPES), 'complementaire'] as $tarif) {
                $grille['grades'][$cle][$tarif] = (float) ($data['grades'][$cle][$tarif] ?? 0);
            }
        }

        return $grille;
    }

    public static function ecoleConcernee(?Ecole $ecole): bool
    {
        return $ecole !== null && ($ecole->estSuperieur() || (bool) ($ecole->enseignement_superieur ?? false))
            && SchemaExiste::table('lmd_seances');
    }

    public static function estPermanent(Enseignant $enseignant): bool
    {
        return in_array(strtoupper((string) $enseignant->type_contrat_enseignant), self::PERMANENTS, true);
    }

    public static function estVacataire(Enseignant $enseignant): bool
    {
        return strtoupper((string) $enseignant->type_contrat_enseignant) === 'VCT';
    }

    /** Établissement de l'enseignant, lu une fois par requête (la paie passe les enseignants un par un). */
    private static function ecoleDe(Enseignant $enseignant): ?Ecole
    {
        $cle = 'lmd_ecole_'.(int) $enseignant->id_ecole;
        if (!request()->attributes->has($cle)) {
            request()->attributes->set($cle, Ecole::withoutGlobalScopes()->find($enseignant->id_ecole));
        }

        return request()->attributes->get($cle);
    }

    /** Grade de l'enseignant dans la grille (« autre » s'il n'est pas renseigné). */
    public static function grade(Enseignant $enseignant): string
    {
        $g = (string) ($enseignant->grade_universitaire ?? '');

        return isset(self::GRADES[$g]) ? $g : 'autre';
    }

    /** Heures validées par type de cours entre deux dates (incluses). @return array<string, float> */
    public static function heures(Enseignant $enseignant, Carbon|string $du, Carbon|string $au): array
    {
        // Une requête par période pour tous les enseignants de l'établissement (la paie les interroge un par un).
        $periode = [Carbon::parse($du)->toDateString(), Carbon::parse($au)->toDateString()];
        $cle = 'lmd_heures_'.(int) $enseignant->id_ecole.'_'.implode('_', $periode);
        if (!request()->attributes->has($cle)) {
            request()->attributes->set($cle, LmdSeance::withoutGlobalScopes()->where('id_ecole', $enseignant->id_ecole)->where('valide', true)
                ->whereBetween('date_seance', $periode)->groupBy('id_enseignant', 'type')
                ->selectRaw('id_enseignant, type, sum(heures) as h')->get()->groupBy('id_enseignant')
                ->map(fn ($lignes) => $lignes->pluck('h', 'type')));
        }
        $parType = request()->attributes->get($cle)->get($enseignant->id_enseignant, collect());

        return array_map(fn ($t) => round((float) ($parType[$t] ?? 0), 2), array_combine(array_keys(self::TYPES), array_keys(self::TYPES)));
    }

    public static function equivalentTd(array $heures, array $grille): float
    {
        return round(array_sum(array_map(fn ($t) => ($heures[$t] ?? 0) * $grille['equivalences'][$t], array_keys(self::TYPES))), 2);
    }

    /** Vacations d'un mois : heures par type × tarif du grade. */
    public static function vacations(Enseignant $enseignant, int $annee, int $mois, ?Ecole $ecole = null): array
    {
        $grille = self::grille($ecole ?? self::ecoleDe($enseignant));
        $grade = self::grade($enseignant);
        $debut = Carbon::create($annee, $mois, 1)->startOfDay();
        $heures = self::heures($enseignant, $debut, $debut->copy()->endOfMonth());
        $tarifs = array_intersect_key($grille['grades'][$grade], self::TYPES);
        $montant = round(array_sum(array_map(fn ($t) => $heures[$t] * $tarifs[$t], array_keys(self::TYPES))));
        $sansTarif = array_keys(array_filter(self::TYPES, fn ($l, $t) => $heures[$t] > 0 && $tarifs[$t] <= 0, ARRAY_FILTER_USE_BOTH));

        return [
            'grade' => $grade,
            'heures' => round(array_sum($heures), 2),
            'par_type' => $heures,
            'tarifs' => $tarifs,
            'montant' => (float) $montant,
            'sans_tarif' => $sansTarif,
            'detail' => self::detail($heures, $tarifs).' · '.self::GRADES[$grade],
        ];
    }

    /** « CM 4 h × 10 000 F · TD 6 h × 7 500 F » */
    public static function detail(array $heures, array $tarifs): string
    {
        $f = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
        $parts = [];
        foreach (self::TYPES as $t => $l) {
            if (($heures[$t] ?? 0) > 0) {
                $parts[] = "{$t} {$f($heures[$t])} h × ".(($tarifs[$t] ?? 0) > 0 ? number_format($tarifs[$t], 0, ',', ' ').' F' : 'tarif à renseigner');
            }
        }

        return $parts ? implode(' · ', $parts) : 'Aucune séance validée';
    }

    /** Année universitaire qui contient la date (années partagées). */
    public static function anneeDe(Carbon $date): ?AnneeScolaire
    {
        return AnneeScolaire::withoutGlobalScopes()->whereNull('id_ecole')
            ->where('date_debut', '<=', $date->toDateString())->where('date_fin', '>=', $date->toDateString())
            ->orderByDesc('date_debut')->first()
            ?? AnneeScolaire::withoutGlobalScopes()->where('date_debut', '<=', $date->toDateString())
                ->where('date_fin', '>=', $date->toDateString())->orderByDesc('date_debut')->first();
    }

    /**
     * Heures complémentaires d'un permanent pour un mois : équivalent TD cumulé depuis le début de l'année universitaire,
     * au-delà des heures dues de son grade ; la part du mois = cumul à la fin du mois − cumul à la fin du mois précédent.
     * Même forme que les heures supplémentaires de la paie (normal, heures, sup, taux, montant).
     */
    public static function complementaires(Enseignant $enseignant, int $annee, int $mois, ?Ecole $ecole = null): array
    {
        $grille = self::grille($ecole ?? self::ecoleDe($enseignant));
        $grade = self::grade($enseignant);
        $dues = $grille['grades'][$grade]['heures_dues'];
        $taux = $grille['grades'][$grade]['complementaire'];
        $debutMois = Carbon::create($annee, $mois, 1)->startOfDay();
        $finMois = $debutMois->copy()->endOfMonth();
        $anneeU = self::anneeDe($debutMois);
        $debutAnnee = $anneeU?->date_debut ? Carbon::parse($anneeU->date_debut)->startOfDay() : $debutMois;

        $cumul = fn (Carbon $fin) => $fin->lt($debutAnnee) ? 0.0 : self::equivalentTd(self::heures($enseignant, $debutAnnee, $fin), $grille);
        $fin = $cumul($finMois);
        $avant = $cumul($debutMois->copy()->subDay());
        $sup = round(max(0.0, $fin - $dues) - max(0.0, $avant - $dues), 2);
        $f = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');

        return [
            'normal' => null,
            'libelle' => "Heures complémentaires : au-delà de {$f($dues)} h éq. TD dans l'année ({$f($fin)} h faites)",
            'heures' => round($fin - $avant, 2),
            'cumul' => $fin,
            'dues' => $dues,
            'sup' => $sup,
            'taux' => $taux,
            'montant' => round($sup * $taux),
            'semaines' => [],
        ];
    }

    /** Bilan d'une année universitaire pour un enseignant : heures par type, équivalent TD, dues, complémentaires, vacations. */
    public static function bilan(Enseignant $enseignant, AnneeScolaire $annee, array $grille): array
    {
        $heures = self::heures($enseignant, $annee->date_debut ?? now()->startOfYear(), $annee->date_fin ?? now()->endOfYear());
        $grade = self::grade($enseignant);
        $eq = self::equivalentTd($heures, $grille);
        $dues = $grille['grades'][$grade]['heures_dues'];
        $permanent = self::estPermanent($enseignant);
        $tarifs = $grille['grades'][$grade];

        return [
            'grade' => $grade,
            'par_type' => $heures,
            'heures' => round(array_sum($heures), 2),
            'equivalent_td' => $eq,
            'dues' => $permanent ? $dues : null,
            'complementaires' => $permanent ? round(max(0.0, $eq - $dues), 2) : null,
            'a_payer' => $permanent
                ? round(max(0.0, $eq - $dues) * $tarifs['complementaire'])
                : (self::estVacataire($enseignant) ? round(array_sum(array_map(fn ($t) => $heures[$t] * $tarifs[$t], array_keys(self::TYPES)))) : null),
            'en_attente' => (int) LmdSeance::withoutGlobalScopes()->where('id_enseignant', $enseignant->id_enseignant)->where('id_annee', $annee->id_anneeScolaire)->where('valide', false)->count(),
        ];
    }
}
