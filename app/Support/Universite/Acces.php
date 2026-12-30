<?php

namespace App\Support\Universite;

use App\Models\Ecole;
use App\Models\User;
use App\Support\SchemaExiste;

/** Qui voit l'enseignement supérieur : une école que le SupAdmin y a ouverte, puis le rôle de l'utilisateur. */
class Acces
{
    public static function ecoleCourante(?User $user = null): ?Ecole
    {
        $user ??= auth()->user();
        $idEcole = session('idEcole') ?: $user?->idEcole;
        if (!$idEcole || !SchemaExiste::colonne('ecole', 'enseignement_superieur')) {
            return null;
        }

        // Une seule lecture par requête (menus, contrôleur).
        $cle = 'universite_ecole_'.$idEcole;
        $ecole = request()->attributes->get($cle);
        if ($ecole === null) {
            $ecole = Ecole::withoutGlobalScopes()->whereKey($idEcole)->first() ?: false;
            request()->attributes->set($cle, $ecole);
        }

        return $ecole && $ecole->enseignement_superieur ? $ecole : null;
    }

    public static function peutVoir(?User $user = null): bool
    {
        $user ??= auth()->user();

        return $user && self::ecoleCourante($user)
            && (in_array($user->droit, ['SupAdmin', 'Admin'], true)
                || $user->userHasAnyPermission(['universite_apercu', 'universite_parametrage']));
    }

    /** Notes et résultats : les voir (saisie ou consultation). */
    public static function peutVoirNotes(?User $user = null): bool
    {
        return self::a($user, ['universite_notes_saisie', 'universite_resultats']);
    }

    public static function peutDeliberer(?User $user = null): bool
    {
        return self::a($user, ['universite_deliberation']);
    }

    public static function peutSaisirSeances(?User $user = null): bool
    {
        return self::a($user, ['universite_seances_saisie', 'universite_seances_validation']);
    }

    public static function peutValiderSeances(?User $user = null): bool
    {
        return self::a($user, ['universite_seances_validation']);
    }

    public static function peutSaisirNotes(?User $user = null): bool
    {
        return self::a($user, ['universite_notes_saisie']);
    }

    private static function a(?User $user, array $permissions): bool
    {
        $user ??= auth()->user();

        return $user && self::ecoleCourante($user)
            && (in_array($user->droit, ['SupAdmin', 'Admin'], true) || $user->userHasAnyPermission($permissions));
    }

    public static function peutParametrer(?User $user = null): bool
    {
        $user ??= auth()->user();

        return $user && self::ecoleCourante($user)
            && (in_array($user->droit, ['SupAdmin', 'Admin'], true) || $user->userHasPermission('universite_parametrage'));
    }
}
