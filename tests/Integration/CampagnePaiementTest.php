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
        $reglage = ['niveau' => 'avertissement', 'cible' => 'adhesion', 'date_limite' => '2026-12-31', 'duree_jours' => 20, 'apparitions' => 2, 'periode' => 'jour'];

        $this->actingAs($supadmin)->get('/dashboard')->assertOk()->assertSee('Message de paiement (abonnement');
        $this->post(route('configuration.campagne-paiement'), $reglage + ['actif' => 1])->assertSessionHas('success');
        $fin = DB::table('campagne_paiement')->value('fin_at');
        $this->assertSame(now()->addDays(20)->toDateString(), substr($fin, 0, 10));

        // Admin d'une école en essai : bandeau avec la date limite, les montants et « Payer maintenant ».
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);
        $this->get('/dashboard')->assertOk()->assertSee('Rappel important :', false)->assertSee('au plus tard le 31/12/2026', false)
            ->assertSee("frais d'adhésion")->assertSee('Payer maintenant');

        // L'école a payé : plus de message (même sans apparition déjà comptée).
        DB::table('campagne_paiement_vues')->delete();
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
        DB::table('campagne_paiement_vues')->delete();
        $this->actingAs($supadmin)->post(route('configuration.campagne-paiement'), $reglage)->assertSessionHas('success');
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);
        $this->get('/dashboard')->assertDontSee('data-campagne-paiement', false);
    }

    public function test_nombre_d_apparitions_reglable(): void
    {
        DB::table('campagne_paiement')->delete();
        DB::table('ecole')->where('idEcole', 1)->update(['adhesion_payee' => false]);
        $supadmin = $this->compte('SupAdmin');
        $admin = $this->adminComplet(1);
        $reglage = ['actif' => 1, 'niveau' => 'avertissement', 'cible' => 'adhesion', 'date_limite' => '2026-12-31', 'duree_jours' => 20, 'periode' => 'jour'];
        $visible = fn () => str_contains($this->actingAs($admin)->withSession(['idEcole' => 1])->get('/dashboard')->assertOk()->getContent(), 'data-campagne-paiement=');

        $this->travelTo('2026-12-07 08:00:00'); // lundi
        $this->actingAs($supadmin)->post(route('configuration.campagne-paiement'), $reglage + ['apparitions' => 0])->assertSessionHasErrors('apparitions');
        $this->post(route('configuration.campagne-paiement'), $reglage + ['apparitions' => 2])->assertSessionHasNoErrors();
        $this->get('/dashboard')->assertSee('campagne_apparitions', false);

        // Deux fois par jour, espacées de 3 h.
        $this->assertTrue($visible(), 'première apparition');
        $this->assertFalse($visible(), 'pas sur la page suivante');
        $this->travelTo('2026-12-07 11:30:00');
        $this->assertTrue($visible(), 'deuxième apparition');
        $this->travelTo('2026-12-07 16:00:00');
        $this->assertFalse($visible(), 'pas de troisième le même jour');

        // Passage à 3 par jour : pris en compte tout de suite, sans remettre le compte à zéro.
        $this->actingAs($supadmin)->post(route('configuration.campagne-paiement'), $reglage + ['apparitions' => 3]);
        $this->assertTrue($visible(), 'troisième apparition');
        $this->travelTo('2026-12-07 20:00:00');
        $this->assertFalse($visible());
        $this->travelTo('2026-12-08 08:00:00');
        $this->assertTrue($visible(), 'le lendemain, le compte repart');

        // Par semaine : 4 apparitions déjà comptées cette semaine ; la suivante revient le lundi.
        $this->actingAs($supadmin)->post(route('configuration.campagne-paiement'), ['periode' => 'semaine', 'apparitions' => 2] + $reglage);
        $this->travelTo('2026-12-10 08:00:00');
        $this->assertFalse($visible());
        $this->travelTo('2026-12-14 08:00:00');
        $this->assertTrue($visible());

        // En tout : 5 apparitions déjà vues, plus rien.
        $this->actingAs($supadmin)->post(route('configuration.campagne-paiement'), ['periode' => 'total', 'apparitions' => 5] + $reglage);
        $this->travelTo('2026-12-20 08:00:00');
        $this->assertFalse($visible());
    }
}
