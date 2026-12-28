<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use Illuminate\Support\Facades\DB;

/** Saisie classique d'une évaluation : enregistrement automatique (réponse courte) et passage seul à l'élève suivant. */
class SaisieAutomatiqueNotesTest extends IntegrationTestCase
{
    public function test_la_page_enregistre_seule_et_descend_a_l_eleve_suivant(): void
    {
        $this->withoutMiddleware(EnsureActiveSubscription::class);
        $admin = $this->compte('Admin', 17);
        $id = DB::table('ligne_evaluation as l')->join('classe as c', 'c.id_classe', '=', 'l.id_classe')
            ->where('c.idEcole', 17)->orderByDesc('l.id_ligneEvaluation')->value('l.id_evaluation');
        if (!$id) {
            $this->markTestSkipped('Aucune évaluation dans l\'école 17.');
        }
        $this->actingAs($admin)->withSession(['idEcole' => 17]);

        $this->get("/evaluations/{$id}/edit")->assertOk()
            ->assertSee('assets/js/saisie-suivante.js', false)
            ->assertSee('data-etat-enregistrement', false)
            ->assertSee('data-auto-suivant', false);

        $lignes = DB::table('ligne_evaluation')->where('id_evaluation', $id)->orderBy('id_ligneEvaluation')->get(['id_ligneEvaluation', 'note']);
        $saisie = ['id_ligneEvaluation' => $lignes->pluck('id_ligneEvaluation')->all(), 'note' => $lignes->map(fn ($l) => $l->note ?? 0)->all()];
        $saisie['note'][0] = 7.5;

        // Envoi automatique : réponse JSON, la note est enregistrée.
        $this->putJson("/evaluations/{$id}", $saisie)->assertOk()->assertJsonStructure(['message', 'heure']);
        $this->assertEquals(7.5, DB::table('ligne_evaluation')->where('id_ligneEvaluation', $saisie['id_ligneEvaluation'][0])->value('note'));

        // Note au-dessus du barème : refusée, rien ne change.
        $saisie['note'][0] = 999;
        $this->putJson("/evaluations/{$id}", $saisie)->assertStatus(422);
        $this->assertEquals(7.5, DB::table('ligne_evaluation')->where('id_ligneEvaluation', $saisie['id_ligneEvaluation'][0])->value('note'));

        // Le bouton classique continue de rediriger.
        $saisie['note'][0] = 8;
        $this->put("/evaluations/{$id}", $saisie)->assertRedirect();

        // Saisie rapide : interrupteur et état de l'enregistrement automatique.
        $this->get('/evaluations')->assertOk()->assertSee('data-sr-auto', false)->assertSee('sr_auto_suivant', false);
    }
}
