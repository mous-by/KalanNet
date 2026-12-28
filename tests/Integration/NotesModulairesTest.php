<?php

namespace Tests\Integration;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ModuleFormation;
use App\Models\NoteModule;
use App\Models\SessionModule;
use App\Support\Modulaire\ResultatsCohorte;
use Illuminate\Support\Facades\DB;

/** Formation modulaire, lot 2 : saisie par session, arrêt, rattrapages sans limite, moyennes, traces. */
class NotesModulairesTest extends IntegrationTestCase
{
    use PreparationModulaire;

    public function test_sessions_jusqu_a_validation(): void
    {
        $this->get('/modulaire/classes')->assertOk()->assertSee('TBT TST 2025');
        $this->get($this->url($this->m1))->assertOk()->assertSee('Bakary')->assertSee('3 apprenant(s) convoqué(s) à la session 1', false);

        // Session 1 : Awa 75, Bakary 40, Coumba absente.
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => 40], ['Coumba'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('valide', $this->resultat('Awa', $this->m1)['observation']);
        $this->assertSame('session', $this->resultat('Bakary', $this->m1)['observation']);
        $this->assertSame(0.0, $this->resultat('Coumba', $this->m1)['retenue']);

        // Pas de session 2 tant que la 1 n'est pas arrêtée.
        $this->post($this->url($this->m1, 'session-suivante'))->assertStatus(422);
        $this->saisir($this->m1, 2, ['Bakary' => 70])->assertStatus(422);

        $this->post($this->url($this->m1, 'arreter'))->assertSessionHas('success');
        $this->post($this->url($this->m1, 'session-suivante'))->assertSessionHas('success', fn ($m) => str_contains($m, '2 apprenant(s) convoqué(s)'));

        // Session 2 : Awa (déjà validée) n'est pas convoquée ; Bakary 65 ; Coumba sans note -> absente à l'arrêt.
        $this->get($this->url($this->m1).'?session=2')->assertOk()->assertSee('Validé avant');
        $this->saisir($this->m1, 2, ['Awa' => 10, 'Bakary' => 65]);
        $this->assertSame(75.0, $this->resultat('Awa', $this->m1)['retenue']);
        $this->post($this->url($this->m1, 'arreter'))->assertSessionHas('success', fn ($m) => str_contains($m, '1 apprenant(s) sans note ont été notés absents'));
        $this->assertSame(['session1' => 40.0, 'session2' => 65.0], array_intersect_key($this->resultat('Bakary', $this->m1), ['session1' => 0, 'session2' => 0]));

        // Session 3 : Coumba seule ; sa note remplace la colonne Session 2.
        $this->post($this->url($this->m1, 'session-suivante'))->assertSessionHas('success', fn ($m) => str_contains($m, '1 apprenant(s) convoqué(s)'));
        $this->saisir($this->m1, 3, ['Coumba' => 70]);
        $coumba = $this->resultat('Coumba', $this->m1);
        $this->assertSame([0.0, 70.0, 70.0, 'valide', 3], [$coumba['session1'], $coumba['session2'], $coumba['retenue'], $coumba['observation'], $coumba['sessions']]);
        $this->post($this->url($this->m1, 'arreter'));

        // Tout le monde a validé : pas de session 4.
        $this->post($this->url($this->m1, 'session-suivante'))->assertSessionHas('error');
        $this->get($this->url($this->m1).'?session=3')->assertOk()->assertDontSee('Ouvrir la session 4');

        // Modules évalués.
        $this->get("/modulaire/classes/{$this->classe->id_classe}")->assertOk()
            ->assertSee('Session 3 arrêtée')->assertSee('Sans formateur')->assertSee('1</strong> module(s) évalué(s) sur 3', false);
    }

