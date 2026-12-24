<?php

namespace Tests\Integration;

use App\Models\AffectationModule;
use App\Models\Classe;
use App\Models\User;
use App\Support\ProfilEcole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Chaque école ne voit que ce qui la concerne : écrans cachés ET routes refusées (web et API) pour une école
 * entièrement modulaire et pour une École de Santé ; le SupAdmin voit tout.
 */
class ProfilEcoleTest extends IntegrationTestCase
{
    use PreparationModulaire { setUp as setUpModulaire; }

    protected function setUp(): void
    {
        $this->setUpModulaire();
    }

    private function toutModulaire(): void
    {
        DB::table('classe')->where('idEcole', $this->ecole)->update(['mode_evaluation' => 'modulaire']);
    }

    private function oublierProfil(): void
    {
        foreach (['profil_ecole_', 'modulaire_seul_', 'modulaire_ecole_'] as $cle) {
            $this->app['request']->attributes->remove($cle.$this->ecole);
        }
    }

    public function test_ecole_modulaire_routes_refusees_web_et_api(): void
    {
        $this->toutModulaire();

        foreach (['/evaluations', '/pedagogie/bulletins', '/appels-epreuves', '/pedagogie/resultats-nationaux', '/programmes', '/pedagogie/matieres', '/configuration/types-notes', '/evaluations-communes'] as $url) {
            $this->get($url)->assertRedirect(route('dashboard'))->assertSessionHasErrors('profil');
        }
        $this->get('/dashboard')->assertOk();

        // Créer une classe classique : renvoyé vers les cohortes, rien n'est créé.
        $this->get('/classes/create')->assertRedirect(route('configuration.modulaire').'#cohortes');
        $avant = DB::table('classe')->where('idEcole', $this->ecole)->count();
        $this->post('/classes', ['nom_classe' => 'ZTEST classique'])->assertRedirect(route('configuration.modulaire').'#cohortes');
        $this->assertSame($avant, DB::table('classe')->where('idEcole', $this->ecole)->count());
        // L'aperçu d'une cohorte ouvre son écran modulaire.
        $this->get("/classes/{$this->classe->id_classe}")->assertRedirect(route('modulaire.classe', $this->classe->id_classe));
        $this->get('/classes')->assertOk()->assertSee('Ajouter une cohorte')->assertDontSee(route('classes.create').'"', false);

        // API (application mobile) : même verrou, en JSON.
        $admin = $this->adminComplet($this->ecole);
        $token = $admin->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $api = $this->withHeader('Authorization', "Bearer {$token}");
        $api->getJson('/api/v1/bulletins/classes')->assertForbidden()->assertJsonPath('code', 'fonction_sans_objet');
        $api->getJson('/api/v1/evaluations')->assertForbidden();
        $api->getJson('/api/v1/matieres')->assertForbidden();
        $sansObjet = $api->getJson('/api/v1/auth/me')->assertOk()->json('user.ecole.fonctions_sans_objet');
        $this->assertContains('bulletins', $sansObjet);
        $this->assertContains('evaluations', $sansObjet);
    }

    public function test_ecole_avec_classes_classiques_garde_tout(): void
    {
        DB::table('classe')->insert(['nom_classe' => 'ZTEST classique', 'idEcole' => $this->ecole, 'mode_evaluation' => 'classique']);
        $this->assertNotContains('evaluations', ProfilEcole::exclusions());
        // Pages légères (la liste des évaluations est très lente sur la base de charge locale).
        $this->get('/pedagogie/matieres')->assertOk();
        $this->get('/configuration/types-notes')->assertOk();
    }

    public function test_ecole_de_sante(): void
    {
        DB::table('classe')->insert(['nom_classe' => 'ZTEST Infirmier 1', 'idEcole' => $this->ecole, 'mode_evaluation' => 'classique']);
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['typeEcole' => 'École de Santé', 'formation_modulaire' => false]);
        $this->oublierProfil();

