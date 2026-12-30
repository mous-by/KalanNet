<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Models\LmdEcue;
use App\Models\LmdParcours;
use App\Models\LmdUe;
use App\Support\Universite\ReglesLmd;
use Illuminate\Support\Facades\DB;

/** Enseignement supérieur (LMD, licence), lot 1 : parcours, maquette S1 à S6, règles de calcul et classes L1 à L3. */
class UniversiteOffreFormationTest extends IntegrationTestCase
{
    private int $ecole;

    protected function setUp(): void
    {
        parent::setUp();
        $ids = DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->orderBy('idEcole')->limit(300)->pluck('idEcole');
        foreach ($ids as $id) {
            if (!\App\Support\SubscriptionGate::isBlocked((int) $id)) {
                $this->ecole = (int) $id;
                break;
            }
        }
        if (!isset($this->ecole)) {
            $this->markTestSkipped('Aucune école avec Admin et abonnement en cours.');
        }
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['enseignement_superieur' => true, 'statut' => 'prive', 'lmd_regles' => null]);
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
    }

    public function test_une_ecole_non_ouverte_ne_voit_rien(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['enseignement_superieur' => false]);
        $this->get('/configuration/universite')->assertNotFound();
        $this->get('/configuration')->assertDontSee('Offre de formation (LMD)');
    }

    public function test_parcours_maquette_et_credits(): void
    {
        $this->get('/configuration/universite')->assertOk()->assertSee('Aucun parcours');

        $this->post(route('configuration.universite.parcours.store'), ['code' => 'ztinfo', 'nom' => 'ZTEST Informatique de gestion', 'domaine' => 'Sciences et technologies', 'mention' => 'Informatique', 'actif' => 1])
            ->assertSessionHasNoErrors();
        $parcours = LmdParcours::where('code', 'ZTINFO')->firstOrFail();
        $this->post(route('configuration.universite.parcours.store'), ['code' => 'ZTINFO', 'nom' => 'Doublon'])->assertSessionHasErrors('code');

        $this->post(route('configuration.universite.ue.store', $parcours->id_parcours), ['semestre' => 1, 'code' => 'uef1.1', 'intitule' => 'Algorithmique', 'nature' => 'fondamentale'])
            ->assertSessionHasNoErrors();
        $this->post(route('configuration.universite.ue.store', $parcours->id_parcours), ['semestre' => 1, 'code' => 'UEF1.1', 'intitule' => 'Doublon', 'nature' => 'fondamentale'])
            ->assertSessionHasErrors('code');
        $this->post(route('configuration.universite.ue.store', $parcours->id_parcours), ['semestre' => 7, 'code' => 'UEM', 'intitule' => 'Master', 'nature' => 'fondamentale'])
            ->assertSessionHasErrors('semestre');   // licence seulement : S1 à S6
        $this->post(route('configuration.universite.ue.store', $parcours->id_parcours), ['semestre' => 2, 'code' => 'PT', 'intitule' => 'Projet tutoré', 'nature' => 'methodologique', 'non_compensable' => 1])
            ->assertSessionHasNoErrors();

        $ue = LmdUe::where('code', 'UEF1.1')->firstOrFail();
        $this->assertSame(1, $ue->semestre);
        $this->assertTrue(LmdUe::where('code', 'PT')->value('non_compensable'));
        $this->post(route('configuration.universite.ecue.store', $ue->id_ue), ['intitule' => 'Algorithmique 1', 'credits' => 4, 'cm' => 20, 'td' => 15, 'tp' => 10])->assertSessionHasNoErrors();
        $this->post(route('configuration.universite.ecue.store', $ue->id_ue), ['intitule' => 'Programmation C', 'credits' => 2, 'coefficient' => 3])->assertSessionHasNoErrors();
        $this->post(route('configuration.universite.ecue.store', $ue->id_ue), ['intitule' => 'Sans crédits'])->assertSessionHasErrors('credits');

        $ue->load('ecues');
        $this->assertSame(6, $ue->credits());
        $this->assertSame(4.0, $ue->ecues[0]->poids());   // coefficient vide : les crédits
        $this->assertSame(3.0, $ue->ecues[1]->poids());
        $this->assertSame(45, $ue->ecues[0]->volume());

        $this->get(route('configuration.universite.maquette', $parcours->id_parcours))->assertOk()
            ->assertSee('Algorithmique 1')->assertSee('Projet tutoré')->assertSee('Non compensable')
            ->assertSee('6 / 30 crédits', false);
        $this->get('/configuration/universite')->assertOk()->assertSee('ZTEST Informatique de gestion')->assertSee('6 / 180');

        // Suppression d'une UE : ses éléments partent avec elle.
        $this->delete(route('configuration.universite.ue.destroy', $ue->id_ue))->assertSessionHasNoErrors();
        $this->assertSame(0, LmdEcue::where('id_ue', $ue->id_ue)->count());
    }

    public function test_classes_de_licence_et_ecrans_classiques(): void
    {
        $parcours = LmdParcours::create(['id_ecole' => $this->ecole, 'code' => 'ZTGC', 'nom' => 'ZTEST Gestion comptable']);
        $this->post(route('configuration.universite.classes.store'), ['id_lmd_parcours' => $parcours->id_parcours, 'niveau_lmd' => 1])->assertSessionHasNoErrors();
        $this->post(route('configuration.universite.classes.store'), ['id_lmd_parcours' => $parcours->id_parcours, 'niveau_lmd' => 1])->assertSessionHasErrors('groupe');
        $this->post(route('configuration.universite.classes.store'), ['id_lmd_parcours' => $parcours->id_parcours, 'niveau_lmd' => 1, 'groupe' => 'g2'])->assertSessionHasNoErrors();
        $this->post(route('configuration.universite.classes.store'), ['id_lmd_parcours' => $parcours->id_parcours, 'niveau_lmd' => 4])->assertSessionHasErrors('niveau_lmd');

        $classe = Classe::where('nom_classe', 'L1 ZTGC')->firstOrFail();
        $this->assertTrue($classe->estLmd());
        $this->assertSame(Classe::ORDRE_SUPERIEUR, $classe->ordreEnseignement);
        $this->assertTrue(Classe::where('nom_classe', 'L1 ZTGC G2')->exists());
        $this->assertFalse(Classe::avecNotes()->whereKey($classe->id_classe)->exists());   // pas de bulletin classique

        $this->get('/configuration/universite')->assertSee('L1 ZTGC')->assertSee('S1 et S2');
        $this->get(route('classes.edit', $classe->id_classe))->assertRedirect(route('configuration.universite').'#classes');
        $this->get(route('classes.show', $classe->id_classe))->assertRedirect(route('configuration.universite.maquette', $parcours->id_parcours));

        // Un parcours qui a des classes ne se supprime pas.
        $this->delete(route('configuration.universite.parcours.destroy', $parcours->id_parcours))->assertSessionHas('error');
        $this->assertTrue(LmdParcours::whereKey($parcours->id_parcours)->exists());
    }

    public function test_regles_de_calcul_par_ecole(): void
    {
        $ecole = fn () => \App\Models\Ecole::withoutGlobalScopes()->find($this->ecole);
        $this->assertSame(ReglesLmd::DEFAUT, ReglesLmd::lire($ecole()));
        $this->assertSame('(devoir × 1 + examen × 2) ÷ 3', ReglesLmd::formule(ReglesLmd::DEFAUT));

        $this->put(route('configuration.universite.regles'), [
            'poids_devoir' => 2, 'poids_examen' => 3, 'rattrapage' => 'remplace', 'seuil' => 10,
            'compensation_ue' => 1, 'compensation_semestres' => 0, 'credits_passage' => 48,
        ])->assertSessionHasNoErrors();
        $regles = ReglesLmd::lire($ecole());
        $this->assertSame(3.0, $regles['poids_examen']);
        $this->assertSame('remplace', $regles['rattrapage']);
        $this->assertFalse($regles['compensation_semestres']);
        $this->assertSame(48, $regles['credits_passage']);
        $this->get('/configuration/universite')->assertSee('(devoir × 2 + examen × 3) ÷ 5', false);

        $this->put(route('configuration.universite.regles'), ['poids_devoir' => 1, 'poids_examen' => 2, 'rattrapage' => 'tirage', 'seuil' => 10, 'credits_passage' => 70])
            ->assertSessionHasErrors(['rattrapage', 'credits_passage']);
    }

    public function test_seul_le_supadmin_ouvre_l_enseignement_superieur(): void
    {
        $sansDroit = new \App\Models\User(['droit' => 'Gestionnaire', 'idEcole' => $this->ecole]);
        $this->assertFalse(\App\Support\Universite\Acces::peutParametrer($sansDroit));
        $this->assertTrue(\App\Support\Universite\Acces::peutParametrer(auth()->user()));
        $this->assertStringContainsString('enseignement_superieur', file_get_contents(resource_path('views/configuration/partials/ecole-modal.blade.php')));
    }
}
