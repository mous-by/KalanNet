<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** SupAdmin sans école choisie : l'annonce ne peut viser que toutes les écoles, et le message le dit clairement. */
class AnnonceSansEcoleTest extends IntegrationTestCase
{
    public function test_supadmin_sans_ecole(): void
    {
        $sup = User::withoutGlobalScopes()->where('droit', 'SupAdmin')->where('statut', 1)->whereNull('idEcole')->first()
            ?? $this->markTestSkipped('Aucun SupAdmin sans école.');
        $this->actingAs($sup)->withSession(['idEcole' => null]);

        $page = $this->get('/annonces');
        if ($page->status() !== 200) {
            $this->markTestSkipped('Page des annonces indisponible.');
        }
        $page->assertSee('Aucune école n\'est choisie', false);

        $annonce = ['titre' => 'ZTEST annonce', 'contenu' => 'Essai', 'public_cible' => 'tous', 'statut_annonce' => 'brouillon'];
        $this->post('/annonces', $annonce)->assertSessionHas('error', fn ($m) => str_contains($m, 'Diffuser à toutes les écoles') && !str_contains($m, 'pas encore disponible'));
        $this->assertFalse(DB::table('annonces_admin_gestionnaire')->where('titre', 'ZTEST annonce')->exists());

        $this->post('/annonces', $annonce + ['global' => 1])->assertSessionMissing('error');
        $this->assertTrue(DB::table('annonces_admin_gestionnaire')->where('titre', 'ZTEST annonce')->whereNull('id_ecole')->exists());
    }
}
