<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\Permission;
use Illuminate\Support\Facades\DB;

/**
 * Modifier un appel de présence : permission « controle_modification » (Admin par défaut, délégable) ;
 * toute la séance s'ouvre, seuls les statuts changés comptent, la conduite est recalculée.
 */
class ModificationAppelTest extends IntegrationTestCase
{
    private int $ecole;

    private array $lignes = [];

    private array $statuts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $classe = DB::table('classe as c')->join('eleve as e', 'e.id_classe', '=', 'c.id_classe')
            ->join('ligneclasse as l', 'l.id_classe', '=', 'c.id_classe')
            ->where('e.etat_dossier', 0)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('utilisateurs as u')->whereColumn('u.idEcole', 'c.idEcole')->where('u.droit', 'Admin')->where('u.statut', 1))
            ->whereRaw('(select count(*) from controle k where k.id_ecole = c.idEcole) >= 2')
            ->groupBy('c.id_classe', 'c.idEcole', 'e.id_annee', 'l.id_matiere')->havingRaw('count(distinct e.id_eleve) >= 2')
            ->first(['c.id_classe', 'c.idEcole', 'e.id_annee', 'l.id_matiere']);
        if (!$classe) {
            $this->markTestSkipped('Aucune classe avec élèves, matière et statuts de contrôle.');
        }
        $this->ecole = (int) $classe->idEcole;
        $this->statuts = DB::table('controle')->where('id_ecole', $this->ecole)->orderBy('id_controle')->limit(2)->pluck('id_controle')->map(fn ($v) => (int) $v)->all();
        $trimestre = (int) DB::table('trimestre')->value('id_trimestre');
        foreach (DB::table('eleve')->where('id_classe', $classe->id_classe)->where('id_annee', $classe->id_annee)->where('etat_dossier', 0)->limit(2)->pluck('id_eleve') as $eleve) {
            $this->lignes[] = DB::table('controle_eleve')->insertGetId([
                'id_eleve' => $eleve, 'id_classe' => $classe->id_classe, 'id_matiere' => $classe->id_matiere,
                'id_annee_scolaire' => $classe->id_annee, 'id_trimestre' => $trimestre, 'id_ecole' => $this->ecole,
                'date' => '2026-12-10', 'libelle' => 'Appel test modification', 'heure_debut' => '08:00', 'heure_fin' => '10:00',
                'notifier_parent' => 0, 'id_controle' => $this->statuts[0], 'date_enregistrement' => now(),
            ]);
        }
    }

    public function test_admin_modifie_les_statuts_de_la_seance(): void
    {
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
        $this->get(route('appels-epreuves.index', ['id_classe' => DB::table('controle_eleve')->where('id_controle_eleve', $this->lignes[0])->value('id_classe')]))
            ->assertOk()->assertSee(route('appels-epreuves.edit', $this->lignes[0]), false);
        $this->get(route('appels-epreuves.edit', $this->lignes[1]))->assertOk()
            ->assertSee('statuts['.$this->lignes[0].']', false)->assertSee('statuts['.$this->lignes[1].']', false);

        $this->put(route('appels-epreuves.update', $this->lignes[0]), [
            'date' => '2026-12-11', 'libelle' => 'Appel corrigé', 'heure_debut' => '08:00', 'heure_fin' => '09:30',
            'statuts' => [$this->lignes[0] => $this->statuts[0], $this->lignes[1] => $this->statuts[1]],
        ])->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, '1 statut(s) changé(s)'));

        $apres = DB::table('controle_eleve')->whereIn('id_controle_eleve', $this->lignes)->orderBy('id_controle_eleve')->get();
        $this->assertSame([$this->statuts[0], $this->statuts[1]], $apres->pluck('id_controle')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['Appel corrigé'], $apres->pluck('libelle')->unique()->values()->all());
        $this->assertSame('2026-12-11', substr((string) $apres[0]->date, 0, 10));
    }

    public function test_sans_la_permission_refuse_puis_delegue(): void
    {
        $gestionnaire = \App\Models\User::withoutGlobalScopes()->where('idEcole', $this->ecole)->where('droit', 'Gestionnaire')->where('statut', 1)->first()
            ?? $this->compte('enseignant');
        $ids = DB::table('permissions')->whereIn('name', ['controle_apercu', 'controle_creation'])->pluck('id');
        DB::table('user_permission')->where('user_id', $gestionnaire->idUtilisateur)->delete();
        DB::table('user_permission')->insert($ids->map(fn ($id) => ['user_id' => $gestionnaire->idUtilisateur, 'permission_id' => $id])->all());
        $this->actingAs($gestionnaire->fresh())->withSession(['idEcole' => $this->ecole]);
        $this->get(route('appels-epreuves.edit', $this->lignes[0]))->assertForbidden();
        $this->put(route('appels-epreuves.update', $this->lignes[0]), ['date' => '2026-12-10', 'libelle' => 'x', 'heure_debut' => '08:00', 'heure_fin' => '09:00', 'statuts' => []])->assertForbidden();

        if ($gestionnaire->droit === 'Gestionnaire') {
            // L'Admin lui délègue la permission.
            DB::table('user_permission')->insert(['user_id' => $gestionnaire->idUtilisateur, 'permission_id' => DB::table('permissions')->where('name', 'controle_modification')->value('id')]);
            $this->actingAs($gestionnaire->fresh())->withSession(['idEcole' => $this->ecole]);
            $this->get(route('appels-epreuves.edit', $this->lignes[0]))->assertOk();
        }
    }

    public function test_permission_visible_et_admin_seul_par_defaut(): void
    {
        $this->assertContains('controle_modification', Permission::catalogNames());
        $this->assertNotContains('controle_modification', Permission::SANS_EFFET);
        $controleur = app(\App\Http\Controllers\ConfigurationController::class);
        $noms = fn (string $droit) => (fn ($u) => $this->defaultPermissionNames($u, 0))->call($controleur, new \App\Models\User(['droit' => $droit]));
        $this->assertContains('controle_modification', array_map('strtolower', $noms('Admin')));
        $this->assertNotContains('controle_modification', array_map('strtolower', $noms('Gestionnaire')));
        $this->assertNotContains('controle_modification', array_map('strtolower', $noms('enseignant')));
    }
}
