<?php

namespace Tests\Integration;

use App\Support\Modulaire\Acces;
use Illuminate\Support\Facades\DB;

/** École entièrement modulaire : les menus de l'évaluation classique sont cachés (web, configuration, application). */
class MenusModulairesTest extends IntegrationTestCase
{
    use PreparationModulaire { setUp as setUpModulaire; }

    protected function setUp(): void
    {
        $this->setUpModulaire();
    }

    private function toutModulaire(): void
    {
        // Dans la transaction du test : toutes les classes de l'école passent en modulaire.
        DB::table('classe')->where('idEcole', $this->ecole)->update(['mode_evaluation' => 'modulaire']);
    }

    public function test_ecole_avec_classes_classiques_garde_ses_menus(): void
    {
        DB::table('classe')->insertGetId(['nom_classe' => 'ZTEST classique', 'idEcole' => $this->ecole, 'mode_evaluation' => 'classique']);
        $this->assertFalse(Acces::ecoleToutModulaire());
        $this->get('/modulaire/classes')->assertOk()
            ->assertSee(route('pedagogie.bulletins.classes'), false)
            ->assertSee(route('evaluations.index'), false);
    }

    public function test_ecole_tout_modulaire_cache_l_evaluation_classique(): void
    {
        $this->toutModulaire();
        $this->assertTrue(Acces::ecoleToutModulaire());

        $page = $this->get('/modulaire/classes')->assertOk();
        foreach (['pedagogie.bulletins.classes', 'evaluations.index', 'appels-epreuves.index', 'pedagogie.resultats-nationaux.index', 'programmes.index', 'enseignants.presences'] as $route) {
            $page->assertDontSee(route($route).'"', false);
        }
        // Pas de cahier de présence : les heures passent par l'émargement, qui reste.
        $page->assertSee(route('enseignants.emargements'), false);
        $this->get('/enseignants/presences')->assertRedirect();
        $this->getJson('/api/v1/presences')->assertForbidden();
        $this->assertSame(['emargement'], array_keys((fn () => $this->availableSources(auth()->user(), null, 'pay'))->call(app(\App\Http\Controllers\TeacherSalaryController::class))));

        // Ce qui sert toujours reste.
        $page->assertSee(route('modulaire.index'), false)->assertSee(route('classes.index'), false)->assertSee(route('pedagogie.timetable'), false);

        // Configuration : ni types de notes, ni classes officielles, ni statuts des contrôles.
        $this->get('/configuration/modulaire')->assertOk()
            ->assertDontSee(route('configuration.types-notes').'"', false)
            ->assertDontSee(route('configuration.status-controles').'"', false)
            ->assertSee('id="frais-correction"', false);

        // Application : le drapeau est transmis.
        $admin = $this->adminComplet($this->ecole);
        $token = $admin->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('user.ecole.modulaire_seul', true);
    }

    public function test_lien_vers_le_reglage_des_frais(): void
    {
        $this->get('/modulaire/frais-correction')->assertOk()->assertSee('Modifier le tarif')
            ->assertSee(route('configuration.modulaire').'#frais-correction', false);
    }

    public function test_documentation_modulaire(): void
    {
        $this->get('/documentation')->assertOk()->assertSee('Formation modulaire (ETP)')->assertSee('Frais de correction');
        $this->get('/documentation/download/pdf')->assertOk();

        // École non ouverte au modulaire : pas de section.
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['formation_modulaire' => false]);
        $this->app['request']->attributes->remove('modulaire_ecole_'.$this->ecole);
        $this->get('/documentation')->assertOk()->assertDontSee('Formation modulaire (ETP)');
    }
}
