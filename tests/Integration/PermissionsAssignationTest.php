<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Assigner des permissions : chacun ne voit et ne donne que les permissions qu'il a lui-même. */
class PermissionsAssignationTest extends IntegrationTestCase
{
    public function test_on_ne_donne_que_ce_qu_on_a(): void
    {
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $ecole = (int) User::withoutGlobalScopes()->where('droit', 'Admin')->where('statut', 1)->whereNotNull('idEcole')->value('idEcole');
        if (!$ecole) {
            $this->markTestSkipped('Aucun Admin dans la base locale.');
        }
        $id = fn (string $nom) => (int) DB::table('permissions')->where('name', $nom)->value('id');
        foreach (['paiements_faire', 'evaluation_modification', 'decaissements_creation', 'eleves_apercu'] as $nom) {
            if (!$id($nom)) {
                $this->markTestSkipped("Permission « $nom » absente de la base locale.");
            }
        }

        // Un administrateur qui n'a que deux permissions.
        $admin = $this->compte('Admin', $ecole);
        DB::table('user_permission')->where('user_id', $admin->idUtilisateur)->delete();
        foreach (['paiements_faire', 'eleves_apercu'] as $nom) {
            DB::table('user_permission')->insert(['user_id' => $admin->idUtilisateur, 'permission_id' => $id($nom)]);
        }
        // Une personne qui a déjà une permission que l'administrateur n'a pas.
        $cible = User::withoutGlobalScopes()->create(['nomPrenom' => 'Fictif ZT', 'email' => 'fictif.perm'.rand(1000, 9999).'@charge.kalannet.test',
            'pwd' => bcrypt('x'), 'droit' => 'Gestionnaire', 'idEcole' => $ecole, 'statut' => 1, 'doit_changer_mdp' => 0]);
        DB::table('user_permission')->insert(['user_id' => $cible->idUtilisateur, 'permission_id' => $id('decaissements_creation')]);

        $this->actingAs(User::withoutGlobalScopes()->find($admin->idUtilisateur))->withSession(['idEcole' => $ecole]);
        $page = $this->get(route('configuration.utilisateurs.permissions.assigner', ['user_id' => $cible->idUtilisateur]))->assertOk()->getContent();
        $case = fn (string $nom) => 'name="permissions[]" value="'.$id($nom).'"';
        $this->assertStringContainsString($case('paiements_faire'), $page);
        $this->assertStringNotContainsString($case('evaluation_modification'), $page, 'une permission que l\'administrateur n\'a pas ne lui est pas proposée');
        $this->assertStringNotContainsString($case('decaissements_creation'), $page);

        // Une permission glissée à la main est ignorée ; celle que l'administrateur ne voit pas reste à la personne.
        $this->put(route('configuration.utilisateurs.permissions.update', $cible->idUtilisateur), ['permissions' => [$id('paiements_faire'), $id('evaluation_modification')]])
            ->assertRedirect();
        $finales = DB::table('user_permission')->where('user_id', $cible->idUtilisateur)->pluck('permission_id')->map(fn ($p) => (int) $p)->sort()->values()->all();
        $attendues = collect([$id('paiements_faire'), $id('decaissements_creation')])->sort()->values()->all();
        $this->assertSame($attendues, $finales);
    }
}
