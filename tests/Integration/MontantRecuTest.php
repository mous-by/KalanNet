<?php

namespace Tests\Integration;

use App\Http\Middleware\Api\EnsureActiveSubscriptionApi;
use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\AbonnementOffre;
use App\Models\AbonnementPaiement;
use App\Models\Ecole;
use App\Services\Abonnements\AbonnementPaymentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Montant lu sur la photo du reçu, comparé à la somme due calculée par le serveur. */
class MontantRecuTest extends IntegrationTestCase
{
    private const ECOLE = 44;

    private AbonnementOffre $trimestriel;

    private string $mode;

    private array $fichiersAvant = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class, EnsureActiveSubscriptionApi::class]);
        if (!Ecole::withoutGlobalScopes()->find(self::ECOLE) || !\App\Support\SchemaExiste::colonne('abonnement_paiements', 'montant_lu')) {
            $this->markTestSkipped('École de test absente.');
        }
        $offre = AbonnementOffre::where('actif', 1)->where('duree_jours', 90)->where('type_ecole_cible', 'prive')->first();
        if (!$offre) {
            $this->markTestSkipped('Pas d\'offre trimestrielle pour le privé.');
        }
        $this->trimestriel = $offre;
        DB::table('ecole')->where('idEcole', self::ECOLE)->update([
            'statut' => 'prive', 'adhesion_payee' => true, 'id_revendeur' => null,
            'adhesion_tranches' => null, 'adhesion_total' => null, 'adhesion_tranches_payees' => 0,
        ]);
        DB::table('frais_adhesion')->updateOrInsert(['statut' => 'prive'], ['montant' => 75000, 'updated_at' => now()]);
        DB::table('abonnement_paiements')->where('ecole_id', self::ECOLE)->where('statut', 'en_attente')->delete();
        $modes = app(AbonnementPaymentService::class)->manualModesFor(Ecole::withoutGlobalScopes()->find(self::ECOLE));
        if ($modes === []) {
            $this->markTestSkipped('Aucun canal de dépôt actif.');
        }
        $this->mode = (string) array_key_first($modes);
        $this->fichiersAvant = glob(public_path('uploads/subscription_receipts/*')) ?: [];
        $this->actingAs($this->adminComplet(self::ECOLE))->withSession(['idEcole' => self::ECOLE]);
    }

    protected function tearDown(): void
    {
        // Photos enregistrées par les tests : retirées.
        foreach (array_diff(glob(public_path('uploads/subscription_receipts/*')) ?: [], $this->fichiersAvant) as $fichier) {
            @unlink($fichier);
        }
        parent::tearDown();
    }

    private function soumettre(array $champs)
    {
        return $this->post('/abonnements/paiements/manual-submit', $champs + [
            'offre_id' => $this->trimestriel->id,
            'mode_paiement' => $this->mode,
            'receipt' => UploadedFile::fake()->image('recu.jpg', 400, 600),
        ]);
    }

    private function demande(): ?AbonnementPaiement
    {
        return AbonnementPaiement::where('ecole_id', self::ECOLE)->where('statut', 'en_attente')->latest('id')->first();
    }

    private function nouveauxFichiers(): array
    {
        return array_values(array_diff(glob(public_path('uploads/subscription_receipts/*')) ?: [], $this->fichiersAvant));
    }

    public function test_montant_inferieur_refuse_sans_rien_enregistrer(): void
    {
        $du = (int) $this->trimestriel->montant;
        $this->soumettre(['montant_lu' => 5000])
            ->assertSessionHasErrors(['montant_lu' => 'Le reçu montre 5 000 FCFA, mais le montant à payer est de '.number_format($du, 0, ',', ' ').' FCFA (formule '.$this->trimestriel->nom.' '.number_format($du, 0, ',', ' ').'). Envoyez le complément ou choisissez la formule qui correspond à votre paiement.']);
        $this->assertNull($this->demande());
        $this->assertSame([], $this->nouveauxFichiers());
    }

    public function test_montant_egal_superieur_ou_non_lu_accepte(): void
    {
        $du = (float) $this->trimestriel->montant;

        $this->soumettre(['montant_lu' => $du])->assertSessionHasNoErrors();
        $this->assertSame('ok', $this->demande()->controleMontant()['etat']);
        DB::table('abonnement_paiements')->where('ecole_id', self::ECOLE)->where('statut', 'en_attente')->delete();

        $this->soumettre(['montant_lu' => $du + 5000])->assertSessionHasNoErrors();
        $this->assertSame($du + 5000, (float) $this->demande()->montant_lu);
        $this->assertSame('superieur', $this->demande()->controleMontant()['etat']);
        DB::table('abonnement_paiements')->where('ecole_id', self::ECOLE)->where('statut', 'en_attente')->delete();

        // Sans montant lu (ancienne application, photo illisible) : acceptée, « montant non lu ».
        $this->soumettre([])->assertSessionHasNoErrors();
        $this->assertNull($this->demande()->montant_lu);
        $this->assertSame('⚠ Montant non lu — vérifiez la photo', $this->demande()->controleMontant()['texte']);
    }

    public function test_lecture_contestee_acceptee_et_marquee(): void
    {
        $this->soumettre(['montant_lu' => 3000, 'montant_conteste' => 1])->assertSessionHasNoErrors();
        $demande = $this->demande();
        $this->assertTrue($demande->montant_conteste);
        $this->assertSame('⚠ Montant contesté par l’école (lu : 3 000 FCFA)', $demande->controleMontant()['texte']);
    }

    public function test_ecole_en_tranches_du_formule_plus_tranche_et_tranche_seule(): void
    {
        DB::table('ecole')->where('idEcole', self::ECOLE)->update([
            'adhesion_payee' => false, 'adhesion_tranches' => 3, 'adhesion_total' => 7500, 'adhesion_tranches_payees' => 1,
        ]);
        $service = app(AbonnementPaymentService::class);
        $prix = (float) $this->trimestriel->montant;

        $du = $service->montantDu(self::ECOLE, $this->trimestriel);
        $this->assertSame($prix + 2500, $du['total']);
        $this->assertSame(['numero' => 2, 'sur' => 3], $du['tranche']);
        $this->assertStringContainsString('tranche d’adhésion 2/3 : 2 500', $du['detail']);

        // Seul le prix de la formule envoyé : refus avec le détail.
        $this->soumettre(['montant_lu' => $prix])->assertSessionHasErrors('montant_lu');
        $this->assertStringContainsString('tranche d’adhésion 2/3', session('errors')->first('montant_lu'));
        $this->assertNull($this->demande());

        // Tranche payée seule : dû = la tranche en cours.
        $this->assertSame(2500.0, $service->montantDu(self::ECOLE, null, true)['total']);
        $this->soumettre(['offre_id' => 'adhesion', 'montant_lu' => 2000])->assertSessionHasErrors('montant_lu');
        $this->soumettre(['offre_id' => 'adhesion', 'montant_lu' => 2500])->assertSessionHasNoErrors();
        $this->assertSame('Frais d’adhésion, tranche 2/3', $this->demande()->detail_montant_du);
    }

    public function test_sans_adhesion_restante_du_formule_seule_et_prix_revendeur(): void
    {
        $service = app(AbonnementPaymentService::class);
        $this->assertSame((float) $this->trimestriel->montant, $service->montantDu(self::ECOLE, $this->trimestriel)['total']);

        $revendeur = DB::table('revendeurs')->value('id');
        if (!$revendeur) {
            $this->markTestSkipped('Aucun revendeur en local.');
        }
        DB::table('ecole')->where('idEcole', self::ECOLE)->update(['id_revendeur' => $revendeur]);
        DB::table('revendeur_offres')->where('id_revendeur', $revendeur)->where('id_offre', $this->trimestriel->id)->delete();
        DB::table('revendeur_offres')->insert(['id_revendeur' => $revendeur, 'id_offre' => $this->trimestriel->id, 'montant_revente' => 13500, 'actif' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(13500.0, $service->montantDu(self::ECOLE, $this->trimestriel)['total']);
        $this->assertNotNull($service->refusMontantInsuffisant($service->montantDu(self::ECOLE, $this->trimestriel), (float) $this->trimestriel->montant, false));
    }

    public function test_api_mobile_refus_422_avec_message(): void
    {
        $jeton = $this->adminComplet(self::ECOLE)->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $reponse = $this->withToken($jeton)->post('/api/v1/abonnements/manuel', [
            'offre_id' => $this->trimestriel->id, 'mode_paiement' => $this->mode, 'montant_lu' => 1000,
            'receipt' => UploadedFile::fake()->image('recu.jpg', 400, 600),
        ], ['Accept' => 'application/json']);
        $reponse->assertStatus(422)->assertJsonPath('montant_insuffisant', true);
        $this->assertStringStartsWith('Le reçu montre 1 000 FCFA', $reponse->json('message'));
        $this->assertSame([], $this->nouveauxFichiers());
    }
}
