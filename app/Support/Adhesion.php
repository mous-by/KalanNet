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

    /** Frais d'adhésion de l'école (selon son statut public / privé), 0 si déjà payés. */
    public static function montant(?Ecole $ecole): float
    {
        return self::due($ecole) ? (float) TarifsBienvenue::pour($ecole)['adhesion'] : 0.0;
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

        return $debut.' Pour continuer : frais d\'adhésion '.$montant($p['adhesion']).' (une seule fois) + '
            .mb_strtolower($p['offre']).' '.$montant($p['abonnement']).' = '.$montant($p['total']).'.';
    }
}
