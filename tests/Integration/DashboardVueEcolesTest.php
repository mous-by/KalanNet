<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/** Tableau de bord du SupAdmin : la vue globale des écoles se filtre (nom, état de l'abonnement) et se pagine. */
class DashboardVueEcolesTest extends IntegrationTestCase
{
    public function test_filtre_et_pages(): void
    {
        $this->actingAs($this->compte('SupAdmin'));
        $total = DB::table('ecole')->count();

        $html = $this->get('/dashboard')->assertOk()->assertSee('Rechercher une école')->getContent();
        $this->assertStringContainsString('1 à '.min(15, $total).' sur', $html);

        $ecole = DB::table('ecole')->orderBy('idEcole')->first();
        $this->get('/dashboard?ecole_q='.urlencode($ecole->nomEcole))->assertOk()->assertSee($ecole->nomEcole);

        $this->get('/dashboard?ecole_q=zzzz-aucune-ecole-zzzz')->assertOk()->assertSee('Aucune école trouvée.');
        $this->get('/dashboard?ecole_etat=inconnu')->assertOk(); // état inconnu : ignoré

        if ($total > 15) {
            $this->get('/dashboard?page_ecoles=2')->assertOk()->assertSee('16 à', false);
        }
    }
}
