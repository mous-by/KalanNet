<?php

namespace App\Support\Modulaire;

use App\Models\Ecole;
use App\Models\User;
use App\Support\SchemaExiste;

/** Qui voit la formation modulaire : une école que le SupAdmin a ouverte au modulaire, puis le rôle de l'utilisateur. */
class Acces
{
    public static function ecoleCourante(?User $user = null): ?Ecole
    {
        $user ??= auth()->user();
        $idEcole = session('idEcole') ?: $user?->idEcole;
        if (!$idEcole || !SchemaExiste::colonne('ecole', 'formation_modulaire')) {
            return null;
        }

        // Une seule lecture par requête (menu latéral, menu de configuration, contrôleur).
        $cle = 'modulaire_ecole_'.$idEcole;
        $ecole = request()->attributes->get($cle);
        if ($ecole === null) {
            $ecole = Ecole::withoutGlobalScopes()->whereKey($idEcole)->first() ?: false;
            request()->attributes->set($cle, $ecole);
        }

        return $ecole && $ecole->formation_modulaire ? $ecole : null;
    }

    public static function peutVoir(?User $user = null): bool
    {
        $user ??= auth()->user();

        return $user && self::ecoleCourante($user)
            && (in_array($user->droit, ['SupAdmin', 'Admin'], true)
                || $user->userHasAnyPermission(['modulaire_apercu', 'modulaire_parametrage']));
    }

    public static function peutParametrer(?User $user = null): bool
    {
        $user ??= auth()->user();

        return $user && self::ecoleCourante($user)
            && (in_array($user->droit, ['SupAdmin', 'Admin'], true) || $user->userHasPermission('modulaire_parametrage'));
    }

    /** Notes : voir les résultats (aperçu, saisie ou arrêt). */
    public static function peutVoirNotes(?User $user = null): bool
    {
        return self::a($user, ['modulaire_apercu', 'modulaire_notes_saisie', 'modulaire_notes_arreter', 'modulaire_notes_modifier_arretees']);
    }

    public static function peutSaisirNotes(?User $user = null): bool
    {
        return self::a($user, ['modulaire_notes_saisie']);
    }

    public static function peutArreter(?User $user = null): bool
    {
        return self::a($user, ['modulaire_notes_arreter']);
    }

    public static function peutModifierArretees(?User $user = null): bool
    {
        return self::a($user, ['modulaire_notes_modifier_arretees']);
    }

    public static function peutGererFrais(?User $user = null): bool
    {
        return self::a($user, ['modulaire_frais_correction']);
    }

    private static function a(?User $user, array $permissions): bool
    {
        $user ??= auth()->user();

        return $user && self::ecoleCourante($user)
            && (in_array($user->droit, ['SupAdmin', 'Admin'], true) || $user->userHasAnyPermission($permissions));
    }
}
