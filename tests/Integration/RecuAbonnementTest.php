<?php

namespace Tests\Integration;

use App\Mail\RecuAbonnementMail;
use App\Models\AbonnementPaiement;
use App\Services\Abonnements\AbonnementPaymentService;
use App\Services\Abonnements\RecuAbonnement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Reçu de paiement d'abonnement : délivré dès la validation (notification + e-mail avec le PDF), consultable par
 * l'école, son revendeur et le SupAdmin, vérifiable publiquement par son QR code.
 */
class RecuAbonnementTest extends IntegrationTestCase
{
    private int $ecole;

    protected function setUp(): void
    {
        parent::setUp();

        $ecole = DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->whereNotNull('idEcole')->value('idEcole');
        if (!$ecole || !DB::table('abonnement_offres')->where('actif', 1)->where('duree_jours', '>', 0)->exists()) {
            $this->markTestSkipped('Il faut une école avec un Admin et une formule active à durée.');
        }
        $this->ecole = (int) $ecole;
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['id_revendeur' => null]);
        DB::table('abonnements')->where('ecole_id', $this->ecole)->delete();
        DB::table('abonnement_paiements')->where('ecole_id', $this->ecole)->delete();
        DB::table('abonnements')->insert(['ecole_id' => $this->ecole, 'offre_id' => DB::table('abonnement_offres')->where('actif', 1)->value('id'),
            'statut' => 'actif', 'debut_at' => now()->subYear(), 'fin_at' => now()->addDays(10), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Paiement manuel en attente : 25 000 dont 15 000 d'adhésion. */
    private function demande(): AbonnementPaiement
    {
        $offre = \App\Models\AbonnementOffre::where('actif', 1)->where('duree_jours', '>', 0)->orderByDesc('duree_jours')->first();
        $anchor = \App\Models\Abonnement::create(['ecole_id' => $this->ecole, 'offre_id' => $offre->id, 'statut' => 'en_attente']);

        return AbonnementPaiement::create([
            'abonnement_id' => $anchor->id, 'ecole_id' => $this->ecole, 'offre_id' => $offre->id, 'fournisseur' => 'Orange Money',
            'mode_paiement' => 'MANUEL', 'reference' => 'TEST-'.uniqid(), 'transaction_ref' => 'PP2612.1010.A1',
            'preuve_url' => 'uploads/preuve.png', 'montant' => 25000, 'frais_adhesion' => 15000, 'devise' => 'XOF', 'statut' => 'en_attente',
        ]);
    }

    private function admin()
    {
        return $this->compte('Admin', $this->ecole);
    }

    public function test_validation_envoie_le_recu_a_l_ecole(): void
    {
        Mail::fake();
        $paiement = $this->demande();
        $admin = $this->admin();
        DB::table('utilisateurs')->where('idUtilisateur', $admin->idUtilisateur)->update(['email' => 'admin.recu@example.com']);

        $this->actingAs($this->compte('SupAdmin'))->from('/abonnements')
            ->post(route('abonnements.paiements.approve', $paiement))
            ->assertSessionHas('success');
        app()->terminate();

        $paiement->refresh();
        $this->assertSame('paye', $paiement->statut);
        $numero = app(RecuAbonnement::class)->numero($paiement);
        $this->assertMatchesRegularExpression('/^AB-\d{4}-\d{5,}$/', $numero);

        $notification = DB::table('app_notifications')->where('user_id', $admin->idUtilisateur)
            ->where('title', 'Paiement validé : votre reçu est prêt')->latest('id')->first();
        $this->assertNotNull($notification, 'L’Admin de l’école est notifié tout de suite.');
        $this->assertStringContainsString($numero, $notification->message);
        $this->assertSame(route('abonnements.paiements.recu', $paiement, false), $notification->link);

        Mail::assertSent(RecuAbonnementMail::class, fn ($mail) => $mail->hasTo('admin.recu@example.com')
            && count($mail->attachments()) === 1);
    }

    public function test_le_pdf_contient_tout_ce_qu_il_faut_savoir(): void
    {
        $paiement = app(AbonnementPaymentService::class)->approveManualPayment($this->demande(), (int) $this->compte('SupAdmin')->idUtilisateur);
        $d = app(RecuAbonnement::class)->donnees($paiement);

        // Période : commence à la fin de l'abonnement en cours (dans 10 jours), aucun jour perdu.
        $this->assertSame(now()->addDays(10)->startOfDay()->format('Y-m-d'), $d['debut']->format('Y-m-d'));
        $this->assertSame(10000.0, $d['abonnementSeul']);

        $html = view('pdf.abonnements.recu', $d + ['qr' => 'data:image/png;base64,'])->render();
        foreach (['REÇU DE PAIEMENT', $d['numero'], '25 000 F CFA', '15 000 F CFA', '10 000 F CFA', 'Premier paiement',
            'Orange Money', 'PP2612.1010.A1', $d['fin']->format('d/m/Y'), 'Échéance', 'Payé — abonnement actif', 'KalanNet'] as $attendu) {
            $this->assertStringContainsString($attendu, $html);
        }

        $this->actingAs($this->admin())->withSession(['idEcole' => $this->ecole])
            ->get(route('abonnements.paiements.recu', $paiement))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_acces_au_recu(): void
    {
        $enAttente = $this->demande();
        $this->actingAs($this->admin())->withSession(['idEcole' => $this->ecole])
            ->get(route('abonnements.paiements.recu', $enAttente))->assertNotFound();

        $paiement = app(AbonnementPaymentService::class)->approveManualPayment($enAttente, (int) $this->compte('SupAdmin')->idUtilisateur);
        $this->actingAs($this->compte('SupAdmin'))->get(route('abonnements.paiements.recu', $paiement))->assertOk();

        // Admin d'une autre école : refusé.
        $autre = DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->whereNotNull('idEcole')
            ->where('idEcole', '!=', $this->ecole)->value('idEcole');
        if ($autre) {
            $this->actingAs($this->compte('Admin', (int) $autre))->withSession(['idEcole' => (int) $autre])
                ->get(route('abonnements.paiements.recu', $paiement))->assertForbidden();
        }
    }

    public function test_verification_publique(): void
    {
        $recus = app(RecuAbonnement::class);
        $paiement = app(AbonnementPaymentService::class)->approveManualPayment($this->demande(), (int) $this->compte('SupAdmin')->idUtilisateur);

        $this->get($recus->lienVerification($paiement))->assertOk()
            ->assertSee('Reçu authentique', false)->assertSee($recus->numero($paiement), false);

        // Clé fausse (reçu retouché) : non reconnu.
        $this->get(route('abonnements.recu.verifier', ['numero' => $recus->numero($paiement), 'cle' => str_repeat('0', 20)]))
            ->assertNotFound()->assertSee('Reçu non reconnu', false);
    }

    public function test_bouton_recu_dans_l_historique(): void
    {
        $paiement = app(AbonnementPaymentService::class)->approveManualPayment($this->demande(), (int) $this->compte('SupAdmin')->idUtilisateur);

        $this->actingAs($this->admin())->withSession(['idEcole' => $this->ecole])->get('/abonnements')->assertOk()
            ->assertSee(route('abonnements.paiements.recu', $paiement), false);
    }

    public function test_supadmin_renvoie_le_recu(): void
    {
        Mail::fake();
        $paiement = app(AbonnementPaymentService::class)->approveManualPayment($this->demande(), (int) $this->compte('SupAdmin')->idUtilisateur);
        $admin = $this->admin();
        DB::table('utilisateurs')->where('idUtilisateur', $admin->idUtilisateur)->update(['email' => 'admin.renvoi@example.com']);

        $this->actingAs($this->compte('SupAdmin'))->get('/abonnements')->assertOk()
            ->assertSee(route('abonnements.paiements.recu.renvoyer', $paiement), false);

        $this->actingAs($this->compte('SupAdmin'))->from('/abonnements')
            ->post(route('abonnements.paiements.recu.renvoyer', $paiement))
            ->assertRedirect('/abonnements')->assertSessionHas('success');
        app()->terminate();

        $this->assertTrue(DB::table('app_notifications')->where('user_id', $admin->idUtilisateur)
            ->where('title', 'Votre reçu de paiement (renvoyé par KalanNet)')->exists());
        Mail::assertSent(RecuAbonnementMail::class, fn ($mail) => $mail->hasTo('admin.renvoi@example.com'));

        // L'Admin de l'école ne peut pas déclencher un renvoi.
        $reponse = $this->actingAs($admin)->withSession(['idEcole' => $this->ecole])->post(route('abonnements.paiements.recu.renvoyer', $paiement));
        $this->assertContains($reponse->status(), [302, 403]);
        $reponse->assertSessionMissing('success');
    }

    public function test_admin_voit_ses_recus_dans_son_espace(): void
    {
        $paiement = app(AbonnementPaymentService::class)->approveManualPayment($this->demande(), (int) $this->compte('SupAdmin')->idUtilisateur);
        $this->demande(); // en attente : pas de reçu

        $this->actingAs($this->admin())->withSession(['idEcole' => $this->ecole])->get('/abonnements')->assertOk()
            ->assertSee('Mes reçus de paiement', false)
            ->assertSee(app(RecuAbonnement::class)->numero($paiement), false)
            ->assertSee(route('abonnements.paiements.recu', [$paiement, 'telecharger' => 1]), false);
    }
}
