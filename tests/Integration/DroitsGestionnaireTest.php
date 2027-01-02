<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Un gestionnaire qui peut créer des comptes ouvre la page Utilisateurs et crée
 * un compte enseignant ; le tableau de bord ne montre que ce qu'il a le droit de voir.
 */
class DroitsGestionnaireTest extends IntegrationTestCase
{
    private function gestionnaire(int $ecole, array $permissions): User
    {
        $ordres = DB::table('classe')->where('idEcole', $ecole)->distinct()->pluck('ordreEnseignement')->filter()->values()->all();
        $compte = User::withoutGlobalScopes()->create(['nomPrenom' => 'Gestionnaire fictif', 'email' => 'gest.droits'.rand(10000, 99999).'@charge.kalannet.test',
            'pwd' => bcrypt('x'), 'droit' => 'Gestionnaire', 'idEcole' => $ecole, 'statut' => 1, 'doit_changer_mdp' => 0, 'managed_orders' => $ordres]);
        foreach ($permissions as $nom) {
            DB::table('user_permission')->insert(['user_id' => $compte->idUtilisateur, 'permission_id' => DB::table('permissions')->where('name', $nom)->value('id')]);
        }

        return User::withoutGlobalScopes()->find($compte->idUtilisateur);
    }

    public function test_creer_un_compte_enseignant_avec_la_seule_permission_de_creer(): void
    {
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $enseignant = DB::table('enseignants as e')
            ->join('ecole', 'ecole.idEcole', '=', 'e.id_ecole')
            ->whereNotExists(fn ($q) => $q->from('utilisateurs as u')->whereColumn('u.id_enseignant', 'e.id_enseignant'))
            ->where(fn ($r) => $r->where('e.is_deleted', 0)->orWhereNull('e.is_deleted'))
            ->whereRaw("LOWER(TRIM(COALESCE(ecole.typeEcole, ''))) <> 'complexe scolaire'")
            ->select('e.*')->first();
        if (!$enseignant) {
            $this->markTestSkipped('Aucun enseignant sans compte dans la base locale.');
        }
        $this->actingAs($this->gestionnaire((int) $enseignant->id_ecole, ['utilisateurs_creation']))->withSession(['idEcole' => (int) $enseignant->id_ecole]);

        $this->get('/configuration/utilisateurs')->assertOk()->assertSee(route('configuration.utilisateurs.create'), false);
        $this->get('/configuration')->assertRedirect(route('configuration.utilisateurs'));
        $this->get('/configuration/utilisateurs/create')->assertOk()->assertDontSee('id="type_3"', false);
        $this->post('/configuration/utilisateurs', ['type_utilisateur' => 0, 'id_enseignant' => $enseignant->id_enseignant])->assertRedirect();
        $this->assertTrue(DB::table('utilisateurs')->where('id_enseignant', $enseignant->id_enseignant)->where('droit', 'enseignant')->exists());
    }

    public function test_le_tableau_de_bord_ne_montre_que_ce_qu_on_a_le_droit_de_voir(): void
    {
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $ecole = (int) User::withoutGlobalScopes()->where('droit', 'Admin')->where('statut', 1)->whereNotNull('idEcole')->value('idEcole');
        if (!$ecole) {
            $this->markTestSkipped('Aucun Admin dans la base locale.');
        }

        $html = $this->actingAs($this->gestionnaire($ecole, []))->withSession(['idEcole' => $ecole])->get('/dashboard')->assertOk()->getContent();
        foreach (['Solde Caisse', 'Inscriptions Récentes', 'Effectifs par Classe', 'Total Élèves', 'Encaissé cette année', 'Actions Rapides'] as $bloc) {
            $this->assertStringNotContainsString($bloc, $html, "« $bloc » visible sans permission");
        }
        $this->assertStringContainsString('Aucun indicateur', $html);

        $html = $this->actingAs($this->gestionnaire($ecole, ['caisses_apercu']))->withSession(['idEcole' => $ecole])->get('/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('Solde Caisse', $html);
        $this->assertStringNotContainsString('Inscriptions Récentes', $html);
        $this->assertStringNotContainsString('Total Élèves', $html);
    }
}
