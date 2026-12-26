<?php

namespace App\Support;

use App\Models\AbonnementOffre;
use App\Models\Ecole;
use App\Services\Abonnements\AbonnementPaymentService;

/**
 * Frais d'adhésion : une école en essai (adhésion pas encore payée) les règle avec son premier abonnement. Le message de
 * fin d'essai et les montants à payer en tiennent compte ; les renouvellements suivants ne comptent que l'abonnement.
 */
class Adhesion
{
    /** L'école doit-elle encore ses frais d'adhésion (période d'essai) ? */
    public static function due(?Ecole $ecole): bool
    {
        return $ecole !== null && SchemaExiste::colonne('ecole', 'adhesion_payee') && !$ecole->adhesion_payee;
    }

    /** Nombre de tranches au plus, accordées au cas par cas par le SupAdmin. */
    public const TRANCHES_MAX = 3;

    /** Frais d'adhésion à payer cette fois-ci : la totalité, ou la prochaine tranche si un accord existe ; 0 si déjà payés. */
    public static function montant(?Ecole $ecole): float
    {
        if (!self::due($ecole)) {
            return 0.0;
        }
        $tranche = self::tranche($ecole);

        return $tranche ? $tranche['montant'] : (float) TarifsBienvenue::pour($ecole)['adhesion'];
    }

    /**
     * Accord de paiement en tranches de l'école (frais d'adhésion seulement), s'il y en a un et qu'il reste à payer.
     *
     * @return array{numero: int, sur: int, montant: float, reste: float, total: float}|null
     */
    public static function tranche(?Ecole $ecole): ?array
    {
        if (!self::due($ecole) || !SchemaExiste::colonne('ecole', 'adhesion_tranches')) {
            return null;
        }
        $sur = (int) $ecole->adhesion_tranches;
        $total = (float) $ecole->adhesion_total;
        $payees = (int) $ecole->adhesion_tranches_payees;
        if ($sur < 2 || $sur > self::TRANCHES_MAX || $total <= 0 || $payees >= $sur) {
            return null;
        }
        $numero = $payees + 1;

        return [
            'numero' => $numero,
            'sur' => $sur,
            'montant' => self::montantTranche($total, $sur, $numero),
            'reste' => $total - self::dejaPaye($total, $sur, $payees),
            'total' => $total,
        ];
    }

    /** Parts égales arrondies au franc ; la dernière tranche reprend le reste de la division. */
    public static function montantTranche(float $total, int $sur, int $numero): float
    {
        $part = floor($total / $sur);

        return $numero < $sur ? $part : $total - $part * ($sur - 1);
    }

    public static function dejaPaye(float $total, int $sur, int $payees): float
    {
        $somme = 0.0;
        for ($i = 1; $i <= min($payees, $sur); $i++) {
            $somme += self::montantTranche($total, $sur, $i);
        }

        return $somme;
    }

    /** Libellé court des frais d'adhésion à payer : « (une seule fois) » ou « (tranche 1 sur 3) ». */
    public static function precision(?Ecole $ecole): string
    {
        $tranche = self::tranche($ecole);

        return $tranche ? '(tranche '.$tranche['numero'].' sur '.$tranche['sur'].')' : '(une seule fois)';
    }

    /**
     * Ce que l'école paiera à la fin de l'essai : adhésion + abonnement annuel de son type d'école (prix du revendeur
     * s'il y en a un).
     *
     * @return array{adhesion: float, abonnement: float, total: float, offre: ?string}
     */
    public static function premierPaiement(Ecole $ecole): array
    {
        $statut = TarifsBienvenue::statut($ecole);
        $offre = AbonnementOffre::where('actif', 1)->where('duree_jours', 365)->where('type_ecole_cible', $statut)->orderBy('id')->first();
        $abonnement = $offre
            ? app(AbonnementPaymentService::class)->resolveMontant((int) $ecole->idEcole, $offre)
            : (float) TarifsBienvenue::pour($ecole)['annuel'];
        $adhesion = self::montant($ecole);

        return ['adhesion' => $adhesion, 'abonnement' => $abonnement, 'total' => $adhesion + $abonnement, 'offre' => $offre?->nom ?? 'Abonnement annuel'];
    }

    /** Message de fin d'essai : date, jours restants et montant détaillé à payer. */
    public static function messageEssai(Ecole $ecole, int $joursRestants, ?\DateTimeInterface $fin): string
    {
        $p = self::premierPaiement($ecole);
        $montant = fn ($n) => number_format($n, 0, ',', ' ').' F CFA';
        $debut = $joursRestants < 0
            ? 'Votre période d\'essai de KalanNet est terminée.'
            : 'Votre période d\'essai de KalanNet se termine'.($fin ? ' le '.$fin->format('d/m/Y') : '').' ('.$joursRestants.' jour(s) restant(s)).';

        return $debut.' Pour continuer : frais d\'adhésion '.$montant($p['adhesion']).' '.self::precision($ecole).' + '
            .mb_strtolower($p['offre']).' '.$montant($p['abonnement']).' = '.$montant($p['total']).'.';
    }
}
