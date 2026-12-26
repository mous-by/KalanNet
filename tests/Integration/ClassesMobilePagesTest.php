<?php

namespace Tests\Integration;

use App\Http\Middleware\Api\EnsureActiveSubscriptionApi;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Écran Classes de l'application : 20 classes par page, recherche, filtre par ordre et cloisonnement par école. */
class ClassesMobilePagesTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(EnsureActiveSubscriptionApi::class);
    }

    public function test_admin_voit_ses_classes_page_par_page(): void
    {
        $idEcole = (int) DB::table('classe')->select('idEcole')->groupBy('idEcole')->havingRaw('count(*) > 20')->value('idEcole');
        if (!$idEcole) {
            $this->markTestSkipped('Aucune école de plus de 20 classes en local.');
        }
        $admin = $this->adminComplet($idEcole);
        $jeton = $admin->createToken('test')->plainTextToken;
        $total = DB::table('classe')->where('idEcole', $idEcole)->count();

        $page = $this->withToken($jeton)->getJson('/api/v1/classes?page=1')->assertOk()->json();
        $this->assertCount(20, $page['data']);
        $this->assertSame($total, $page['total']);
        $this->assertSame((int) ceil($total / 20), $page['derniere']);
        $this->assertSame([$idEcole], array_values(array_unique(array_column($page['data'], 'idEcole'))));

        $nom = $page['data'][0]['nom_classe'];
        $trouve = $this->withToken($jeton)->getJson('/api/v1/classes?page=1&q='.urlencode($nom))->assertOk()->json();
        $this->assertContains($nom, array_column($trouve['data'], 'nom_classe'));

        if ($page['ordres'] !== []) {
            $ordre = $page['ordres'][0];
            $filtre = $this->withToken($jeton)->getJson('/api/v1/classes?page=1&ordre='.urlencode($ordre))->assertOk()->json();
            $this->assertSame([$ordre], array_values(array_unique(array_column($filtre['data'], 'ordreEnseignement'))));
        }

        // Application d'avant la recherche : la liste complète de l'école, comme avant.
        $this->assertCount($total, $this->withToken($jeton)->getJson('/api/v1/classes')->assertOk()->json('data'));
    }

    public function test_superadmin_ne_recoit_jamais_toutes_les_classes(): void
    {
        $sup = User::where('droit', 'SupAdmin')->first();
        if (!$sup) {
            $this->markTestSkipped('Aucun compte SupAdmin en local.');
        }
        $jeton = $sup->createToken('test')->plainTextToken;

        $this->assertLessThanOrEqual(20, count($this->withToken($jeton)->getJson('/api/v1/classes')->assertOk()->json('data')));

        $page = $this->withToken($jeton)->getJson('/api/v1/classes?page=2')->assertOk()->json();
        $this->assertLessThanOrEqual(20, count($page['data']));
        $this->assertSame(DB::table('classe')->count(), $page['total']);

        // Recherche par nom d'école.
        $ecole = DB::table('ecole')->join('classe', 'classe.idEcole', '=', 'ecole.idEcole')->value('ecole.nomEcole');
        $trouve = $this->withToken($jeton)->getJson('/api/v1/classes?page=1&q='.urlencode($ecole))->assertOk()->json();
        $this->assertNotEmpty($trouve['data']);
        $this->assertSame(['idEcole', 'nomEcole'], array_keys($trouve['data'][0]['ecole']));
    }
}
