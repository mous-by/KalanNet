<?php

namespace Tests\Integration;

use App\Models\AffectationModule;
use App\Models\AnneeScolaire;
use App\Models\EmploiDuTemps;
use App\Models\ModuleFormation;
use Illuminate\Support\Facades\DB;

/** Formation modulaire, lot 6 : émargement, cahier de présence et emploi du temps d'une cohorte portent sur ses modules. */
class CoursModulairesTest extends IntegrationTestCase
{
    use PreparationModulaire { setUp as setUpModulaire; }

    private int $formateur;
    private int $autre;
    private int $annee;

    protected function setUp(): void
    {
        $this->setUpModulaire();
        $nouvel = fn (string $nom) => (int) DB::table('enseignants')->insertGetId([
            'nom_prenom_enseignant' => $nom, 'telephone_enseignant' => '70000000', 'matricule' => $nom,
            'id_ecole' => $this->ecole, 'is_deleted' => 0,
        ]);
        $this->formateur = $nouvel('ZTEST Formateur');
        $this->autre = $nouvel('ZTEST Autre');
        $this->annee = (int) (AnneeScolaire::enCours($this->ecole)?->id_anneeScolaire ?? DB::table('anneescolaire')->value('id_anneeScolaire'));
        AffectationModule::create(['id_classe' => $this->classe->id_classe, 'id_module' => $this->m1->id_module, 'id_enseignant' => $this->formateur, 'id_ecole' => $this->ecole]);
    }

    private function emarger(array $champs)
    {
        return $this->post('/enseignants/emargements', $champs + [
            'id_enseignant' => $this->formateur, 'id_classe' => $this->classe->id_classe, 'id_matiere' => 'M'.$this->m1->id_module,
            'new_lecon_titre' => 'Montage du circuit', 'nombre_heure' => 2, 'id_anneeScolaire' => $this->annee,
            'date_emargement' => now()->toDateString(),
        ]);
    }

    public function test_emargement_d_un_module_par_son_formateur(): void
    {
        $this->get('/enseignants/emargements')->assertOk()->assertSee('Matière ou module');

        $this->emarger([])->assertSessionHasNoErrors();
        $e = DB::table('emargement')->where('id_classe', $this->classe->id_classe)->first();
        $this->assertSame($this->m1->id_module, (int) $e->id_module);
        $this->assertNull($e->id_matiere);
        $this->assertNull($e->id_trimestre);
        $this->assertSame('Montage du circuit', $e->chapitre);
        $this->get('/enseignants/emargements')->assertOk()->assertSee('Module 1');

        // Un enseignant qui n'est pas le formateur du module, un module d'une autre filière, une matière : refusés.
        $this->emarger(['id_enseignant' => $this->autre])->assertSessionHasErrors('id_matiere');
        $etranger = ModuleFormation::withoutGlobalScopes()->create([
            'id_ecole' => $this->ecole, 'id_filiere' => DB::table('filieres')->insertGetId(['id_ecole' => $this->ecole, 'code' => 'TS2', 'nom_filiere' => 'Autre', 'id_cycle' => $this->classe->id_cycle, 'actif' => 1]),
            'numero' => 1, 'intitule' => 'Étranger', 'rubrique' => 'particuliere', 'annee_formation' => 1, 'seuil' => 60, 'actif' => true,
        ]);
        $this->emarger(['id_matiere' => 'M'.$etranger->id_module])->assertSessionHasErrors('id_matiere');
        $matiere = (int) DB::table('matiere')->value('id_matiere');
        $this->emarger(['id_matiere' => (string) $matiere, 'id_trimestre' => 1])->assertSessionHasErrors();
        // Sans contenu de séance : refusé.
        $this->emarger(['new_lecon_titre' => null])->assertSessionHasErrors();
        $this->assertSame(1, DB::table('emargement')->where('id_classe', $this->classe->id_classe)->count());

        // L'application reçoit le module comme une matière (« M{id} » et son libellé).
        $token = $this->adminComplet($this->ecole)->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $r = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/emargements?id_classe='.$this->classe->id_classe)->assertOk();
        $this->assertSame('M'.$this->m1->id_module, $r->json('emargements.data.0.matiere.id_matiere'));
        $this->assertStringContainsString('Module test 1', $r->json('emargements.data.0.matiere.nom_matiere'));
    }

