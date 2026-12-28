<?php

namespace Tests\Integration;

use App\Models\AbonnementOffre;
use App\Models\AbonnementPaiement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/** Validation des paiements des écoles d'un revendeur : SupAdmin seul, sauf autorisation qu'il accorde au revendeur. */
class RevendeurValidationTest extends IntegrationTestCase
{
    private User $revendeur;

    private AbonnementPaiement $paiement;

    private int $ecole;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
        $compte = User::where('droit', 'revendeur')->whereNotNull('id_revendeur')
            ->whereIn('id_revendeur', DB::table('ecole')->whereNotNull('id_revendeur')->pluck('id_revendeur'))->first();
        $offre = AbonnementOffre::where('actif', 1)->where('duree_jours', '>', 0)->first();
        if (!$compte || !$offre || !\App\Support\SchemaExiste::colonne('revendeurs', 'peut_valider_paiements')) {
            $this->markTestSkipped('Aucun revendeur avec une école en local.');
        }
        $this->revendeur = $compte;
        DB::table('revendeurs')->where('id', $compte->id_revendeur)->update([
            'actif' => 1, 'peut_valider_paiements' => 0, 'commission_pourcent' => 20,
            'numero_orange_wave' => '70112233', 'numero_mobicash' => '60112233',
        ]);
        $ecole = (int) DB::table('ecole')->where('id_revendeur', $compte->id_revendeur)->value('idEcole');
        DB::table('abonnement_paiements')->where('ecole_id', $ecole)->where('statut', 'en_attente')->delete();
        $this->paiement = AbonnementPaiement::create([
            'ecole_id' => $ecole, 'offre_id' => $offre->id, 'fournisseur' => 'orange_money', 'mode_paiement' => 'MANUEL',
            'reference' => 'TEST-RV-'.uniqid(), 'preuve_url' => '/x.jpg', 'montant' => $offre->montant, 'devise' => 'XOF', 'statut' => 'en_attente',
            'encaisse_revendeur' => true,
        ]);
        $this->ecole = $ecole;
    }

    public function test_sans_autorisation_le_revendeur_ne_valide_ni_ne_rejette(): void
    {
        $this->actingAs($this->revendeur);
        $this->post(route('abonnements.paiements.approve', $this->paiement))->assertForbidden();
        $this->post(route('abonnements.paiements.reject', $this->paiement))->assertForbidden();
        $this->assertSame('en_attente', $this->paiement->fresh()->statut);

        // Son tableau de bord montre les demandes, sans boutons de validation.
        $this->get('/revendeur')->assertOk()->assertSee('la validation est faite par KalanNet', false)
            ->assertDontSee(route('abonnements.paiements.approve', $this->paiement), false);

        // Application mobile : pas de liste à valider, refus côté serveur.
        $jeton = $this->revendeur->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($jeton)->postJson('/api/v1/abonnements/paiements/'.$this->paiement->id.'/approuver')->assertForbidden();
    }

    public function test_avec_autorisation_du_superadmin_le_revendeur_valide(): void
    {
        DB::table('revendeurs')->where('id', $this->revendeur->id_revendeur)->update(['peut_valider_paiements' => 1]);
        $this->actingAs($this->revendeur);
        $this->get('/revendeur')->assertOk()->assertSee(route('abonnements.paiements.approve', $this->paiement), false);
        $this->post(route('abonnements.paiements.approve', $this->paiement))->assertRedirect();
        $this->assertSame('paye', $this->paiement->fresh()->statut);
    }

    public function test_le_superadmin_valide_toujours_et_seul_il_accorde_l_autorisation(): void
    {
        $this->actingAs($this->compte('SupAdmin'));
        $this->post(route('abonnements.paiements.approve', $this->paiement))->assertRedirect();
        $this->assertSame('paye', $this->paiement->fresh()->statut);

        // Le revendeur ne peut pas modifier sa propre fiche pour s'autoriser.
        $this->actingAs($this->revendeur);
        $this->put(route('configuration.revendeurs.update', $this->revendeur->id_revendeur), ['peut_valider_paiements' => 1])->assertForbidden();
        $this->assertFalse((bool) DB::table('revendeurs')->where('id', $this->revendeur->id_revendeur)->value('peut_valider_paiements'));
    }

    public function test_sans_autorisation_les_ecoles_voient_les_numeros_de_la_plateforme_et_le_revendeur_touche_sa_commission(): void
    {
        $service = app(\App\Services\Abonnements\AbonnementPaymentService::class);
        $ecole = \App\Models\Ecole::withoutGlobalScopes()->find($this->ecole);
        $valeurs = array_column($service->canauxDepot($ecole), 'valeur');
        $this->assertNotContains('70112233', $valeurs);
        $this->assertNotContains('60112233', $valeurs);

        // Demande envoyée par l'école : payée à la plateforme.
        DB::table('abonnement_paiements')->where('ecole_id', $this->ecole)->where('statut', 'en_attente')->delete();
        $offre = AbonnementOffre::find($this->paiement->offre_id);
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['adhesion_payee' => false, 'adhesion_tranches' => null]);
        $demande = $service->initiateManual($this->ecole, $offre, ['mode_paiement' => 'Orange Money', 'preuve_url' => 'x.jpg']);
        $this->assertFalse($demande->encaisse_revendeur);

        // Le revendeur, même autorisé ensuite, ne valide pas un paiement reçu par la plateforme.
        DB::table('revendeurs')->where('id', $this->revendeur->id_revendeur)->update(['peut_valider_paiements' => 1]);
        $this->actingAs($this->revendeur)->post(route('abonnements.paiements.approve', $demande))->assertForbidden();

        // Le SupAdmin valide : commission de 20 % sur le total (frais d'adhésion compris), rien à reverser par le revendeur.
        $this->actingAs($this->compte('SupAdmin'))->post(route('abonnements.paiements.approve', $demande))->assertRedirect();
        $demande->refresh();
        $this->assertGreaterThan(0, (float) $demande->frais_adhesion);
        $this->assertSame(round((float) $demande->montant * 0.2), (float) $demande->commission_revendeur);
        $this->assertSame('a_verser', $demande->commission_statut);
        $this->assertNull($demande->reverse_statut);

        $this->get(route('configuration.revendeurs'))->assertOk()->assertSee('Commissions à verser au revendeur (20 % de l’abonnement)', false);
        $this->patch(route('configuration.commissions.versee', $demande))->assertRedirect();
        $this->assertSame('versee', $demande->fresh()->commission_statut);

        // Le revendeur voit sa commission reçue.
        $this->actingAs($this->revendeur)->get('/revendeur')->assertOk()->assertSee('Mes commissions', false)->assertSee('Reçue le', false);
        $this->patch(route('configuration.commissions.versee', $demande))->assertForbidden();
    }

    public function test_avec_autorisation_ses_numeros_sont_affiches_et_il_reverse_la_part_de_la_plateforme(): void
    {
        DB::table('revendeurs')->where('id', $this->revendeur->id_revendeur)->update(['peut_valider_paiements' => 1]);
        $service = app(\App\Services\Abonnements\AbonnementPaymentService::class);
        $ecole = \App\Models\Ecole::withoutGlobalScopes()->find($this->ecole);
        $this->assertContains('70112233', array_column($service->canauxDepot($ecole), 'valeur'));

        $this->actingAs($this->revendeur)->post(route('abonnements.paiements.approve', $this->paiement))->assertRedirect();
        $this->assertSame('en_attente', $this->paiement->fresh()->reverse_statut);
        $this->assertNull($this->paiement->fresh()->commission_statut);
    }

    public function test_une_preuve_envoyee_previent_le_superadmin_et_le_revendeur_seulement_s_il_encaisse(): void
    {
        config(['services.push.actif' => false]);
        $service = app(\App\Services\Abonnements\AbonnementPaymentService::class);
        $offre = AbonnementOffre::find($this->paiement->offre_id);
        $alertes = fn (int $userId, int $paiementId) => \App\Models\AppNotification::where('user_id', $userId)
            ->where('data->event', 'SUBSCRIPTION_PAYMENT_SUBMITTED')->where('data->paiement_id', $paiementId)->count();
        $supAdmin = User::withoutGlobalScopes()->where('droit', 'SupAdmin')->where('statut', 1)->first();

        // Payé à la plateforme : le SupAdmin est prévenu, pas le revendeur.
        $this->paiement->delete();
        $demande = $service->initiateManual($this->ecole, $offre, ['mode_paiement' => 'Orange Money', 'preuve_url' => 'x.jpg']);
        $this->assertSame(1, $alertes($supAdmin->idUtilisateur, $demande->id));
        $this->assertSame(0, $alertes($this->revendeur->idUtilisateur, $demande->id));
        $this->assertSame('/abonnements', \App\Models\AppNotification::where('user_id', $supAdmin->idUtilisateur)->latest('id')->value('link'));

        // Payé sur les numéros du revendeur autorisé : il est prévenu aussi.
        $demande->delete();
        DB::table('revendeurs')->where('id', $this->revendeur->id_revendeur)->update(['peut_valider_paiements' => 1]);
        $demande = $service->initiateManual($this->ecole, $offre, ['mode_paiement' => 'Orange Money', 'preuve_url' => 'x.jpg']);
        $this->assertTrue((bool) $demande->encaisse_revendeur);
        $this->assertSame(1, $alertes($supAdmin->idUtilisateur, $demande->id));
        $this->assertSame(1, $alertes($this->revendeur->idUtilisateur, $demande->id));
    }

    public function test_une_preuve_envoyee_previent_aussi_par_e_mail(): void
    {
        config(['services.push.actif' => false]);
        \Illuminate\Support\Facades\Mail::fake();
        $supAdmin = User::withoutGlobalScopes()->where('droit', 'SupAdmin')->where('statut', 1)->first();
        DB::table('utilisateurs')->where('idUtilisateur', $supAdmin->idUtilisateur)->update(['email' => 'ztest.supadmin@example.com']);
        $offre = AbonnementOffre::find($this->paiement->offre_id);
        $this->paiement->delete();

        $demande = app(\App\Services\Abonnements\AbonnementPaymentService::class)
            ->initiateManual($this->ecole, $offre, ['mode_paiement' => 'Orange Money', 'preuve_url' => 'x.jpg']);
        \Illuminate\Support\Facades\Mail::assertNothingSent();      // pas pendant la requête : après la réponse
        $this->app->terminate();

        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\PaiementAValiderMail::class, fn ($m) => $m->hasTo('ztest.supadmin@example.com')
            && $m->reference === $demande->reference && str_ends_with($m->lien, '/abonnements'));
    }
}
