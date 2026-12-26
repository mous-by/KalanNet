<?php

namespace App\Support;

use App\Models\Ecole;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Message de paiement : le SupAdmin l'active (information ou avertissement), avec une date limite de paiement et une
 * durée d'affichage ; il s'arrête seul à la fin de cette durée. Il s'affiche aux Admin et Gestionnaires de toutes les
 * écoles, ou seulement de celles qui n'ont pas payé leur adhésion (choix « cible »). Une école dont l'abonnement court
 * au-delà de la date limite (ou à vie) ne le voit pas. Le montant de chaque école : adhésion (si elle la doit) +
 * abonnement annuel.
 */
class CampagnePaiement
{
    public const NIVEAUX = ['information' => 'Information', 'avertissement' => 'Avertissement'];

    public const ROLES = ['Admin', 'Gestionnaire'];

    public const CIBLES = ['toutes' => 'Toutes les écoles', 'adhesion' => 'Écoles qui n’ont pas payé leur adhésion'];

    /** Période sur laquelle les apparitions sont comptées. */
    public const PERIODES = ['jour' => 'par jour', 'semaine' => 'par semaine', 'total' => 'en tout'];

    /** Heures minimum entre deux apparitions : sinon elles s'épuiseraient en deux clics. */
    private const ECART_HEURES = ['jour' => 3, 'semaine' => 24, 'total' => 24];

    public const APPARITIONS_PAR_DEFAUT = 2;

    /** Variables utilisables dans un message personnalisé. */
    public const VARIABLES = ['{date_limite}', '{adhesion}', '{abonnement}', '{total}', '{ecole}'];

