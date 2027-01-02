<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Date d'inscription changée pour toute une classe, ou pour les élèves cochés. */
class DateInscriptionClasseTest extends IntegrationTestCase
{
    public function test_date_de_toute_la_classe_puis_des_coches(): void
    {
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $ecole = (int) User::withoutGlobalScopes()->where('droit', 'Admin')->where('statut', 1)->whereNotNull('idEcole')->value('idEcole');
        if (!$ecole) {
            $this->markTestSkipped('Aucun Admin dans la base locale.');
        }
        $annee = (int) \App\Support\AnneeAffichee::id($ecole);
        $classe = (int) DB::table('classe')->insertGetId(['nom_classe' => 'ZT DATE', 'ordreEnseignement' => 'fondamentale2', 'idEcole' => $ecole]);
        $ids = [];
        foreach (['A', 'B', 'C'] as $p) {
            $ids[$p] = (int) DB::table('eleve')->insertGetId(['prenom_eleve' => $p, 'nom_eleve' => 'ZTDATE', 'genre_eleve' => 'Masculin', 'date_naissance' => '2012-01-01',
                'lieu_naiss' => 'X', 'id_classe' => $classe, 'id_annee' => $annee, 'id_ecole' => $ecole, 'date_inscription' => '2027-01-02', 'image' => '',
                'cas_social' => 'Normal', 'etat_dossier' => 0, 'matricule' => 'ZTDATE'.$p]);
            DB::table('ligne_inscription')->insert(['id_eleve' => $ids[$p], 'id_classe' => $classe, 'id_annee' => $annee, 'id_planification' => null, 'date_inscription' => '2027-01-02']);
        }
        $this->actingAs($this->adminComplet($ecole))->withSession(['idEcole' => $ecole]);
        $q = ['id_classe' => $classe, 'id_annee' => $annee];

        $this->get(route('eleves.index', $q))->assertOk()->assertSee('modal-date-inscription', false);
        $this->post(route('eleves.date-inscription'), $q + ['date_inscription' => '2026-10-01'])
            ->assertRedirect(route('eleves.index', $q))->assertSessionHas('success');
        $this->assertSame(3, DB::table('eleve')->where('id_classe', $classe)->where('date_inscription', '2026-10-01')->count());
        $this->assertSame(3, DB::table('ligne_inscription')->whereIn('id_eleve', $ids)->where('date_inscription', '2026-10-01')->count());

        $this->post(route('eleves.date-inscription'), $q + ['date_inscription' => '2026-11-15', 'eleves' => $ids['B'].',999999999']);
        $this->assertSame('2026-11-15', (string) DB::table('eleve')->where('id_eleve', $ids['B'])->value('date_inscription'));
        $this->assertSame('2026-10-01', (string) DB::table('eleve')->where('id_eleve', $ids['A'])->value('date_inscription'));

        // Classe d'une autre école refusée ; date invalide refusée.
        $autre = (int) DB::table('classe')->insertGetId(['nom_classe' => 'ZT X', 'ordreEnseignement' => 'fondamentale2', 'idEcole' => $ecole + 100000]);
        $this->post(route('eleves.date-inscription'), ['id_classe' => $autre, 'id_annee' => $annee, 'date_inscription' => '2026-10-01'])->assertNotFound();
        $this->post(route('eleves.date-inscription'), $q + ['date_inscription' => '01/10/2026'])->assertSessionHasErrors('date_inscription');
    }
}
