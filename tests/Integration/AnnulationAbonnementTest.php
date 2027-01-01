<?php

namespace Tests\Integration;

use App\Models\Abonnement;
use Illuminate\Support\Facades\DB;

/** SupAdmin : annuler un abonnement (et ses paiements), puis le supprimer ; personne d'autre ne le peut. */
class AnnulationAbonnementTest extends IntegrationTestCase
{
    private int $ecole;

    private int $abonnement;

    private int $paiement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ecole = (int) DB::table('ecole')->whereExists(fn ($q) => $q->selectRaw('1')->from('utilisateurs')
            ->whereColumn('utilisateurs.idEcole', 'ecole.idEcole')->where('droit', 'Admin')->where('statut', 1))->value('idEcole');
        $offre = (int) DB::table('abonnement_offres')->value('id');
        if (!$this->ecole || !$offre) {
            $this->markTestSkipped('École ou offre absente.');
        }
        // Seul abonnement de l'école, pour voir l'accès se couper.
        DB::table('abonnements')->where('ecole_id', $this->ecole)->update(['statut' => 'expire']);
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['adhesion_payee' => true, 'adhesion_tranches' => null, 'adhesion_tranches_payees' => 0]);
        DB::table('abonnement_paiements')->where('ecole_id', $this->ecole)->where('statut', 'paye')->update(['frais_adhesion' => 0]);
        $this->abonnement = (int) DB::table('abonnements')->insertGetId(['ecole_id' => $this->ecole, 'offre_id' => $offre, 'statut' => 'actif',
            'debut_at' => now()->subDays(2), 'fin_at' => now()->addDays(28), 'created_at' => now(), 'updated_at' => now()]);
        $this->paiement = (int) DB::table('abonnement_paiements')->insertGetId(['abonnement_id' => $this->abonnement, 'ecole_id' => $this->ecole,
            'offre_id' => $offre, 'fournisseur' => 'manuel', 'reference' => 'ZTEST-ANNUL-'.uniqid(), 'montant' => 25000, 'frais_adhesion' => 10000,
            'statut' => 'paye', 'paye_at' => now(), 'reverse_statut' => 'en_attente', 'montant_du_developpeur' => 20000, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('abonnements')->where('id', $this->abonnement)->update(['dernier_paiement_id' => $this->paiement]);
    }

    public function test_annuler_puis_supprimer(): void
    {
        $this->actingAs($this->compte('SupAdmin'));
        $this->assertFalse(\App\Support\SubscriptionGate::isBlocked($this->ecole));

        // Supprimer un abonnement encore actif : refusé.
        $this->delete("/dashboard/abonnements/{$this->abonnement}")->assertSessionHas('error');
        $this->assertTrue(DB::table('abonnements')->where('id', $this->abonnement)->exists());

        $this->post("/dashboard/abonnements/{$this->abonnement}/annuler", ['motif' => ''])->assertSessionHasErrors('motif');
        $this->post("/dashboard/abonnements/{$this->abonnement}/annuler", ['motif' => 'Saisie en double'])->assertSessionHas('success');
        $this->assertSame('annule', DB::table('abonnements')->where('id', $this->abonnement)->value('statut'));
        $p = DB::table('abonnement_paiements')->where('id', $this->paiement)->first();
        $this->assertSame('annule', $p->statut);
        $this->assertSame('annule', $p->reverse_statut);
        $this->assertStringContainsString('Saisie en double', (string) $p->review_note);
        $this->assertSame(0, (int) DB::table('ecole')->where('idEcole', $this->ecole)->value('adhesion_payee'));
        $this->assertTrue(\App\Support\SubscriptionGate::isBlocked($this->ecole));

        $this->delete("/dashboard/abonnements/{$this->abonnement}")->assertSessionHas('success');
        $this->assertFalse(DB::table('abonnements')->where('id', $this->abonnement)->exists());
        $this->assertFalse(DB::table('abonnement_paiements')->where('id', $this->paiement)->exists());
    }

    public function test_reserve_au_supadmin(): void
    {
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
        $this->post("/dashboard/abonnements/{$this->abonnement}/annuler", ['motif' => 'Essai'])->assertForbidden();
        $this->delete("/dashboard/abonnements/{$this->abonnement}")->assertForbidden();
        $this->assertSame('actif', DB::table('abonnements')->where('id', $this->abonnement)->value('statut'));
    }

    public function test_boutons_selon_le_statut(): void
    {
        $this->actingAs($this->compte('SupAdmin'));
        $rendu = fn () => view('dashboards.partials.abonnement-annulation', ['abonnementRow' => Abonnement::with('offre')->find($this->abonnement), 'nomEcole' => 'École test'])->render();
        $actif = $rendu();
        $this->assertStringContainsString(route('dashboard.abonnements.annuler', $this->abonnement), $actif);
        $this->assertStringNotContainsString('Supprimer', $actif);

        DB::table('abonnements')->where('id', $this->abonnement)->update(['statut' => 'annule']);
        $annule = $rendu();
        $this->assertStringContainsString(route('dashboard.abonnements.supprimer', $this->abonnement), $annule);
        $this->assertStringNotContainsString('name="motif"', $annule);
    }

    /** École d'un revendeur : la commission annulée disparaît de ses écrans et de ceux du SupAdmin. */
    public function test_disparait_chez_le_revendeur(): void
    {
        $compte = \App\Models\User::withoutGlobalScopes()->where('droit', 'revendeur')->where('statut', 1)->whereNotNull('id_revendeur')->first();
        if (!$compte) {
            $this->markTestSkipped('Aucun compte revendeur.');
        }
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['id_revendeur' => $compte->id_revendeur]);
        DB::table('abonnement_paiements')->where('id', $this->paiement)->update(['reverse_statut' => null, 'commission_revendeur' => 12345, 'commission_statut' => 'a_verser']);
        $offre = DB::table('abonnement_offres')->where('id', DB::table('abonnements')->where('id', $this->abonnement)->value('offre_id'))->value('nom');

        $this->actingAs($compte);
        $this->get('/revendeur')->assertOk()->assertSee('12 345', false);
        $this->actingAs($this->compte('SupAdmin'));
        $this->get('/configuration/revendeurs')->assertOk()->assertSee('12 345', false);

        $this->post("/dashboard/abonnements/{$this->abonnement}/annuler", ['motif' => 'Erreur'])->assertSessionHas('success');
        $this->assertSame('annule', DB::table('abonnement_paiements')->where('id', $this->paiement)->value('commission_statut'));
        $this->get('/configuration/revendeurs')->assertOk()->assertDontSee('12 345', false);
        $this->actingAs($compte);
        $this->get('/revendeur')->assertOk()->assertDontSee('12 345', false)->assertDontSee('25 000', false);

        $this->actingAs($this->compte('SupAdmin'));
        $this->delete("/dashboard/abonnements/{$this->abonnement}")->assertSessionHas('success');
        $this->assertFalse(DB::table('abonnement_paiements')->where('id', $this->paiement)->exists());
    }

    /** Page Abonnements : annuler le paiement annule aussi son abonnement ; puis le supprimer efface les deux. */
    public function test_depuis_la_page_abonnements(): void
    {
        $this->actingAs($this->compte('SupAdmin'));
        $this->get('/abonnements?status=paye')->assertOk()->assertSee(route('abonnements.paiements.annuler', $this->paiement), false);

        $this->delete("/abonnements/paiements/{$this->paiement}")->assertSessionHas('error');
        $this->post("/abonnements/paiements/{$this->paiement}/annuler", ['motif' => 'Validé par erreur'])->assertSessionHas('success');
        $this->assertSame('annule', DB::table('abonnement_paiements')->where('id', $this->paiement)->value('statut'));
        $this->assertSame('annule', DB::table('abonnements')->where('id', $this->abonnement)->value('statut'));
        $this->get('/abonnements?status=annule')->assertOk()->assertSee(route('abonnements.paiements.supprimer', $this->paiement), false);

        $this->delete("/abonnements/paiements/{$this->paiement}")->assertSessionHas('success');
        $this->assertFalse(DB::table('abonnement_paiements')->where('id', $this->paiement)->exists());
        $this->assertFalse(DB::table('abonnements')->where('id', $this->abonnement)->exists());
    }

    /** Tranche d'adhésion payée seule (sans abonnement) : annulée et supprimée seule. */
    public function test_paiement_sans_abonnement(): void
    {
        $seul = (int) DB::table('abonnement_paiements')->insertGetId(['ecole_id' => $this->ecole, 'offre_id' => null, 'fournisseur' => 'manuel',
            'reference' => 'ZTEST-ADH-'.uniqid(), 'montant' => 5000, 'frais_adhesion' => 5000, 'statut' => 'paye', 'paye_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->compte('SupAdmin'));
        $this->post("/abonnements/paiements/{$seul}/annuler", ['motif' => 'Erreur'])->assertSessionHas('success');
        $this->assertSame('annule', DB::table('abonnement_paiements')->where('id', $seul)->value('statut'));
        $this->assertSame('actif', DB::table('abonnements')->where('id', $this->abonnement)->value('statut'));
        $this->delete("/abonnements/paiements/{$seul}")->assertSessionHas('success');
        $this->assertFalse(DB::table('abonnement_paiements')->where('id', $seul)->exists());
        $this->assertTrue(DB::table('abonnement_paiements')->where('id', $this->paiement)->exists());

        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
        $this->post("/abonnements/paiements/{$this->paiement}/annuler", ['motif' => 'Essai'])->assertForbidden();
        $this->delete("/abonnements/paiements/{$this->paiement}")->assertForbidden();
    }
}
