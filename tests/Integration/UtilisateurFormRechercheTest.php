<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/** Formulaire « Ajouter un utilisateur » : les fiches enseignant / parent se cherchent à la frappe au lieu d'être toutes chargées. */
class UtilisateurFormRechercheTest extends IntegrationTestCase
{
    public function test_formulaire_leger_et_recherche_supadmin(): void
    {
        $this->actingAs($this->compte('SupAdmin'));
        $html = $this->get('/configuration/utilisateurs/create')->assertOk()->assertSee('js-recherche-personne', false)->getContent();
        $this->assertLessThan(3000, substr_count($html, '<option'));

        $enseignant = DB::table('enseignants')->where('is_deleted', 0)->whereRaw('CHAR_LENGTH(nom_prenom_enseignant) > 5')->first();
        if (!$enseignant) {
            $this->markTestSkipped('Aucun enseignant.');
        }
        $q = mb_substr($enseignant->nom_prenom_enseignant, 0, 5);
        $liste = $this->getJson('/configuration/utilisateurs/recherche-personnes?type=enseignant&idEcole='.$enseignant->id_ecole.'&q='.urlencode($q))
            ->assertOk()->json();
        $this->assertLessThanOrEqual(20, count($liste));
        $this->assertContains((int) $enseignant->id_enseignant, array_map('intval', array_column($liste, 'id')));

        $this->getJson('/configuration/utilisateurs/recherche-personnes?type=parent&q=a')->assertStatus(422);
    }

    public function test_admin_ne_trouve_que_son_ecole(): void
    {
        $admin = DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)
            ->whereIn('idEcole', DB::table('enseignants')->select('id_ecole'))->orderBy('idEcole')->get()
            ->first(fn ($u) => !\App\Support\SubscriptionGate::isBlocked((int) $u->idEcole));
        if (!$admin) {
            $this->markTestSkipped('Aucun Admin avec abonnement en cours.');
        }
        $this->actingAs($this->adminComplet((int) $admin->idEcole))->withSession(['idEcole' => (int) $admin->idEcole]);

        $this->get('/configuration/utilisateurs/create')->assertOk();
        $liste = $this->getJson('/configuration/utilisateurs/recherche-personnes?type=enseignant&q=a&q=ou')->assertOk()->json();
        $ecoles = DB::table('enseignants')->whereIn('id_enseignant', array_column($liste, 'id'))->distinct()->pluck('id_ecole')->all();
        $this->assertContainsOnly('int', array_map('intval', $ecoles));
        $this->assertTrue($ecoles === [] || array_map('intval', $ecoles) === [(int) $admin->idEcole]);
    }
    public function test_fiche_ancienne_sans_indicateur_de_suppression_est_trouvee(): void
    {
        $this->actingAs($this->compte('SupAdmin'));
        $ecole = (int) DB::table('enseignants')->whereNotNull('id_ecole')->value('id_ecole');
        $actif = DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => 'Zzfiche Ancienne Test', 'telephone_enseignant' => '', 'matricule' => 'ANC-T1', 'id_ecole' => $ecole, 'is_deleted' => null]);
        $supprime = DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => 'Zzfiche Supprimee Test', 'telephone_enseignant' => '', 'matricule' => 'ANC-T2', 'id_ecole' => $ecole, 'is_deleted' => 1]);

        $ids = array_map('intval', array_column($this->getJson('/configuration/utilisateurs/recherche-personnes?type=enseignant&q=Zzfiche&idEcole='.$ecole)->assertOk()->json(), 'id'));
        $this->assertContains($actif, $ids);
        $this->assertNotContains($supprime, $ids);
    }
}
