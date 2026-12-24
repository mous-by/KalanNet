<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Formation modulaire côté parents : résultats des sessions arrêtées, relevé, avis à l'arrêt. */
class ParentModulaireTest extends IntegrationTestCase
{
    use PreparationModulaire { setUp as setUpModulaire; }

    private User $parent;

    protected function setUp(): void
    {
        $this->setUpModulaire();
        $idParent = DB::table('parents')->insertGetId(['nom_prenom_parent' => 'ZTEST Parent', 'email_parent' => null,
            'telephone_parent' => '70 11 22 33', 'genre' => 'Masculin', 'idEcole' => $this->ecole, 'pwd' => 'x']);
        DB::table('ligneparents_eleves')->insert(['id_eleve' => $this->eleves['Awa'], 'id_parent' => $idParent, 'informer' => 'Oui', 'lien_parent' => 'Père']);
        $id = DB::table('utilisateurs')->insertGetId([
            'nomPrenom' => 'ZTEST Parent', 'email' => 'ztest.parent.'.uniqid().'@example.test', 'pwd' => bcrypt('x'), 'droit' => 'parent',
            'statut' => 1, 'idEcole' => $this->ecole, 'id_parent' => $idParent, 'doit_changer_mdp' => 0, 'bienvenue_vue_at' => now(),
        ]);
        $this->parent = User::withoutGlobalScopes()->find($id);
    }

    private function parentConnecte(): void
    {
        $this->actingAs($this->parent->fresh())->withSession(['idEcole' => $this->ecole]);
    }

    public function test_parent_voit_les_sessions_arretees_seulement(): void
    {
        // Session en cours de saisie : rien pour le parent.
        $this->saisir($this->m1, 1, ['Awa' => 45, 'Bakary' => 80])->assertRedirect();
        $this->parentConnecte();
        $this->get('/dashboard')->assertOk()->assertSee('Formation modulaire')->assertSee('Aucun module évalué')->assertDontSee('Module test 1');
        $this->get("/parent/modulaire/{$this->eleves['Awa']}/releve/notes")->assertNotFound();

        // Arrêt : le parent est avisé et voit le résultat.
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
        $this->post($this->url($this->m1, 'arreter'))->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, '1 parent(s) avisé(s)'));
        $avis = DB::table('app_notifications')->where('user_id', $this->parent->idUtilisateur)->where('type', 'modulaire')->first();
        $this->assertNotNull($avis);
        $this->assertStringContainsString('Awa', $avis->message);
        $this->assertStringContainsString('45/100', $avis->message);

        $this->parentConnecte();
        $this->get('/dashboard')->assertOk()->assertSee('Module test 1')->assertSee('Relevé de notes')->assertDontSee('Bakary');
        $this->get("/parent/modulaire/{$this->eleves['Awa']}/releve/notes")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/parent/modulaire/{$this->eleves['Awa']}/releve/competences")->assertOk();
        // Pas l'enfant d'un autre.
        $this->get("/parent/modulaire/{$this->eleves['Bakary']}/releve/notes")->assertNotFound();

        // Rattrapage ouvert mais pas encore arrêté : le parent garde le résultat de la session 1.
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
        $this->post($this->url($this->m1, 'session-suivante'))->assertRedirect();
        $this->saisir($this->m1, 2, ['Awa' => 75])->assertRedirect();
        $enfants = \App\Support\Modulaire\EspaceParent::resultats(collect([DB::table('eleve')->where('id_eleve', $this->eleves['Awa'])->first()]));
        $this->assertSame(45.0, (float) $enfants->first()['modules']->first()['note']);
        $this->assertSame('session', $enfants->first()['modules']->first()['observation']);
    }

    public function test_api_mobile(): void
    {
        $this->saisir($this->m1, 1, ['Awa' => 70])->assertRedirect();
        $this->post($this->url($this->m1, 'arreter'))->assertRedirect();

        $token = $this->parent->createToken('test')->plainTextToken;
        // Oublier l'Admin connecté par setUp : l'API doit authentifier le parent par son jeton.
        $this->app['auth']->forgetGuards();
        $r = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/dashboard')->assertOk();
        $enfant = collect($r->json('modulaire'))->firstWhere('id_eleve', $this->eleves['Awa']);
        $this->assertNotNull($enfant);
        $this->assertSame(1, $enfant['valides']);
        $this->assertSame("/parent/modulaire/{$this->eleves['Awa']}/releve/notes", $enfant['releve_notes']);
        $this->withHeader('Authorization', "Bearer {$token}")->get('/api/v1'.$enfant['releve_notes'])->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
