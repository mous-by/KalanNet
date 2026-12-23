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

        $ecole = Ecole::withoutGlobalScopes()->whereKey($idEcole)->first();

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
}
