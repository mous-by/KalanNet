<?php

namespace App\Support;

use App\Models\AnneeScolaire;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Année scolaire affichée, choisie dans la barre du haut : celle en cours tant que l'utilisateur n'en a pas
 * choisi une autre. Elle sert de valeur par défaut aux listes, tableaux et rapports ; une page garde son propre
 * filtre d'année quand on en choisit une dans la page. Les enregistrements (inscription, paiement, note…) ne
 * l'utilisent pas : ils restent sur l'année réellement en cours.
 */
class AnneeAffichee
{
    public const CLE = 'annee_affichee';

    /** Années proposées (communes et propres à l'école), la plus récente d'abord. */
    public static function annees(): Collection
    {
        return AnneeScolaire::query()->orderByDesc('date_debut')->orderByDesc('id_anneeScolaire')->get();
    }

    public static function annee(?int $idEcole = null): ?AnneeScolaire
    {
        $idEcole ??= session('idEcole') ? (int) session('idEcole') : (Auth::user()?->idEcole ? (int) Auth::user()->idEcole : null);
        $id = session(self::CLE);

        return ($id ? AnneeScolaire::query()->find((int) $id) : null) ?? AnneeScolaire::enCours($idEcole);
    }

    public static function id(?int $idEcole = null): ?int
    {
        return self::annee($idEcole)?->id_anneeScolaire;
    }

    /** Vrai quand l'année affichée n'est pas celle en cours (pour le signaler dans la barre). */
    public static function autreQueEnCours(?int $idEcole = null): bool
    {
        $affichee = self::annee($idEcole);
        $idEcole ??= session('idEcole') ? (int) session('idEcole') : null;

        return $affichee && (int) $affichee->id_anneeScolaire !== (int) AnneeScolaire::enCours($idEcole)?->id_anneeScolaire;
    }

    public static function definir(?int $id): void
    {
        $id ? session([self::CLE => $id]) : session()->forget(self::CLE);
        // L'emploi du temps garde sa propre année : il reprend celle choisie ici.
        session()->forget('timetable_id_annee');
    }
}
