<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/**
 * Carrousel « Comment payer votre abonnement » : premier paiement = abonnement + adhésion, ensuite l'abonnement
 * seul ; numéros de dépôt affichés ; présent sur la page Abonnements et sur l'écran « Réabonnement requis ».
 */
class AbonnementEtapesPaiementTest extends IntegrationTestCase
{
    private int $ecole;

    protected function setUp(): void
    {
        parent::setUp();

        $ecole = DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->whereNotNull('idEcole')->value('idEcole');
        if (!$ecole || !DB::table('abonnement_offres')->where('actif', 1)->exists()) {
            $this->markTestSkipped('Il faut une école avec un Admin et au moins une formule active.');
        }
        $this->ecole = (int) $ecole;
    }

    private function abonnement(?string $fin): void
    {
        DB::table('abonnements')->where('ecole_id', $this->ecole)->delete();
        DB::table('abonnements')->insert(['ecole_id' => $this->ecole, 'offre_id' => DB::table('abonnement_offres')->where('actif', 1)->value('id'),
            'statut' => 'actif', 'debut_at' => now()->subYear(), 'fin_at' => $fin, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function page()
    {
        return $this->actingAs($this->compte('Admin', $this->ecole))->withSession(['idEcole' => $this->ecole])->get('/abonnements');
    }

    public function test_premier_paiement_abonnement_plus_adhesion(): void
    {
        $this->abonnement(now()->addMonth()->toDateTimeString());
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['adhesion_payee' => 0]);

        $this->page()->assertOk()
            ->assertSee('Comment payer votre abonnement', false)
            ->assertSee('Premier paiement : abonnement + adhésion', false)
            ->assertSee("Frais d'adhésion (une seule fois)", false)
            ->assertSee('Total à payer', false)
            ->assertSee('Orange Money · numéro', false)
            ->assertDontSee('Renouvellement : abonnement seul', false);
    }

    public function test_renouvellement_abonnement_seul(): void
    {
        $this->abonnement(now()->addMonth()->toDateTimeString());
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['adhesion_payee' => 1]);

        $this->page()->assertOk()
            ->assertSee('Renouvellement : abonnement seul', false)
            ->assertDontSee("Frais d'adhésion (une seule fois)", false);
    }

    public function test_ecran_reabonnement_requis_garde_les_etapes(): void
    {
        $this->abonnement(now()->subDays(3)->toDateTimeString());

        $reponse = $this->page()->assertOk()->assertSee('Comment payer votre abonnement', false);
        // Un Admin sans droit de configuration voit l'écran minimal ; sinon la page complète, qui a aussi le carrousel.
        if (str_contains($reponse->getContent(), 'Réabonnement requis')) {
            $reponse->assertDontSee('reabonnementCarousel', false);
        }
    }

    public function test_lien_abonnements_dans_le_menu_sans_permission_cochee(): void
    {
        // Abonnement en cours, loin du terme : le lien doit quand même être là (payer d'avance).
        $this->abonnement(now()->addMonths(6)->toDateTimeString());
        $admin = $this->compte('Admin', $this->ecole);
        DB::table('user_permission')->where('user_id', $admin->idUtilisateur)
            ->whereIn('permission_id', DB::table('permissions')->where('name', 'like', 'abonnements%')->pluck('id'))->delete();

        $this->actingAs($admin->fresh())->withSession(['idEcole' => $this->ecole])->get('/dashboard')
            ->assertOk()
            ->assertSee('href="'.route('abonnements.index').'"', false);
    }
}