    public function test_moyennes_et_releve_de_competences(): void
    {
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => 40]);
        $resultats = new ResultatsCohorte($this->classe->fresh());
        $this->assertSame(75.0, $resultats->moyenne($this->eleves['Awa']));
        $this->assertSame(0.0, $resultats->moyenne($this->eleves['Coumba'])); // module évalué sans note : 0

        // Module 2 (disciplinaire) : compte au relevé de notes, pas au relevé de compétences. Moyenne simple par défaut.
        $this->saisir($this->m2, 1, ['Awa' => 50]);
        $resultats = new ResultatsCohorte($this->classe->fresh());
        $this->assertSame(62.5, $resultats->moyenne($this->eleves['Awa']));
        $this->assertSame(75.0, $resultats->moyenne($this->eleves['Awa'], competencesSeulement: true));
        $this->assertSame('non_evalue', $resultats->resultat($this->eleves['Awa'], $this->m3->id_module)['observation']);
    }

    public function test_regles_de_calcul_reglables_par_ecole(): void
    {
        $this->saisir($this->m1, 1, ['Awa' => 75]);
        $this->saisir($this->m2, 1, ['Awa' => 50]);

        // Un établissement (privé par exemple) choisit la moyenne pondérée, ses coefficients et la dernière note.
        $this->put('/configuration/modulaire/regles-calcul', ['note_retenue' => 'derniere', 'moyenne' => 'ponderee',
            'coefficients' => ['particuliere' => 3, 'generale' => 1.5, 'disciplinaire' => 1.5]])->assertSessionHas('success');
        $resultats = new ResultatsCohorte($this->classe->fresh());
        $this->assertSame(round((75 * 3 + 50 * 1.5) / 4.5, 2), $resultats->moyenne($this->eleves['Awa']));
        $this->get('/configuration/modulaire')->assertOk()->assertSee('Règles de calcul')->assertSee('Remettre par défaut');

        // Coefficient refusé, puis retour aux règles par défaut.
        $this->put('/configuration/modulaire/regles-calcul', ['note_retenue' => 'derniere', 'moyenne' => 'ponderee',
            'coefficients' => ['particuliere' => 0, 'generale' => 1.5, 'disciplinaire' => 1.5]])->assertSessionHasErrors('coefficients.particuliere');
        $this->put('/configuration/modulaire/regles-calcul', ['action' => 'defaut'])->assertSessionHas('success');
        $resultats = new ResultatsCohorte($this->classe->fresh());
        $this->assertSame(62.5, $resultats->moyenne($this->eleves['Awa']));
    }

    public function test_note_effacee_et_validation_des_notes(): void
    {
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => 40]);
        // Case vide seule (page restée ouverte pendant qu'un autre saisit) : la note reste.
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => null])->assertSessionHasNoErrors();
        $this->assertEquals(40, $this->resultat('Bakary', $this->m1)['retenue']);
        // Case vidée par la personne qui saisit (« effacer ») : la note est retirée.
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => null], [], ['effacer' => [$this->eleves['Bakary'] => 1]])->assertSessionHasNoErrors();
        $this->assertNull($this->resultat('Bakary', $this->m1)['retenue']);
        $this->saisir($this->m1, 1, ['Awa' => 120])->assertSessionHasErrors('notes.'.$this->eleves['Awa']);
    }

    public function test_session_arretee_modification_tracee(): void
    {
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => 40, 'Coumba' => 55]);
        $this->post($this->url($this->m1, 'arreter'));

        // Sans motif : refusé.
        $this->saisir($this->m1, 1, ['Bakary' => 45])->assertSessionHasErrors('motif');
        $this->assertSame(40.0, $this->resultat('Bakary', $this->m1)['retenue']);

        // Avec motif : modifié et tracé.
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => 45, 'Coumba' => 55], [], ['motif' => 'Erreur de report'])->assertSessionHasNoErrors();
        $this->assertSame(45.0, $this->resultat('Bakary', $this->m1)['retenue']);
        $trace = DB::table('notes_modules_historique')->where('id_ecole', $this->ecole)->latest('id')->first();
        $this->assertSame(['40.00', '45.00', 'Erreur de report'], [$trace->ancienne_note, $trace->nouvelle_note, $trace->motif]);
        $this->assertSame(1, DB::table('notes_modules_historique')->where('id_ecole', $this->ecole)->where('motif', 'Erreur de report')->count());
    }

    public function test_droits_de_l_enseignant_correcteur(): void
    {
        $enseignant = \App\Models\User::withoutGlobalScopes()->where('idEcole', $this->ecole)->where('droit', 'Enseignant')
            ->where('statut', 1)->whereNotNull('id_enseignant')->first();
        $autre = DB::table('enseignants')->where('id_ecole', $this->ecole)->where('id_enseignant', '!=', $enseignant->id_enseignant)->value('id_enseignant');
        $permission = fn ($name) => DB::table('permissions')->where('name', $name)->value('id');
        DB::table('user_permission')->where('user_id', $enseignant->idUtilisateur)->delete();

        // Sans permission : rien.
        $this->actingAs($enseignant->fresh());
        $this->get('/modulaire/classes')->assertForbidden();

        // Saisie permise : il saisit la session 1 et en devient le correcteur.
        DB::table('user_permission')->insert(['user_id' => $enseignant->idUtilisateur, 'permission_id' => $permission('modulaire_notes_saisie')]);
        $this->actingAs($enseignant->fresh());
        $this->saisir($this->m1, 1, ['Awa' => 75])->assertSessionHasNoErrors();
        $session = SessionModule::withoutGlobalScopes()->where('id_classe', $this->classe->id_classe)->where('id_module', $this->m1->id_module)->first();
        $this->assertSame((int) $enseignant->id_enseignant, (int) $session->id_enseignant);

        // Il ne peut ni arrêter, ni saisir un module corrigé par un autre.
        $this->post($this->url($this->m1, 'arreter'))->assertForbidden();
        if ($autre) {
            $this->saisir($this->m2, 1, ['Awa' => 50], [], ['id_enseignant' => $autre]);
            $this->saisir($this->m2, 1, ['Awa' => 55])->assertForbidden();
        }

        // Session arrêtée par l'Admin : l'enseignant ne la modifie plus.
        $this->actingAs($this->adminComplet($this->ecole));
        $this->post($this->url($this->m1, 'arreter'));
        $this->actingAs($enseignant->fresh());
        $this->saisir($this->m1, 1, ['Awa' => 80], [], ['motif' => 'x'])->assertForbidden();
        $this->assertSame(75.0, (float) NoteModule::withoutGlobalScopes()->where('id_session_module', $session->id_session_module)->value('note'));
    }

    public function test_classe_classique_refusee(): void
    {
        $classique = Classe::withoutGlobalScopes()->where('idEcole', $this->ecole)->where('mode_evaluation', 'classique')->value('id_classe');
        if ($classique) {
            $this->get("/modulaire/classes/{$classique}")->assertNotFound();
        }
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['formation_modulaire' => false]);
        $this->get('/modulaire/classes')->assertNotFound();
    }
}
