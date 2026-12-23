<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/** Liste des comptes : 50 par page et par onglet, l'onglet reste ouvert d'une page à l'autre. */
class UtilisateursPaginationTest extends IntegrationTestCase
{
    public function test_pages_par_onglet(): void
    {
        $this->actingAs($this->compte('SupAdmin'));
        $admins = DB::table('utilisateurs')->whereNull('id_enseignant')->whereNull('id_parent')
            ->whereNotIn('droit', ['DAE', 'DCAP', 'revendeur', 'SupAdmin'])->count();
        if ($admins <= 50) {
            $this->markTestSkipped('Moins de 51 comptes administratifs dans la base locale.');
        }

        $page1 = $this->get('/configuration/utilisateurs')->assertOk()
            ->assertSee('1 à 50 sur', false)
            ->assertSee('tab=administrateurs&amp;page_administrateurs=2', false);
        $this->assertLessThanOrEqual(400, substr_count($page1->getContent(), '<tr'));

        // Page 2 : l'onglet Administrateurs reste actif.
        $this->get('/configuration/utilisateurs?tab=administrateurs&page_administrateurs=2')->assertOk()
            ->assertSee('51 à', false)
            ->assertSee('id="administrateurs-tab" data-bs-toggle="tab"', false);
        $html = $this->get('/configuration/utilisateurs?tab=administrateurs&page_administrateurs=2')->getContent();
        $this->assertMatchesRegularExpression('/class="nav-link active theme-pill-active" id="administrateurs-tab"/', $html);
    }
}
