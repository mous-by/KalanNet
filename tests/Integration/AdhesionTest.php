<?php

namespace Tests\Integration;

use App\Models\AbonnementOffre;
use App\Models\AbonnementPaiement;
use App\Models\Ecole;
use App\Services\Abonnements\AbonnementPaymentService;
use App\Support\Adhesion;
use Illuminate\Support\Facades\DB;

/** Fin de la période d'essai : le premier paiement comprend les frais d'adhésion, les renouvellements non. */
class AdhesionTest extends IntegrationTestCase
{
    public function test_essai_puis_premier_paiement_avec_adhesion(): void
    {
        $annuel = AbonnementOffre::where('actif', 1)->where('duree_jours', 365)->where('type_ecole_cible', 'prive')->first();
        if (!$annuel) {
            $this->markTestSkipped('Pas d\'offre annuelle pour le privé.');
        }
        DB::table('ecole')->where('idEcole', 1)->update(['statut' => 'prive', 'adhesion_payee' => false, 'id_revendeur' => null]);
        DB::table('frais_adhesion')->updateOrInsert(['statut' => 'prive'], ['montant' => 75000, 'updated_at' => now()]);
        DB::table('abonnement_paiements')->where('ecole_id', 1)->where('statut', 'en_attente')->delete();
        $ecole = fn () => Ecole::withoutGlobalScopes()->find(1);
        $abonnement = (float) $annuel->montant;
        $f = fn ($n) => number_format($n, 0, ',', ' ');

        // Message de fin d'essai : adhésion + abonnement annuel, total.
        $message = Adhesion::messageEssai($ecole(), 5, now()->addDays(5));
        $this->assertStringContainsString('période d\'essai', $message);
        $this->assertStringContainsString('frais d\'adhésion 75 000 F CFA', $message);
        $this->assertStringContainsString($f(75000 + $abonnement).' F CFA', $message);

        // Écran d'abonnement : montant de chaque formule avec l'adhésion.
        $service = app(AbonnementPaymentService::class);
        $this->assertSame(75000 + $abonnement, $service->montantAPayer(1, $annuel));
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);
        $this->get('/abonnements')->assertOk()->assertSee('Premier paiement après votre période d', false)->assertSee('(dont adhésion 75 000)', false);

        // Premier paiement : adhésion comprise ; validé, l'école sort de l'essai.
        $paiement = $service->initiateManual(1, $annuel, ['mode_paiement' => 'Orange Money', 'preuve_url' => 'x.jpg']);
        $this->assertSame(75000 + $abonnement, (float) $paiement->montant);
        $this->assertSame(75000.0, (float) $paiement->frais_adhesion);
        $service->approveManualPayment($paiement, $this->compte('SupAdmin')->idUtilisateur);
        $this->assertTrue((bool) $ecole()->adhesion_payee);

        // Renouvellement : l'abonnement seul, message habituel.
        $this->assertSame($abonnement, $service->montantAPayer(1, $annuel));
        $this->assertFalse(Adhesion::due($ecole()));
        $this->get('/abonnements')->assertOk()->assertDontSee('Premier paiement après votre période d', false);
    }
}
