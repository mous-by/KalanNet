<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\Enseignant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Complexe scolaire : un gestionnaire ne voit que les enseignants de ses ordres (d'après leurs classes),
 * plus ceux qui n'ont encore aucune classe. L'admin voit tout.
 */
class EnseignantsParOrdreTest extends IntegrationTestCase
{
    private int $ecole;

    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $this->ecole = (int) DB::table('ecole')->join('classe', 'classe.idEcole', '=', 'ecole.idEcole')
            ->where('ecole.typeEcole', 'Complexe Scolaire')->whereIn('classe.ordreEnseignement', ['fondamentale1', 'fondamentale2'])
            ->groupBy('ecole.idEcole')->havingRaw('count(distinct classe.ordreEnseignement) = 2')->value('ecole.idEcole');
        if (!$this->ecole) {
            $this->markTestSkipped('Aucun complexe avec les deux ordres du fondamental.');
        }
        $classe = fn ($ordre) => (int) DB::table('classe')->where('idEcole', $this->ecole)->where('ordreEnseignement', $ordre)->value('id_classe');
        $matiere = (int) DB::table('matiere')->value('id_matiere');
        $annee = (int) DB::table('anneescolaire')->value('id_anneeScolaire');
        foreach (['F1', 'F2', 'DEUX', 'EDT2', 'LIBRE'] as $k) {
            $this->ids[$k] = (int) DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => "ZTEST Ordre {$k}", 'telephone_enseignant' => '7000'.rand(1000, 9999),
                'matricule' => "ZT-ORD-{$k}", 'id_ecole' => $this->ecole, 'is_deleted' => 0]);
        }
        $ligne = fn ($k, $c) => DB::table('ligneclasse')->insert(['id_matiere' => $matiere, 'id_classe' => $c, 'id_enseignants' => $this->ids[$k], 'coefficient' => 1]);
        $ligne('F1', $classe('fondamentale1'));
        $ligne('F2', $classe('fondamentale2'));
        $ligne('DEUX', $classe('fondamentale1'));
        $ligne('DEUX', $classe('fondamentale2'));
        DB::table('emploi_du_temps')->insert(['id_classe' => $classe('fondamentale2'), 'id_matiere' => $matiere, 'id_enseignant' => $this->ids['EDT2'],
            'id_annee_scolaire' => $annee, 'jour' => 'Lundi', 'heure_debut' => '08:00:00', 'heure_fin' => '09:00:00']);
    }

    private function gestionnaire(array $ordres): User
    {
        $user = User::withoutGlobalScopes()->create([
            'nomPrenom' => 'Gestionnaire Ordre Test', 'email' => 'gestionnaire.ordre'.rand(1000, 9999).'@charge.kalannet.test', 'pwd' => bcrypt('x'),
            'droit' => 'Gestionnaire', 'idEcole' => $this->ecole, 'statut' => 1, 'doit_changer_mdp' => 0,
        ]);
        $user->managed_orders = $ordres;
        $user->save();
        DB::table('user_permission')->insert(DB::table('permissions')->whereIn('name', ['enseignants_apercu'])->pluck('id')
            ->map(fn ($id) => ['user_id' => $user->idUtilisateur, 'permission_id' => $id])->all());

        return $user->fresh();
    }

    /** Enseignants de test visibles pour le compte connecté. */
    private function visibles(): array
    {
        $noms = array_flip($this->ids);

        return Enseignant::whereIn('id_enseignant', $this->ids)->orderBy('id_enseignant')->pluck('id_enseignant')
            ->map(fn ($id) => $noms[$id])->all();
    }

    public function test_gestionnaire_du_second_cycle(): void
    {
        $this->actingAs($this->gestionnaire(['fondamentale2']))->withSession(['idEcole' => $this->ecole]);
        $this->assertSame(['F2', 'DEUX', 'EDT2', 'LIBRE'], $this->visibles());

        $this->get('/enseignants?search=ZTEST+Ordre')->assertOk()->assertSee('ZTEST Ordre F2')->assertDontSee('ZTEST Ordre F1');
        $this->get('/enseignants/'.$this->ids['F1'])->assertNotFound();
        $this->get('/enseignants/'.$this->ids['F2'])->assertOk();
    }

    public function test_gestionnaire_du_premier_cycle(): void
    {
        $this->actingAs($this->gestionnaire(['fondamentale1']))->withSession(['idEcole' => $this->ecole]);
        $this->assertSame(['F1', 'DEUX', 'LIBRE'], $this->visibles());
    }

    public function test_admin_et_gestionnaire_des_deux_ordres_voient_tout(): void
    {
        $this->actingAs($this->gestionnaire(['fondamentale1', 'fondamentale2']))->withSession(['idEcole' => $this->ecole]);
        $this->assertSame(['F1', 'F2', 'DEUX', 'EDT2', 'LIBRE'], $this->visibles());

        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
        $this->assertSame(['F1', 'F2', 'DEUX', 'EDT2', 'LIBRE'], $this->visibles());
    }
}
