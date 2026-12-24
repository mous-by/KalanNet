<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Formation modulaire, lot 8 : fiche élève ETP, anciens apprenants, listes transmises à l'Académie,
 * WhatsApp aux parents, expérience des enseignants, école mixte (pas de bulletin pour une cohorte).
 */
class EtpLotHuitTest extends IntegrationTestCase
{
    use PreparationModulaire;

    /** Les trois modules évalués : Awa et Coumba valident tout, Bakary garde une dette. */
    private function toutEvaluer(): void
    {
        foreach ([$this->m1, $this->m2, $this->m3] as $m) {
            $this->saisir($m, 1, ['Awa' => 80, 'Bakary' => $m === $this->m2 ? 30 : 70, 'Coumba' => 65])->assertSessionHasNoErrors();
            $this->post($this->url($m, 'arreter'))->assertSessionHasNoErrors();
        }
    }

    public function test_fiche_eleve_etp(): void
    {
        $id = $this->eleves['Awa'];
        $this->get("/eleves/{$id}/edit")->assertOk()->assertSee('Formation modulaire (ETP)')->assertSee('N° de place au DEF');
        $eleve = DB::table('eleve')->where('id_eleve', $id)->first();
        $this->put("/eleves/{$id}", [
            'prenom_eleve' => 'Awa', 'nom_eleve' => 'ZTEST', 'genre_eleve' => 'Féminin', 'id_classe' => $this->classe->id_classe,
            'id_annee' => $eleve->id_annee, 'etp' => ['def_lieu' => 'Ségou', 'def_numero_place' => '1234', 'reoriente' => '1',
                'etablissement_origine' => 'Lycée de Markala', 'cap_origine' => 'CAP Électricité', 'exclusion_motif' => '', 'exclusion_annee' => ''],
        ])->assertSessionHasNoErrors();
        $etp = DB::table('eleves_etp')->where('id_eleve', $id)->first();
        $this->assertSame(['Ségou', '1234', 1, 'Lycée de Markala', 'CAP Électricité'], [$etp->def_lieu, $etp->def_numero_place, (int) $etp->reoriente, $etp->etablissement_origine, $etp->cap_origine]);
    }

    public function test_anciens_apprenants_et_insertion(): void
    {
        // Tant que tout le référentiel n'est pas évalué, pas de diplômés.
        $this->post("/modulaire/classes/{$this->classe->id_classe}/anciens")->assertSessionHas('error');
        $this->toutEvaluer();
        $this->post("/modulaire/classes/{$this->classe->id_classe}/anciens")->assertRedirect();
        $anciens = DB::table('anciens_apprenants')->where('id_classe', $this->classe->id_classe)->pluck('id_eleve')->sort()->values()->all();
        $this->assertSame(collect([$this->eleves['Awa'], $this->eleves['Coumba']])->sort()->values()->all(), $anciens);

        $ancien = DB::table('anciens_apprenants')->where('id_eleve', $this->eleves['Awa'])->value('id_ancien');
        $this->put("/modulaire/anciens/{$ancien}", ['employeur' => 'EDM-SA', 'poste' => 'Électricienne', 'date_embauche' => '2026-10-01', 'telephone' => '70000000'])->assertSessionHasNoErrors();
        $this->get('/modulaire/anciens?promotion=2025')->assertOk()->assertSee('EDM-SA')->assertSee('1</strong> en emploi sur 2', false);
        $this->get('/modulaire/anciens?format=xlsx')->assertOk();

        // Un ancien d'une autre école ne se modifie pas.
        $autre = DB::table('anciens_apprenants')->insertGetId(['id_ecole' => $this->autreEcole($this->ecole), 'id_eleve' => 1, 'id_classe' => 1]);
        $this->put("/modulaire/anciens/{$autre}", ['employeur' => 'Pirate'])->assertNotFound();
        $this->delete("/modulaire/anciens/{$autre}")->assertNotFound();
        $this->assertNull(DB::table('anciens_apprenants')->where('id_ancien', $autre)->value('employeur'));
    }

    public function test_listes_transmises_a_l_academie(): void
    {
        $dae = User::withoutGlobalScopes()->where('droit', 'DAE')->where('statut', 1)->whereNotNull('id_academie')->first()
            ?? $this->markTestSkipped('Aucun compte DAE.');
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['id_academie' => $dae->id_academie]);
        $this->toutEvaluer();

        $this->post("/modulaire/classes/{$this->classe->id_classe}/transmettre", ['sorte' => 'avec'])->assertSessionHas('success');
        $t = DB::table('transmissions_modulaires')->where('id_classe', $this->classe->id_classe)->first();
        $this->assertSame([(int) $dae->id_academie, 1], [(int) $t->id_academie, count(json_decode($t->donnees, true)['lignes'])]);
        $this->get("/modulaire/classes/{$this->classe->id_classe}")->assertOk()->assertSee('Dernières transmissions');

