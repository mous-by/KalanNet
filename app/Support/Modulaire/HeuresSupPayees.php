<?php

namespace App\Support\Modulaire;

use App\Models\Ecole;
use App\Models\Emargement;
use App\Models\Enseignant;
use App\Models\Presence;
use App\Support\SchemaExiste;
use Carbon\Carbon;

/**
 * Heures supplémentaires PAYÉES par un IFP privé (école privée en formation modulaire) à ses CDI et CDD, à part du
 * salaire fixe. Semaine par semaine : heures émargées et validées moins le volume normal de la carrière, jamais
 * négatif (la règle « administration = 0 h » est celle du public et ne s'applique pas ici). Une semaine compte dans le mois de son lundi, avec tous ses
 * jours. Taux : celui de l'heure supplémentaire, sinon le prix de l'heure.
 * Les vacataires (payés à l'heure) et les écoles publiques (heures payées par l'État, voir HeuresSupplementaires) ne sont pas concernés.
 */
class HeuresSupPayees
{
    public const CONTRATS = ['CDI', 'CDD'];

    /** Établissements concernés : un seul endroit à élargir (université…). */
    public static function ecoleConcernee(?Ecole $ecole): bool
    {
        return $ecole !== null && (bool) ($ecole->formation_modulaire ?? false) && !$ecole->estPublique()
            && SchemaExiste::colonne('enseignants', 'taux_heure_sup');
    }

    public static function concerne(Enseignant $enseignant, ?Ecole $ecole = null): bool
    {
        return in_array(strtoupper((string) $enseignant->type_contrat_enseignant), self::CONTRATS, true)
            && self::ecoleConcernee($ecole ?? Ecole::withoutGlobalScopes()->find($enseignant->id_ecole));
    }

    public static function taux(Enseignant $enseignant): float
    {
        return (float) ($enseignant->taux_heure_sup ?: $enseignant->prix_heure ?: 0);
    }

    /**
     * @return array{normal: ?float, heures: float, sup: float, taux: float, montant: float,
     *               semaines: array<int, array{du: string, au: string, heures: float, sup: float}>}
     */
    public static function mois(Enseignant $enseignant, int $annee, int $mois, string $source = 'emargement'): array
    {
        $normal = CarriereEnseignant::volumeNormal(CarriereEnseignant::lire($enseignant->id_enseignant), $enseignant);
        $debutMois = Carbon::create($annee, $mois, 1)->startOfDay();
        $lundi = $debutMois->copy()->startOfWeek(Carbon::MONDAY);
        if ($lundi->lt($debutMois)) {
            $lundi->addWeek();
        }

        $semaines = [];
        for (; $lundi->month === $mois && $lundi->year === $annee; $lundi->addWeek()) {
            $dimanche = $lundi->copy()->endOfWeek(Carbon::SUNDAY);
            $heures = self::heuresValidees($enseignant, $source, $lundi, $dimanche);
            $semaines[] = [
                'du' => $lundi->toDateString(), 'au' => $dimanche->toDateString(), 'heures' => $heures,
                'sup' => $normal === null ? 0.0 : max(0.0, round($heures - $normal, 2)),
            ];
        }

        $sup = round(array_sum(array_column($semaines, 'sup')), 2);
        $taux = self::taux($enseignant);

        return [
            'normal' => $normal,
            'heures' => round(array_sum(array_column($semaines, 'heures')), 2),
            'sup' => $sup,
            'taux' => $taux,
            'montant' => round($sup * $taux),
            'semaines' => $semaines,
        ];
    }

    private static function heuresValidees(Enseignant $enseignant, string $source, Carbon $du, Carbon $au): float
    {
        $requete = $source === 'presence'
            ? Presence::query()->whereBetween('date_presence', [$du->copy()->startOfDay(), $au->copy()->endOfDay()])
            : Emargement::query()->whereBetween('date_emargement', [$du->copy()->startOfDay(), $au->copy()->endOfDay()]);

        return (float) $requete->where('id_enseignant', $enseignant->id_enseignant)->where('valide', 1)->sum('nombre_heure');
    }
}
