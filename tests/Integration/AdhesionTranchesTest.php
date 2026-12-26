<?php

namespace Tests\Integration;

use App\Models\AbonnementOffre;
use App\Models\Ecole;
use App\Services\Abonnements\AbonnementPaymentService;
use App\Support\Adhesion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/** Frais d'adhésion en tranches : accordés par le SupAdmin seul, une tranche par paiement (avec un abonnement ou seule). */
class AdhesionTranchesTest extends IntegrationTestCase
{
    private const ECOLE = 44;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
        if (!Ecole::withoutGlobalScopes()->find(self::ECOLE) || !\App\Support\SchemaExiste::colonne('ecole', 'adhesion_tranches')) {
            $this->markTestSkipped('École de test absente.');
        }
        DB::table('ecole')->where('idEcole', self::ECOLE)->update([
            'statut' => 'prive', 'adhesion_payee' => false, 'id_revendeur' => null,
            'adhesion_tranches' => null, 'adhesion_total' => null, 'adhesion_tranches_payees' => 0,
        ]);
        DB::table('frais_adhesion')->updateOrInsert(['statut' => 'prive'], ['montant' => 75000, 'updated_at' => now()]);
        DB::table('abonnement_paiements')->where('ecole_id', self::ECOLE)->where('statut', 'en_attente')->delete();
    }

    private function ecole(): Ecole
    {
        return Ecole::withoutGlobalScopes()->find(self::ECOLE);
    }

    private function accorder(int $tranches): void
    {
        $this->actingAs($this->compte('SupAdmin'));
        $method = new \ReflectionMethod(\App\Http\Controllers\ConfigurationController::class, 'appliquerTranchesAdhesion');
        $method->invoke(app(\App\Http\Controllers\ConfigurationController::class), $this->ecole(), $tranches);
    }

    public function test_trois_tranches_avec_abonnement_puis_seule_jusqu_au_solde(): void
    {
        $mensuel = AbonnementOffre::where('actif', 1)->where('duree_jours', 30)->where('type_ecole_cible', 'prive')->first();
        if (!$mensuel) {
            $this->markTestSkipped('Pas d\'offre mensuelle pour le privé.');
        }
        $service = app(AbonnementPaymentService::class);
        $sup = $this->compte('SupAdmin')->idUtilisateur;
        $prix = $service->resolveMontant(self::ECOLE, $mensuel);

        // Sans accord : l'adhésion entière, comme avant.
        $this->assertSame(75000.0, Adhesion::montant($this->ecole()));
        $this->assertNull(Adhesion::tranche($this->ecole()));

        $this->accorder(3);
        $this->assertSame(75000.0, (float) $this->ecole()->adhesion_total);
        // Le tarif change ensuite : l'accord garde le montant figé.
        DB::table('frais_adhesion')->where('statut', 'prive')->update(['montant' => 90000]);
        $this->assertSame(['numero' => 1, 'sur' => 3, 'montant' => 25000.0, 'reste' => 75000.0, 'total' => 75000.0], Adhesion::tranche($this->ecole()));
        $this->assertStringContainsString('(tranche 1 sur 3)', Adhesion::messageEssai($this->ecole(), 5, now()->addDays(5)));

        // Tranche 1 avec le premier abonnement.
        $p1 = $service->initiateManual(self::ECOLE, $mensuel, ['mode_paiement' => 'Orange Money', 'preuve_url' => 'x.jpg']);
        $this->assertSame($prix + 25000, (float) $p1->montant);
        $this->assertSame('1/3', $p1->adhesion_tranche);
        $service->approveManualPayment($p1, $sup);
        $this->assertSame(1, (int) $this->ecole()->adhesion_tranches_payees);
        $this->assertFalse((bool) $this->ecole()->adhesion_payee);

        // Un paiement rejeté ne compte pas.
        $rejete = $service->initiateTrancheAdhesion(self::ECOLE, ['mode_paiement' => 'Orange Money', 'preuve_url' => 'x.jpg']);
        $service->rejectManualPayment($rejete, $sup, 'Preuve illisible');
        $this->assertSame(1, (int) $this->ecole()->adhesion_tranches_payees);

        // Tranche 2 payée seule : aucun abonnement créé ni prolongé.
        $abonnements = DB::table('abonnements')->where('ecole_id', self::ECOLE)->count();
        $p2 = $service->initiateTrancheAdhesion(self::ECOLE, ['mode_paiement' => 'Orange Money', 'preuve_url' => 'x.jpg']);
        $this->assertNull($p2->offre_id);
        $this->assertSame(25000.0, (float) $p2->montant);
        $this->assertSame('Frais d’adhésion, tranche 2 sur 3', $p2->libelle_formule);
        $service->approveManualPayment($p2, $sup);
        $this->assertSame($abonnements, DB::table('abonnements')->where('ecole_id', self::ECOLE)->count());
        $this->assertSame(2, (int) $this->ecole()->adhesion_tranches_payees);
        // Reçu PDF et e-mail d'une tranche seule : pas de formule ni de période d'abonnement.
        $recus = app(\App\Services\Abonnements\RecuAbonnement::class);
        $this->assertStringStartsWith('%PDF', $recus->pdf($p2->fresh())->output());
        $mail = (new \App\Mail\RecuAbonnementMail($p2->fresh()))->render();
        $this->assertStringContainsString('tranche 2 sur 3', $mail);
        $this->assertStringNotContainsString('Échéance', $mail);

        // Tranche 3 : l'adhésion est soldée ; ensuite l'abonnement seul.
        $p3 = $service->initiateManual(self::ECOLE, $mensuel, ['mode_paiement' => 'Orange Money', 'preuve_url' => 'x.jpg']);
        $this->assertSame($prix + 25000, (float) $p3->montant);
        $service->approveManualPayment($p3, $sup);
        $this->assertTrue((bool) $this->ecole()->adhesion_payee);
        $this->assertSame($prix, $service->montantAPayer(self::ECOLE, $mensuel));
        $this->expectException(\RuntimeException::class);
        $service->initiateTrancheAdhesion(self::ECOLE, ['mode_paiement' => 'Orange Money', 'preuve_url' => 'x.jpg']);
    }

    public function test_derniere_tranche_reprend_le_reste_et_ecrans(): void
    {
        DB::table('frais_adhesion')->where('statut', 'prive')->update(['montant' => 10000]);
        $this->accorder(3);
        $this->assertSame([3333.0, 3333.0, 3334.0], [Adhesion::montantTranche(10000, 3, 1), Adhesion::montantTranche(10000, 3, 2), Adhesion::montantTranche(10000, 3, 3)]);

        // L'école sous accord voit sa tranche et peut la payer seule.
        $admin = $this->adminComplet(self::ECOLE);
        $this->actingAs($admin)->withSession(['idEcole' => self::ECOLE]);
        $this->withoutMiddleware([\App\Http\Middleware\EnsureActiveSubscription::class]);
        $this->get('/abonnements')->assertOk()->assertSee('tranche 1 sur 3', false)->assertSee('Tranche d’adhésion seule', false);

        // Une école sans accord n'en voit rien.
        DB::table('ecole')->where('idEcole', self::ECOLE)->update(['adhesion_tranches' => null, 'adhesion_total' => null]);
        $this->get('/abonnements')->assertOk()->assertDontSee('tranche', false)->assertDontSee('Tranche d’adhésion seule', false);
        $this->post('/abonnements/paiements/manual-submit', ['offre_id' => 'adhesion', 'mode_paiement' => 'x'])->assertSessionHasErrors();
    }

    public function test_seul_le_superadmin_accorde_et_accord_verrouille_apres_une_tranche(): void
    {
        $admin = $this->adminComplet(self::ECOLE);
        $this->actingAs($admin)->withSession(['idEcole' => self::ECOLE]);
        $this->put('/configuration/ecoles/'.self::ECOLE, ['adhesion_tranches' => 3])->assertForbidden();
        $this->assertNull($this->ecole()->adhesion_tranches);

        $this->accorder(2);
        $this->actingAs($this->compte('SupAdmin'))->get('/configuration/ecoles?q='.urlencode($this->ecole()->nomEcole))
            ->assertOk()->assertSee('Frais d\'adhésion en tranches', false)->assertSee('2 tranches', false);
        DB::table('ecole')->where('idEcole', self::ECOLE)->update(['adhesion_tranches_payees' => 1]);
        $this->actingAs($this->compte('SupAdmin'));
        $method = new \ReflectionMethod(\App\Http\Controllers\ConfigurationController::class, 'tranchesAdhesionDemandees');
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $method->invoke(app(\App\Http\Controllers\ConfigurationController::class), \Illuminate\Http\Request::create('/', 'PUT', ['adhesion_tranches' => 3]), $this->ecole());
    }
}
