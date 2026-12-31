<?php

namespace App\Support;

use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use Illuminate\Support\Collection;

/**
 * Emploi du temps individuel d'un enseignant : tous ses cours de l'année, toutes classes confondues, rangés par
 * créneau horaire et par jour, et le nombre d'heures par semaine (somme des durées des cours).
 */
class EmploiDuTempsIndividuel
{
    public const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];

    private ?Collection $cours = null;

    public function __construct(public readonly Enseignant $enseignant, public readonly int $idAnnee)
    {
    }

    /**
     * Écoles concernées : celles qui calculent les heures supplémentaires (formation modulaire, lycée public).
     * Une école classique ne voit ni ne télécharge d'emploi du temps individuel.
     */
    public static function concerne(?int $idEcole): bool
    {
        if (!$idEcole) {
            return false;
        }

        return (bool) \App\Models\Ecole::withoutGlobalScopes()->whereKey($idEcole)->value('formation_modulaire')
            || \App\Support\Modulaire\CarriereEnseignant::secondairePublic($idEcole);
    }

    public function cours(): Collection
    {
        return $this->cours ??= EmploiDuTemps::with(['classe', 'matiere', 'module'])
            ->where('id_enseignant', $this->enseignant->id_enseignant)
            ->where('id_annee_scolaire', $this->idAnnee)
            ->whereHas('classe', fn ($q) => $q->where('idEcole', $this->enseignant->id_ecole))
            ->orderBy('heure_debut')
            ->get();
    }

    /** Créneaux distincts « HH:MM-HH:MM », dans l'ordre de la journée. */
    public function creneaux(): array
    {
        return $this->cours()->map(fn ($c) => self::creneau($c))->unique()->sort()->values()->all();
    }

    /** [jour][créneau] => cours (plusieurs classes au même créneau : toutes listées). */
    public function placement(): array
    {
        $placement = [];
        foreach ($this->cours() as $c) {
            $placement[$c->jour][self::creneau($c)][] = $c;
        }

        return $placement;
    }

    public function joursAffiches(): array
    {
        $placement = $this->placement();

        return array_values(array_filter(self::JOURS, fn ($j) => $j !== 'Samedi' || !empty($placement['Samedi'])));
    }

    /** Heures de cours par semaine. Deux classes réunies au même créneau ne comptent qu'une fois. */
    public function heuresParSemaine(): float
    {
        return round($this->cours()->unique(fn ($c) => $c->jour.'|'.self::creneau($c))
            ->sum(fn ($c) => self::duree($c)), 2);
    }

    public static function creneau(EmploiDuTemps $c): string
    {
        return substr((string) $c->heure_debut, 0, 5).'-'.substr((string) $c->heure_fin, 0, 5);
    }

    public static function duree(EmploiDuTemps $c): float
    {
        $debut = strtotime('1970-01-01 '.$c->heure_debut.' UTC');
        $fin = strtotime('1970-01-01 '.$c->heure_fin.' UTC');

        return $debut !== false && $fin !== false && $fin > $debut ? ($fin - $debut) / 3600 : 0.0;
    }

    /** 18 → « 18 h », 1,5 → « 1 h 30 ». */
    public static function format(float $heures): string
    {
        $h = (int) floor($heures);
        $min = (int) round(($heures - $h) * 60);

        return $h.' h'.($min ? ' '.str_pad((string) $min, 2, '0', STR_PAD_LEFT) : '');
    }
}