    public static function reglage(): object
    {
        $ligne = SchemaExiste::table('campagne_paiement') ? DB::table('campagne_paiement')->orderBy('id')->first() : null;

        $ligne = $ligne ?: (object) ['id' => null, 'actif' => false, 'niveau' => 'avertissement', 'date_limite' => null, 'duree_jours' => 30, 'active_at' => null, 'fin_at' => null, 'message' => null, 'active_par' => null];
        $ligne->cible = isset(self::CIBLES[$ligne->cible ?? '']) ? $ligne->cible : 'toutes';

        $ligne->apparitions = max(1, (int) ($ligne->apparitions ?? self::APPARITIONS_PAR_DEFAUT));
        $ligne->periode = isset(self::PERIODES[$ligne->periode ?? '']) ? $ligne->periode : 'jour';

        return $ligne;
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

    /** Nombre d'écoles concernées par la cible (avant d'écarter celles dont l'abonnement court au-delà de la date limite). */
    public static function ecolesConcernees(?object $r = null): int
    {
        $r ??= self::reglage();
        $requete = DB::table('ecole');
        if ($r->cible === 'adhesion') {
            if (!SchemaExiste::colonne('ecole', 'adhesion_payee')) {
                return 0;
            }
            $requete->where('adhesion_payee', false);
        }

        return (int) $requete->count();
    }

    /**
     * L'école n'a rien à payer : licence à vie, ou abonnement PAYÉ qui court au-delà de la date limite. Une période
     * d'essai (jamais payée) ne dispense pas du message.
     */
    private static function dejaCouverte(Ecole $ecole, string $dateLimite): bool
    {
        $actifs = DB::table('abonnements')->where('ecole_id', $ecole->idEcole)->where('statut', 'actif');
        if ((clone $actifs)->whereNull('fin_at')->exists()) {
            return true;
        }
        $aPaye = SchemaExiste::table('abonnement_paiements') && DB::table('abonnement_paiements')->where('ecole_id', $ecole->idEcole)->where('statut', 'paye')->exists();

        return $aPaye && (clone $actifs)->where('fin_at', '>', Carbon::parse($dateLimite)->endOfDay())->exists();
    }

    /** Message d'exemple pour le SupAdmin : celui que verra une école concernée (la première trouvée). */
    public static function apercu(): ?string
    {
        $r = self::reglage();
        $ecole = Ecole::withoutGlobalScopes()->when($r->cible === 'adhesion', fn ($q) => $q->where('adhesion_payee', false))->orderBy('idEcole')->first();

        return $ecole ? self::texte($r, $ecole) : null;
    }

    /**
     * Message à afficher sur cette page, ou null si l'utilisateur l'a déjà vu le nombre de fois réglé. L'apparition est
     * comptée côté serveur : changer d'appareil ou de navigateur ne la fait pas revenir.
     */
    public static function apparition(?User $user, ?Ecole $ecole): ?array
    {
        $message = self::pour($user, $ecole);
        if (!$message || !SchemaExiste::table('campagne_paiement_vues')) {
            return $message;
        }
        $r = self::reglage();
        $vues = DB::table('campagne_paiement_vues')->where('id_utilisateur', $user->getKey())->where('id_ecole', $ecole->idEcole);
        $debut = match ($r->periode) {
            'jour' => now()->startOfDay(),
            'semaine' => now()->startOfWeek(),
            default => null,
        };
        $nombre = (clone $vues)->when($debut, fn ($q) => $q->where('vu_at', '>=', $debut))->count();
        $derniere = (clone $vues)->max('vu_at');
        if ($nombre >= $r->apparitions || ($derniere && Carbon::parse($derniere)->addHours(self::ECART_HEURES[$r->periode])->isFuture())) {
            return null;
        }
        DB::table('campagne_paiement_vues')->insert(['id_utilisateur' => $user->getKey(), 'id_ecole' => $ecole->idEcole, 'vu_at' => now()]);

        return $message;
    }

    /** Message à montrer à cet utilisateur pour cette école, ou null. */
    public static function pour(?User $user, ?Ecole $ecole): ?array
    {
        $r = self::reglage();
        if (!$user || !$ecole || !in_array($user->droit, self::ROLES, true) || !self::enCours($r)) {
            return null;
        }
        if (($r->cible === 'adhesion' && !Adhesion::due($ecole)) || self::dejaCouverte($ecole, (string) ($r->date_limite ?: self::dateLimiteParDefaut()))) {
            return null;
        }
        $texte = self::texte($r, $ecole);

        return ['niveau' => $r->niveau === 'information' ? 'information' : 'avertissement', 'texte' => $texte, 'cle' => md5($r->active_at.'|'.$texte)];
    }

    /** Texte du message pour une école : adhésion (si elle la doit) + abonnement, ou le message personnalisé. */
    private static function texte(object $r, Ecole $ecole): string
    {
        $p = Adhesion::premierPaiement($ecole);
        $f = fn (float $n) => number_format($n, 0, ',', ' ').' F CFA';
        $date = $r->date_limite ? Carbon::parse($r->date_limite)->format('d/m/Y') : Carbon::parse(self::dateLimiteParDefaut())->format('d/m/Y');
        $valeurs = ['{date_limite}' => $date, '{adhesion}' => $f($p['adhesion']), '{abonnement}' => $f($p['abonnement']), '{total}' => $f($p['total']), '{ecole}' => (string) $ecole->nomEcole];
        if (trim((string) $r->message) !== '') {
            return strtr((string) $r->message, $valeurs);
        }

        // Message par défaut : chaleureux, avec le détail du montant de l'école.
        return $p['adhesion'] > 0
            ? "🎉 Merci de faire grandir {$ecole->nomEcole} avec KalanNet ! Pour garder tous vos outils sans interruption, votre premier "
                ."paiement est attendu au plus tard le {$date} : frais d'adhésion {$valeurs['{adhesion}']} ".Adhesion::precision($ecole)." + "
                .mb_strtolower($p['offre'])." {$valeurs['{abonnement}']} = {$valeurs['{total}']}. Nous sommes fiers de vous accompagner !"
            : "🎉 Merci pour votre confiance ! Pour que {$ecole->nomEcole} continue de profiter de KalanNet sans interruption, "
                ."votre abonnement est à renouveler au plus tard le {$date} : ".mb_strtolower($p['offre'])." {$valeurs['{abonnement}']}. Belle année scolaire à toute votre équipe !";
    }
}