        $this->assertEqualsCanonicalizing(['resultats_nationaux', 'evaluations_communes', 'programmes', 'classes_officielles'], ProfilEcole::exclusions());
        $this->get('/pedagogie/resultats-nationaux')->assertRedirect(route('dashboard'))->assertSessionHasErrors('profil');
        $this->get('/programmes')->assertRedirect(route('dashboard'));
        // Notes, bulletins et matières restent (filière / année).
        $this->assertFalse(ProfilEcole::exclut('evaluations'));
        $this->assertFalse(ProfilEcole::exclut('bulletins'));
        $this->get('/pedagogie/matieres')->assertOk();
        $this->get('/dashboard')->assertOk()->assertDontSee(route('pedagogie.resultats-nationaux.index').'"', false)
            ->assertSee(route('pedagogie.bulletins.classes'), false);
    }

    public function test_le_supadmin_voit_tout(): void
    {
        $this->toutModulaire();
        $sup = $this->compte('SupAdmin');
        $this->actingAs($sup)->withSession(['idEcole' => $this->ecole]);
        $this->assertSame([], ProfilEcole::exclusions($sup));
        $this->get('/configuration/types-notes')->assertOk();
    }

    public function test_tableaux_de_bord_modulaires(): void
    {
        $this->toutModulaire();
        $this->saisir($this->m1, 1, ['Awa' => 70, 'Bakary' => 40])->assertRedirect();
        $this->post($this->url($this->m1, 'arreter'))->assertRedirect();

        $this->get('/dashboard')->assertOk()->assertSee('Avancement des cohortes')->assertSee('Modules validés')
            ->assertSee('TBT TST 2025')->assertDontSee('Progression des enseignants par matière');

        // Enseignant formateur : « Mes modules », pas d'évaluations ni de programmes.
        $enseignant = User::withoutGlobalScopes()->where('idEcole', $this->ecole)->where('droit', 'Enseignant')
            ->where('statut', 1)->whereNotNull('id_enseignant')->first();
        AffectationModule::create(['id_ecole' => $this->ecole, 'id_classe' => $this->classe->id_classe, 'id_module' => $this->m2->id_module, 'id_enseignant' => $enseignant->id_enseignant]);
        DB::table('user_permission')->where('user_id', $enseignant->idUtilisateur)->delete();
        DB::table('user_permission')->insert(DB::table('permissions')->whereIn('name', ['modulaire_notes_saisie', 'evaluation_apercu', 'programmes_apercu'])->pluck('id')
            ->map(fn ($id) => ['user_id' => $enseignant->idUtilisateur, 'permission_id' => $id])->all());
        $this->actingAs($enseignant->fresh())->withSession(['idEcole' => $this->ecole]);
        $this->get('/dashboard')->assertOk()->assertSee('Mes modules')->assertSee('Module test 2')
            ->assertDontSee(route('evaluations.index').'"', false)->assertDontSee(route('programmes.index').'"', false);
    }

    public function test_reinscription_d_une_cohorte(): void
    {
        $this->toutModulaire();
        $annees = DB::table('anneescolaire')->where('id_ecole', $this->ecole)->orderBy('date_debut')->pluck('id_anneeScolaire');
        $source = (int) DB::table('eleve')->where('id_eleve', $this->eleves['Awa'])->value('id_annee');
        $cible = $annees->first(fn ($id) => DB::table('anneescolaire')->where('id_anneeScolaire', $id)->value('date_debut')
            > DB::table('anneescolaire')->where('id_anneeScolaire', $source)->value('date_debut'));
        if (!$cible) {
            // Année suivante créée dans la transaction du test.
            $debut = \Carbon\Carbon::parse(DB::table('anneescolaire')->where('id_anneeScolaire', $source)->value('date_debut') ?? now())->addYear();
            $cible = DB::table('anneescolaire')->insertGetId(['annee' => $debut->year.'-'.($debut->year + 1), 'date_debut' => $debut->toDateString(),
                'date_fin' => $debut->copy()->addMonths(9)->toDateString(), 'id_ecole' => $this->ecole]);
        }

        $request = Request::create('/', 'POST', ['source_classe_id' => $this->classe->id_classe, 'source_annee_id' => $source, 'target_annee_id' => $cible]);
        $controleur = app(\App\Http\Controllers\InscriptionController::class);
        $methode = new \ReflectionMethod($controleur, 'buildReinscriptionPreview');
        $apercu = $methode->invoke($controleur, $request, Classe::where('idEcole', $this->ecole)->get());

        $ligne = collect($apercu['rows'] ?? $apercu['lignes'] ?? [])->first(fn ($r) => (int) $r['eleve']->id_eleve === $this->eleves['Awa']);
        $this->assertNotNull($ligne);
        $this->assertSame('passant', $ligne['decision_proposee']);
        $this->assertNull($ligne['moyenne']);
        $this->assertSame((int) $this->classe->id_classe, (int) $ligne['classe_cible_id']);
    }
}