        $this->actingAs($dae);
        $this->get('/territoire/listes-modulaires')->assertOk()->assertSee($this->classe->nom_classe);
        $this->get("/territoire/listes-modulaires/{$t->id_transmission}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');

        // Une autre académie ne la voit pas ; une école ne lit pas l'espace de l'Académie.
        DB::table('transmissions_modulaires')->where('id_transmission', $t->id_transmission)->update(['id_academie' => 999999]);
        $this->get("/territoire/listes-modulaires/{$t->id_transmission}/pdf")->assertNotFound();
        $this->actingAs($this->adminComplet($this->ecole));
        $this->get('/territoire/listes-modulaires')->assertForbidden();
    }

    public function test_whatsapp_aux_parents_a_l_arret(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['notification_whatsapp' => 1]);
        $parent = DB::table('parents')->insertGetId(['nom_prenom_parent' => 'Parent Test', 'email_parent' => null,
            'telephone_parent' => '70 11 22 33', 'genre' => 'Masculin', 'idEcole' => $this->ecole, 'pwd' => 'x']);
        DB::table('ligneparents_eleves')->insert(['id_eleve' => $this->eleves['Bakary'], 'id_parent' => $parent, 'informer' => 'Oui', 'lien_parent' => 'Père']);
        config(['services.whatsapp' => ['driver' => 'ultramsg', 'ultramsg' => ['instance' => 'i1', 'token' => 't']]]);
        Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true'])]);

        $this->saisir($this->m1, 1, ['Awa' => 80, 'Bakary' => 30, 'Coumba' => 65]);
        $this->post($this->url($this->m1, 'arreter'))->assertSessionHasNoErrors();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r['to'] === '+22370112233' && str_contains($r['body'], 'Module test 1')
            && str_contains($r['body'], 'reprise'));
    }

    public function test_experience_et_fiche_d_actualisation_de_l_enseignant(): void
    {
        $id = (int) DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => 'ZTEST Formateur', 'telephone_enseignant' => '70000000',
            'matricule' => 'ZT-EXP', 'id_ecole' => $this->ecole, 'is_deleted' => 0]);
        $this->get("/enseignants/{$id}")->assertOk()->assertSee('Expérience professionnelle');
        $this->post("/enseignants/{$id}/experiences", ['employeur' => 'SOMAPEP', 'poste' => 'Technicien', 'annee_debut' => 2015, 'annee_fin' => 2010])->assertSessionHasErrors('annee_fin');
        $this->post("/enseignants/{$id}/experiences", ['employeur' => 'SOMAPEP', 'poste' => 'Technicien', 'annee_debut' => 2015, 'annee_fin' => 2019])->assertSessionHasNoErrors();
        $this->get("/enseignants/{$id}")->assertOk()->assertSee('SOMAPEP');
        $this->get("/enseignants/{$id}/fiche-actualisation")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post("/enseignants/{$id}/actualiser")->assertSessionHasNoErrors();
        $this->assertSame(now()->toDateString(), DB::table('enseignants')->where('id_enseignant', $id)->value('actualise_le'));

        // L'enseignant d'une autre école est refusé.
        $etranger = (int) DB::table('enseignants')->where('id_ecole', '!=', $this->ecole)->value('id_enseignant');
        $this->post("/enseignants/{$etranger}/experiences", ['employeur' => 'X', 'poste' => 'Y'])->assertStatus(404);
        $exp = DB::table('enseignant_experiences')->where('id_enseignant', $id)->value('id_experience');
        $this->delete("/enseignants/{$etranger}/experiences/{$exp}")->assertStatus(404);
        $this->delete("/enseignants/{$id}/experiences/{$exp}")->assertSessionHasNoErrors();
    }

    public function test_ecole_mixte_pas_de_bulletin_ni_d_evaluation_classique_pour_une_cohorte(): void
    {
        $this->get("/pedagogie/classes/{$this->classe->id_classe}/bulletins")->assertRedirect("/modulaire/classes/{$this->classe->id_classe}");
        $this->assertFalse(Classe::query()->avecNotes()->where('id_classe', $this->classe->id_classe)->exists());
        $this->post('/evaluations/store', ['libeller' => 'Devoir', 'date_evaluation' => now()->toDateString(), 'heure_debut' => '08:00', 'heure_fin' => '09:00',
            'id_classe' => $this->classe->id_classe, 'id_matiere' => DB::table('matiere')->value('id_matiere'),
            'id_annee_scolaire' => DB::table('anneescolaire')->value('id_anneeScolaire'), 'id_note' => DB::table('note')->value('id_note')])
            ->assertSessionHasErrors('id_classe');
    }
}
