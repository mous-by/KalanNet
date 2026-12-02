<?php

namespace App\Support;

use App\Models\Ecole;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Message de premier paiement : le SupAdmin l'active (information ou avertissement), avec une date limite de paiement
 * et une durée d'affichage ; il s'arrête seul à la fin de cette durée. Il ne s'affiche qu'aux Admin et Gestionnaires
 * des écoles qui n'ont pas encore payé leurs frais d'adhésion (premier paiement), et disparaît dès qu'elles ont payé.
 */
class CampagnePaiement
{
    public const NIVEAUX = ['information' => 'Information', 'avertissement' => 'Avertissement'];

    public const ROLES = ['Admin', 'Gestionnaire'];

    /** Variables utilisables dans un message personnalisé. */
    public const VARIABLES = ['{date_limite}', '{adhesion}', '{abonnement}', '{total}', '{ecole}'];

    public static function reglage(): object
    {
        $ligne = SchemaExiste::table('campagne_paiement') ? DB::table('campagne_paiement')->orderBy('id')->first() : null;

        return $ligne ?: (object) ['id' => null, 'actif' => false, 'niveau' => 'avertissement', 'date_limite' => null, 'duree_jours' => 30, 'active_at' => null, 'fin_at' => null, 'message' => null, 'active_par' => null];
    }

    /** Date limite proposée : le 31 décembre de l'année en cours. */
    public static function dateLimiteParDefaut(): string
    {
        return now()->endOfYear()->toDateString();
    }

    /** Activée et dans son délai d'affichage. */
    public static function enCours(?object $r = null): bool
    {
        $r ??= self::reglage();

        return (bool) $r->actif && $r->fin_at && now()->lte(Carbon::parse($r->fin_at));
    }

    /** Écoles concernées : adhésion pas encore payée. */
    public static function ecolesConcernees(): int
    {
        return SchemaExiste::colonne('ecole', 'adhesion_payee') ? (int) DB::table('ecole')->where('adhesion_payee', false)->count() : 0;
    }

    /** Message à montrer à cet utilisateur pour cette école, ou null. */
    public static function pour(?User $user, ?Ecole $ecole): ?array
    {
        $r = self::reglage();
        if (!$user || !in_array($user->droit, self::ROLES, true) || !self::enCours($r) || !Adhesion::due($ecole)) {
            return null;
        }
        $p = Adhesion::premierPaiement($ecole);
        $f = fn (float $n) => number_format($n, 0, ',', ' ').' F CFA';
        $date = $r->date_limite ? Carbon::parse($r->date_limite)->format('d/m/Y') : Carbon::parse(self::dateLimiteParDefaut())->format('d/m/Y');
        $valeurs = ['{date_limite}' => $date, '{adhesion}' => $f($p['adhesion']), '{abonnement}' => $f($p['abonnement']), '{total}' => $f($p['total']), '{ecole}' => (string) $ecole->nomEcole];
        $texte = trim((string) $r->message) !== ''
            ? strtr((string) $r->message, $valeurs)
            : "Le premier paiement de KalanNet est à régler au plus tard le {$date} : frais d'adhésion {$valeurs['{adhesion}']} (une seule fois) + "
                .mb_strtolower($p['offre'])." {$valeurs['{abonnement}']} = {$valeurs['{total}']}.";

        return ['niveau' => $r->niveau === 'information' ? 'information' : 'avertissement', 'texte' => $texte, 'cle' => md5($r->active_at.'|'.$texte)];
    }
}
