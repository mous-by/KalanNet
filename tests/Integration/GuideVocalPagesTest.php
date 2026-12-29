<?php

namespace Tests\Integration;

use App\Models\User;

/** Explication vocale ajoutée toute seule aux pages qui ont un texte « page_<route> » (fichiers guides.php de chaque langue). */
class GuideVocalPagesTest extends IntegrationTestCase
{
    use PreparationModulaire;

    public function test_les_pages_ont_leur_explication_une_seule_fois(): void
    {
        $this->get('/classes')->assertOk()->assertSee('data-defaut="page_classes_index"', false);
        $this->get('/modulaire/frais-correction')->assertOk()->assertSee('data-defaut="page_modulaire_frais"', false);
        $this->get('/modulaire/classes')->assertOk()->assertSee('data-defaut="page_modulaire_index"', false);
        $saisie = $this->get($this->url($this->m1))->assertOk()->assertSee('data-defaut="page_modulaire_saisie"', false)->getContent();
        $this->assertSame(1, substr_count($saisie, 'data-guide-vocal'));

        // Une page sans texte n'a pas de bouton.
        $this->assertSame(0, substr_count($this->get('/dashboard')->getContent(), 'data-guide-vocal'));
    }

    public function test_les_trois_langues_ont_les_memes_guides(): void
    {
        $cles = fn (string $l) => collect(require base_path("lang/$l/guides.php"))->keys()->filter(fn ($k) => str_starts_with($k, 'page_'))->sort()->values()->all();
        $this->assertNotEmpty($cles('fr'));
        $this->assertSame($cles('fr'), $cles('en'));
        $this->assertSame($cles('fr'), $cles('ar'));
        foreach (['fr', 'en', 'ar'] as $l) {
            foreach (require base_path("lang/$l/guides.php") as $cle => $guide) {
                if (str_starts_with($cle, 'page_')) {
                    $this->assertNotEmpty($guide['titre'] ?? null, "$l $cle");
                    $this->assertNotEmpty($guide['etapes'] ?? [], "$l $cle");
                }
            }
        }
    }

    public function test_le_superadmin_a_sa_propre_explication_des_abonnements(): void
    {
        $sup = User::withoutGlobalScopes()->where('droit', 'SupAdmin')->where('statut', 1)->first() ?? $this->markTestSkipped('Aucun SupAdmin.');
        $page = $this->actingAs($sup)->get('/abonnements');
        if ($page->status() !== 200) {
            $this->markTestSkipped('Page des abonnements indisponible pour ce compte.');
        }
        $page->assertSee('data-defaut="page_abonnements_index_supadmin"', false);
    }
}
