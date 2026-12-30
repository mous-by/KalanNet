<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Models\LmdEcue;
use App\Models\LmdNote;
use App\Models\LmdParcours;
use App\Models\LmdUe;
use App\Models\User;
use App\Support\Universite\ReglesLmd;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;

/** Licence côté parents : résultats après la délibération arrêtée seulement, relevés, avis, application. */
class UniversiteEspaceParentTest extends IntegrationTestCase
{
    private int $ecole;
    private int $annee;
    private Classe $classe;
    private User $parent;
    /** @var array<string, int> */
    private array $etudiants = [];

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
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['enseignement_superieur' => true,
            'lmd_regles' => json_encode(['credits_passage' => 6] + ReglesLmd::DEFAUT)]);
        Once::flush();
        $this->admin();

        $p = LmdParcours::create(['id_ecole' => $this->ecole, 'code' => 'ZTP', 'nom' => 'ZTEST Parents']);
        foreach ([1 => 'A', 2 => 'C'] as $s => $code) {
            $ue = LmdUe::create(['id_ecole' => $this->ecole, 'id_parcours' => $p->id_parcours, 'semestre' => $s, 'code' => $code,
                'intitule' => "ZTEST UE {$code}", 'nature' => 'fondamentale']);
            $ecues[$code] = LmdEcue::create(['id_ecole' => $this->ecole, 'id_ue' => $ue->id_ue, 'intitule' => "ZTEST {$code}1", 'credits' => 4]);
        }
        $this->classe = Classe::create(['idEcole' => $this->ecole, 'nom_classe' => 'L1 ZTP', 'ordreEnseignement' => Classe::ORDRE_SUPERIEUR,
            'mode_evaluation' => Classe::MODE_LMD, 'id_lmd_parcours' => $p->id_parcours, 'niveau_lmd' => 1]);
        $this->annee = (int) \App\Support\AnneeAffichee::id($this->ecole);
        foreach (['Awa' => 14, 'Bakary' => 8] as $prenom => $note) {
            $this->etudiants[$prenom] = DB::table('eleve')->insertGetId([
                'nom_eleve' => 'ZTEST', 'prenom_eleve' => $prenom, 'genre_eleve' => 'F', 'lieu_naiss' => 'Bamako', 'image' => '',
                'cas_social' => 0, 'date_inscription' => now()->toDateString(), 'id_classe' => $this->classe->id_classe,
                'id_annee' => $this->annee, 'id_ecole' => $this->ecole, 'matricule' => 'ZTP-'.$prenom,
            ]);
            foreach ($ecues as $e) {
                LmdNote::create(['id_ecole' => $this->ecole, 'id_classe' => $this->classe->id_classe, 'id_annee' => $this->annee,
                    'id_eleve' => $this->etudiants[$prenom], 'id_ecue' => $e->id_ecue, 'devoir' => $note, 'examen' => $note]);
            }
        }

        $idParent = DB::table('parents')->insertGetId(['nom_prenom_parent' => 'ZTEST Parent', 'email_parent' => null,
            'telephone_parent' => '70 11 22 34', 'genre' => 'Masculin', 'idEcole' => $this->ecole, 'pwd' => 'x']);
        DB::table('ligneparents_eleves')->insert(['id_eleve' => $this->etudiants['Awa'], 'id_parent' => $idParent, 'informer' => 'Oui', 'lien_parent' => 'Père']);
        $id = DB::table('utilisateurs')->insertGetId([
            'nomPrenom' => 'ZTEST Parent', 'email' => 'ztest.parent.'.uniqid().'@example.test', 'pwd' => bcrypt('x'), 'droit' => 'parent',
            'statut' => 1, 'idEcole' => $this->ecole, 'id_parent' => $idParent, 'doit_changer_mdp' => 0, 'bienvenue_vue_at' => now(),
        ]);
        $this->parent = User::withoutGlobalScopes()->find($id);
    }

    private function admin(): void
    {
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
    }

    private function parentConnecte(): void
    {
        Once::flush();
        $this->actingAs($this->parent->fresh())->withSession(['idEcole' => $this->ecole]);
    }

    private function arreter(): void
    {
        $this->admin();
        $this->post(route('universite.deliberation.arreter', ['id' => $this->classe->id_classe, 'annee' => $this->annee]))
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, '1 parent(s) avisé(s)'));
    }

    public function test_parent_voit_les_resultats_apres_la_deliberation_seulement(): void
    {
        $awa = $this->etudiants['Awa'];
        $this->parentConnecte();
        $this->get('/dashboard')->assertOk()->assertSee('Résultats de licence')->assertSee('publiés après la délibération')->assertDontSee('ZTEST UE A');
        $this->get("/parent/licence/{$awa}/releve/S1")->assertNotFound();

        $this->arreter();
        $avis = DB::table('app_notifications')->where('user_id', $this->parent->idUtilisateur)->where('type', 'universite')->first();
        $this->assertNotNull($avis);
        $this->assertStringContainsString('Awa', $avis->message);
        $this->assertStringContainsString('8/8 crédits', $avis->message);

        $this->parentConnecte();
        $page = $this->get('/dashboard')->assertOk()->assertSee('ZTEST UE A')->assertSee('ZTEST UE C')->assertSee('Relevé annuel')->getContent();
        $this->assertStringNotContainsString('Bakary', $page);
        $this->assertStringContainsString('14,00/20', $page);
        $this->get("/parent/licence/{$awa}/releve/S1")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/parent/licence/{$awa}/releve/annee")->assertOk();
        $this->get("/parent/licence/{$awa}/releve/S5")->assertNotFound();      // semestre hors de l'année
        $this->get("/parent/licence/{$this->etudiants['Bakary']}/releve/S1")->assertNotFound();   // pas son enfant

        // Délibération rouverte : plus rien de publié.
        $this->admin();
        $this->post(route('universite.deliberation.rouvrir', ['id' => $this->classe->id_classe, 'annee' => $this->annee]))->assertRedirect();
        $this->parentConnecte();
        $this->get('/dashboard')->assertOk()->assertDontSee('ZTEST UE A');
        $this->get("/parent/licence/{$awa}/releve/annee")->assertNotFound();
    }

    public function test_un_autre_compte_que_le_parent_n_a_pas_le_releve(): void
    {
        $this->arreter();
        $this->get("/parent/licence/{$this->etudiants['Awa']}/releve/S1")->assertForbidden();   // l'Admin n'est pas parent
    }

    public function test_tableau_de_bord_de_l_etablissement(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['typeEcole' => \App\Models\Ecole::TYPE_SUPERIEUR]);
        $this->admin();
        $this->get('/dashboard')->assertOk()->assertSee('Avancement de la licence')->assertSee('L1 ZTP')->assertSee('100%')->assertSee('En cours');

        $this->arreter();
        $l = \App\Support\Universite\TableauDeBord::licence($this->ecole, $this->annee);
        $ligne = $l['classes']->firstWhere('id', $this->classe->id_classe);
        $this->assertTrue($ligne['arretee']);
        $this->assertSame(1, $ligne['admis']);          // Awa admise, Bakary ajourné
        $this->assertSame(100.0, (float) $ligne['taux']);
        $this->get('/dashboard')->assertOk()->assertSee('Admis en licence')->assertSee('1/2 admis')->assertSee('Notes de licence');
    }

    public function test_api_mobile(): void
    {
        $this->arreter();
        $token = $this->parent->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $r = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/dashboard')->assertOk();
        $enfant = collect($r->json('licence'))->firstWhere('id_eleve', $this->etudiants['Awa']);
        $this->assertNotNull($enfant);
        $this->assertTrue($enfant['publie']);
        $this->assertSame('Admis(e)', $enfant['decision']);
        $this->assertSame(8, $enfant['credits_acquis']);
        $this->assertSame('ZTEST UE A', $enfant['semestres'][0]['ues'][0]['intitule']);
        $url = collect($enfant['releves'])->last()['url'];
        $this->assertSame("/parent/licence/{$this->etudiants['Awa']}/releve/annee", $url);
        $this->withHeader('Authorization', "Bearer {$token}")->get('/api/v1'.$url)->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
