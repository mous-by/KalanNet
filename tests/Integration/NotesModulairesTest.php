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
    private int $ecole;
    private Classe $classe;
    private ModuleFormation $m1;
    private ModuleFormation $m2;
    private ModuleFormation $m3;
    /** @var array<string, int> */
    private array $eleves = [];

    protected function setUp(): void
    {
        parent::setUp();
        $ids = DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->orderBy('idEcole')->limit(300)->pluck('idEcole');
        foreach ($ids as $id) {
            if (!\App\Support\SubscriptionGate::isBlocked((int) $id)
                && DB::table('utilisateurs')->where('idEcole', $id)->where('droit', 'Enseignant')->where('statut', 1)->whereNotNull('id_enseignant')->exists()) {
                $this->ecole = (int) $id;
                break;
            }
        }
        if (!isset($this->ecole)) {
            $this->markTestSkipped('Aucune école avec Admin, enseignants et abonnement en cours.');
        }

        DB::table('ecole')->where('idEcole', $this->ecole)->update(['formation_modulaire' => true]);
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);

        $idCycle = DB::table('cycles_formation')->insertGetId(['id_ecole' => $this->ecole, 'code' => 'TBT', 'nom' => 'Test', 'duree_annees' => 4, 'duree_max_annees' => 6, 'actif' => 1]);
        $idFiliere = DB::table('filieres')->insertGetId(['id_ecole' => $this->ecole, 'code' => 'TST', 'nom_filiere' => 'Filière test', 'id_cycle' => $idCycle, 'actif' => 1]);
        $module = fn ($n, $rubrique, $general = false, $annee = 1) => ModuleFormation::withoutGlobalScopes()->create([
            'id_ecole' => $this->ecole, 'id_filiere' => $idFiliere, 'numero' => $n, 'intitule' => "Module test {$n}",
            'rubrique' => $rubrique, 'enseignement_general' => $general, 'annee_formation' => $annee, 'seuil' => 60, 'actif' => true,
        ]);
        $this->m1 = $module(1, 'particuliere');
        $this->m2 = $module(2, 'generale', true);
        $this->m3 = $module(3, 'particuliere', false, 2);

        $this->classe = Classe::withoutGlobalScopes()->create([
            'nom_classe' => 'TBT TST 2025', 'idEcole' => $this->ecole, 'ordreEnseignement' => 'secondairetechniqueetprofessionnel',
            'mode_evaluation' => 'modulaire', 'id_cycle' => $idCycle, 'id_filiere' => $idFiliere, 'promotion' => 2025,
        ]);
        $annee = AnneeScolaire::enCours($this->ecole)?->id_anneeScolaire ?? DB::table('anneescolaire')->value('id_anneeScolaire');
        foreach (['Awa', 'Bakary', 'Coumba'] as $prenom) {
            $this->eleves[$prenom] = DB::table('eleve')->insertGetId([
                'nom_eleve' => 'ZTEST', 'prenom_eleve' => $prenom, 'genre_eleve' => 'F', 'lieu_naiss' => 'Ségou', 'image' => '',
                'cas_social' => 0, 'date_inscription' => now()->toDateString(), 'id_classe' => $this->classe->id_classe,
                'id_annee' => $annee, 'id_ecole' => $this->ecole,
            ]);
        }
    }

    private function url(ModuleFormation $m, string $action = ''): string
    {
        return "/modulaire/classes/{$this->classe->id_classe}/modules/{$m->id_module}".($action ? "/{$action}" : '');
    }

    private function saisir(ModuleFormation $m, int $session, array $notes, array $absents = [], array $extra = [])
    {
        $champsNotes = [];
        foreach ($notes as $prenom => $note) {
            $champsNotes[$this->eleves[$prenom]] = $note;
        }
        $champsAbsents = [];
        foreach ($absents as $prenom) {
            $champsAbsents[$this->eleves[$prenom]] = 1;
        }

        return $this->post($this->url($m, 'notes'), ['session' => $session, 'notes' => $champsNotes, 'absent' => $champsAbsents] + $extra);
    }

    private function resultat(string $prenom, ModuleFormation $m): array
    {
        return (new ResultatsCohorte($this->classe->fresh()))->resultat($this->eleves[$prenom], $m->id_module);
    }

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
            ->assertSee('Session 3 arrêtée')->assertSee('Pas encore évalué')->assertSee('1</strong> module(s) évalué(s) sur 3', false);
    }

    public function test_moyennes_ponderees_et_releve_de_competences(): void
    {
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => 40]);
        $resultats = new ResultatsCohorte($this->classe->fresh());
        $this->assertSame(75.0, $resultats->moyenne($this->eleves['Awa']));
        $this->assertSame(0.0, $resultats->moyenne($this->eleves['Coumba'])); // module évalué sans note : 0

        // Module 2 (enseignement général, coef. 1,5) : compte au relevé de notes, pas au relevé de compétences.
        $this->saisir($this->m2, 1, ['Awa' => 50]);
        $resultats = new ResultatsCohorte($this->classe->fresh());
        $this->assertSame(round((75 * 3 + 50 * 1.5) / 4.5, 2), $resultats->moyenne($this->eleves['Awa']));
        $this->assertSame(75.0, $resultats->moyenne($this->eleves['Awa'], competencesSeulement: true));
        $this->assertSame('non_evalue', $resultats->resultat($this->eleves['Awa'], $this->m3->id_module)['observation']);
    }

    public function test_note_effacee_et_validation_des_notes(): void
    {
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => 40]);
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => null])->assertSessionHasNoErrors();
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