    public function test_presence_d_une_cohorte_demande_un_module(): void
    {
        $presence = fn (array $champs) => $this->post('/enseignants/presences', $champs + [
            'id_enseignant' => $this->formateur, 'id_classe' => $this->classe->id_classe, 'date_presence' => now()->toDateString(),
            'nombre_heure' => 2, 'id_anneeScolaire' => $this->annee, 'lecons' => [['titre' => 'Séance 1', 'nombre_heure' => 2]],
        ]);
        $presence(['id_trimestre' => 1])->assertSessionHasErrors('id_module');
        $presence(['id_module' => $this->m1->id_module, 'id_enseignant' => $this->autre])->assertSessionHasErrors('id_module');
        $presence(['id_module' => $this->m1->id_module, 'id_trimestre' => 1])->assertSessionHasNoErrors();

        $p = DB::table('presences')->where('id_classe', $this->classe->id_classe)->first();
        $this->assertSame($this->m1->id_module, (int) $p->id_module);
        $this->assertNull($p->id_trimestre);
        $this->get('/enseignants/presences')->assertOk()->assertSee('Formation modulaire');
    }

    public function test_emploi_du_temps_d_une_cohorte_porte_sur_ses_modules(): void
    {
        $cours = ['id_classe' => $this->classe->id_classe, 'id_annee_scolaire' => $this->annee, 'jour' => 'Lundi', 'heure_debut' => '08:00', 'heure_fin' => '10:00', 'id_enseignant' => $this->formateur];
        $this->post('/pedagogie/timetable', $cours + ['id_matiere' => 'M'.$this->m1->id_module])->assertSessionHasNoErrors();
        $c = EmploiDuTemps::where('id_classe', $this->classe->id_classe)->firstOrFail();
        $this->assertSame($this->m1->id_module, (int) $c->id_module);
        $this->assertNull($c->id_matiere);
        $this->assertSame('M'.$this->m1->id_module, $c->cours_cle);

        // Une matière dans une cohorte : refusée.
        $this->post('/pedagogie/timetable', $cours + ['id_matiere' => (string) DB::table('matiere')->value('id_matiere'), 'jour' => 'Mardi'])->assertSessionHasErrors('id_matiere');

        // La grille propose les modules ; le PDF s'affiche.
        $this->withSession(['idEcole' => $this->ecole, 'timetable_id_classe' => $this->classe->id_classe, 'timetable_id_annee' => $this->annee]);
        $this->get('/pedagogie/timetable')->assertOk()->assertSee('Module 1')->assertSee('Module test 2')
            ->assertSee('value="M'.$this->m2->id_module.'"', false);
        $this->get('/pedagogie/timetable/download-pdf')->assertOk();

        // Grille : un module de la cohorte est enregistré ; une valeur hors cohorte est refusée.
        $this->post('/pedagogie/timetable/save-grid', ['slots' => ['Mardi' => ['h1' => ['id_matiere' => 'M'.$this->m2->id_module, 'heure_debut' => '10:00', 'heure_fin' => '12:00']]]])->assertSessionMissing('error');
        $this->assertSame(1, EmploiDuTemps::where('id_classe', $this->classe->id_classe)->where('id_module', $this->m2->id_module)->count());
        $this->post('/pedagogie/timetable/save-grid', ['slots' => ['Mercredi' => ['h1' => ['id_matiere' => '999999', 'heure_debut' => '10:00', 'heure_fin' => '12:00']]]])->assertSessionHas('error');

        // Application : les modules de la cohorte comme options, les cours avec leur libellé.
        $token = $this->adminComplet($this->ecole)->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $r = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/v1/timetable?id_classe={$this->classe->id_classe}&id_annee={$this->annee}")->assertOk();
        $options = collect($r->json('lignes_classe'))->pluck('id_matiere')->all();
        $this->assertContains('M'.$this->m1->id_module, $options);
        $this->assertSame($this->formateur, collect($r->json('lignes_classe'))->firstWhere('id_matiere', 'M'.$this->m1->id_module)['id_enseignants']);
        $this->assertStringContainsString('Module test 1', $r->json('timetable.Lundi.0.matiere.nom_matiere'));
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/timetable', $cours + ['id_matiere' => 'M'.$this->m3->id_module, 'jour' => 'Jeudi'])->assertCreated();
    }

    public function test_formateur_voit_sa_cohorte_dans_l_emploi_du_temps(): void
    {
        $user = \App\Models\User::withoutGlobalScopes()->where('idEcole', $this->ecole)->where('droit', 'Enseignant')
            ->where('statut', 1)->whereNotNull('id_enseignant')->firstOrFail();
        AffectationModule::where('id_classe', $this->classe->id_classe)->update(['id_enseignant' => $user->id_enseignant]);
        $token = $user->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $r = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/v1/timetable?id_classe={$this->classe->id_classe}&id_annee={$this->annee}")->assertOk();
        $this->assertContains($this->classe->id_classe, collect($r->json('classes'))->pluck('id_classe')->all());
        // Il ne voit que ses modules.
        $this->assertSame(['M'.$this->m1->id_module], collect($r->json('lignes_classe'))->pluck('id_matiere')->all());
    }
}
