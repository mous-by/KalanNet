<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/** Message de premier paiement : activé par le SupAdmin, montré aux écoles en essai seulement, arrêté seul à la fin du délai. */
class CampagnePaiementTest extends IntegrationTestCase
{
    public function test_activation_affichage_et_arret(): void
    {
        DB::table('campagne_paiement')->delete();
        DB::table('ecole')->where('idEcole', 1)->update(['adhesion_payee' => false]);
        $supadmin = $this->compte('SupAdmin');
        $reglage = ['niveau' => 'avertissement', 'cible' => 'adhesion', 'date_limite' => '2026-12-31', 'duree_jours' => 20];

        $this->actingAs($supadmin)->get('/dashboard')->assertOk()->assertSee('Message de paiement (abonnement');
        $this->post(route('configuration.campagne-paiement'), $reglage + ['actif' => 1])->assertSessionHas('success');
        $fin = DB::table('campagne_paiement')->value('fin_at');
        $this->assertSame(now()->addDays(20)->toDateString(), substr($fin, 0, 10));

        // Admin d'une école en essai : bandeau avec la date limite, les montants et « Payer maintenant ».
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);
        $this->get('/dashboard')->assertOk()->assertSee('Rappel important :', false)->assertSee('au plus tard le 31/12/2026', false)
            ->assertSee("frais d'adhésion")->assertSee('Payer maintenant');

        // L'école a payé : plus de message.
        DB::table('ecole')->where('idEcole', 1)->update(['adhesion_payee' => true]);
        $this->get('/dashboard')->assertDontSee('data-campagne-paiement', false);
        DB::table('ecole')->where('idEcole', 1)->update(['adhesion_payee' => false]);

        // Fin du délai : arrêt automatique.
        DB::table('campagne_paiement')->update(['fin_at' => now()->subDay()]);
        $this->get('/dashboard')->assertDontSee('data-campagne-paiement', false);

        // Relance en information, avec un message personnalisé et ses variables.
        $this->actingAs($supadmin)->post(route('configuration.campagne-paiement'), ['niveau' => 'information', 'message' => 'Total {total} avant le {date_limite}.', 'actif' => 1] + $reglage)->assertSessionHas('success');
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);
        $this->get('/dashboard')->assertSee('Information :', false)->assertSee('avant le 31/12/2026.', false)->assertDontSee('{total}', false);

        // Désactivation.
        $this->actingAs($supadmin)->post(route('configuration.campagne-paiement'), $reglage)->assertSessionHas('success');
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);
        $this->get('/dashboard')->assertDontSee('data-campagne-paiement', false);
    }
}
