<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/** Audit 2026-10 : effectifs par classe du tableau de bord (requête groupée) = comptages directs. */
class TableauDeBordTest extends IntegrationTestCase
{
    public function test_effectifs_par_classe(): void
    {
        $admin = $this->adminComplet(1);
        $donnees = $this->withToken($admin->createToken('test')->plainTextToken)->getJson('/api/v1/dashboard')->assertOk()->json();
        $annee = $donnees['anneeEnCours']['id_anneeScolaire'] ?? null;

        foreach ($donnees['classesData'] as $ligne) {
            $classe = DB::table('classe')->where('idEcole', 1)->where('nom_classe', $ligne['nom'])->value('id_classe');
            $eleves = DB::table('eleve')->where('id_classe', $classe)->where('id_ecole', 1)->where('etat_dossier', 0)->when($annee, fn ($q) => $q->where('id_annee', $annee));
            $this->assertSame((clone $eleves)->count(), $ligne['total'], $ligne['nom'].' : total');
            $this->assertSame((clone $eleves)->whereIn('genre_eleve', ['Féminin', 'Feminin', 'F', 'Fille', 'Femme'])->count(), $ligne['filles'], $ligne['nom'].' : filles');
            $this->assertSame((clone $eleves)->whereIn('genre_eleve', ['Masculin', 'M', 'Garçon', 'Garcon', 'Homme', 'H'])->count(), $ligne['garcons'], $ligne['nom'].' : garçons');
        }
    }

    /** Vue globale des écoles sur mobile : jamais plus de 15 écoles d'un coup, recherche et accès réservé au SupAdmin. */
    public function test_superadmin_mobile_recoit_les_ecoles_page_par_page(): void
    {
        $sup = \App\Models\User::where('droit', 'SupAdmin')->first();
        if (!$sup) {
            $this->markTestSkipped('Aucun compte SupAdmin en local.');
        }
        $jeton = $sup->createToken('test')->plainTextToken;

        // Tableau de bord : la première page seulement, en liste (aussi pour les anciennes versions de l'application).
        $donnees = $this->withToken($jeton)->getJson('/api/v1/dashboard')->assertOk()->json();
        $this->assertTrue(array_is_list($donnees['subscriptionOverview']));
        $this->assertLessThanOrEqual(15, count($donnees['subscriptionOverview']));
        $this->assertSame($donnees['totalEcoles'], $donnees['ecolesPage']['total']);

        // Pages suivantes et recherche.
        $page = $this->withToken($jeton)->getJson('/api/v1/dashboard/ecoles?page=1')->assertOk()->json();
        $this->assertTrue(array_is_list($page['data']));
        $this->assertLessThanOrEqual(15, count($page['data']));
        $this->assertSame($donnees['totalEcoles'], $page['total']);
        if ($page['data'] !== []) {
            $nom = $page['data'][0]['ecole']['nomEcole'];
            $trouve = $this->withToken($jeton)->getJson('/api/v1/dashboard/ecoles?q='.urlencode($nom))->assertOk()->json();
            $this->assertContains($nom, array_column(array_column($trouve['data'], 'ecole'), 'nomEcole'));
            $this->assertSame(['idEcole', 'nomEcole'], array_keys($trouve['data'][0]['ecole']));
        }
        $this->withToken($jeton)->getJson('/api/v1/dashboard/ecoles?etat=nimporte')->assertStatus(422);

        // Un Admin d'école n'y a pas accès.
        $admin = \App\Models\User::where('droit', 'Admin')->firstOrFail();
        $this->app['auth']->forgetGuards();
        $this->withToken($admin->createToken('test')->plainTextToken)->getJson('/api/v1/dashboard/ecoles')->assertForbidden();
    }
}
