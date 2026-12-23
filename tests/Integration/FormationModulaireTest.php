<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Models\CycleFormation;
use App\Models\Filiere;
use App\Models\ModuleFormation;
use App\Support\Modulaire\ExcelModules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Formation modulaire, lot 1 : réglage par école, cycles, filières, référentiel des modules, cohortes. */
class FormationModulaireTest extends IntegrationTestCase
{
    private int $ecole;

    /** Une école avec un Admin, des enseignants et un abonnement en cours (sinon tout renvoie vers /abonnements). */
    protected function setUp(): void
    {
        parent::setUp();
        $ids = DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->orderBy('idEcole')->limit(300)->pluck('idEcole');
        foreach ($ids as $id) {
            if (!\App\Support\SubscriptionGate::isBlocked((int) $id)
                && DB::table('utilisateurs')->where('idEcole', $id)->where('droit', 'Enseignant')->where('statut', 1)->exists()) {
                $this->ecole = (int) $id;

                return;
            }
        }
        $this->markTestSkipped('Aucune école avec Admin, enseignants et abonnement en cours.');
    }

    private function ouvrir(bool $modulaire = true): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['formation_modulaire' => $modulaire]);
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
    }

    private function cycleBt(): CycleFormation
    {
        $this->post('/configuration/modulaire/cycles/par-defaut')->assertRedirect();

        return CycleFormation::withoutGlobalScopes()->where('id_ecole', $this->ecole)->where('code', 'BT')->firstOrFail();
    }

    public function test_invisible_sans_le_reglage_de_l_ecole(): void
    {
        $this->ouvrir(false);
        $this->get('/configuration/modulaire')->assertNotFound();
        $this->get('/configuration/utilisateurs')->assertOk()->assertDontSee('Cycles, filières et modules');

        DB::table('ecole')->where('idEcole', $this->ecole)->update(['formation_modulaire' => true]);
        $this->get('/configuration/utilisateurs')->assertOk()->assertSee('Cycles, filières et modules');
        $this->get('/configuration/modulaire')->assertOk()->assertSee('Charger un référentiel de modules')->assertDontSee('IFP');
    }

    public function test_seul_le_supadmin_voit_la_case_dans_la_fiche_ecole(): void
    {
        $this->actingAs($this->compte('SupAdmin'));
        $this->get('/configuration/ecoles')->assertOk()->assertSee('name="formation_modulaire"', false);
    }

    public function test_cycles_par_defaut_et_durees(): void
    {
        $this->ouvrir();
        $bt = $this->cycleBt();
        $this->assertSame([4, 6], [$bt->duree_annees, $bt->duree_max_annees]);
        $cap = CycleFormation::withoutGlobalScopes()->where('id_ecole', $this->ecole)->where('code', 'CAP')->firstOrFail();
        $this->assertSame([2, 4], [$cap->duree_annees, $cap->duree_max_annees]);

        // Deux fois : pas de doublon.
        $this->post('/configuration/modulaire/cycles/par-defaut');
        $this->assertSame(2, CycleFormation::withoutGlobalScopes()->where('id_ecole', $this->ecole)->count());

        // Durée maximale inférieure à la durée normale : refusée.
        $this->put("/configuration/modulaire/cycles/{$bt->id_cycle}", ['code' => 'BT', 'nom' => 'BT', 'duree_annees' => 4, 'duree_max_annees' => 3])
            ->assertSessionHasErrors('duree_max_annees');
        $this->put("/configuration/modulaire/cycles/{$bt->id_cycle}", ['code' => 'bt', 'nom' => 'Brevet de technicien', 'duree_annees' => 4, 'duree_max_annees' => 7])
            ->assertSessionHasNoErrors();
        $this->assertSame(7, $bt->fresh()->duree_max_annees);
    }

    public function test_charger_le_referentiel_ifp_segou(): void
    {
        $this->ouvrir();
        $bt = $this->cycleBt();

        $this->post('/configuration/modulaire/referentiel', ['codes' => ['AA', 'MIA'], 'id_cycle' => $bt->id_cycle])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $aa = Filiere::withoutGlobalScopes()->where('id_ecole', $this->ecole)->where('code', 'AA')->firstOrFail();
        $mia = Filiere::withoutGlobalScopes()->where('id_ecole', $this->ecole)->where('code', 'MIA')->firstOrFail();
        $this->assertSame((int) $bt->id_cycle, (int) $aa->id_cycle);
        $this->assertSame(34, ModuleFormation::withoutGlobalScopes()->where('id_filiere', $aa->id_filiere)->count());
        $this->assertSame(36, ModuleFormation::withoutGlobalScopes()->where('id_filiere', $mia->id_filiere)->count());
        $this->assertSame(60.0, (float) ModuleFormation::withoutGlobalScopes()->where('id_filiere', $aa->id_filiere)->value('seuil'));

        // Recharger n'ajoute rien et ne touche pas aux modules modifiés.
        ModuleFormation::withoutGlobalScopes()->where('id_filiere', $aa->id_filiere)->where('numero', 1)->update(['intitule' => 'Modifié']);
        $this->post('/configuration/modulaire/referentiel', ['codes' => ['AA']])->assertSessionHas('success', fn ($m) => str_contains($m, '0 filière(s) créée(s), 0 module(s)'));
        $this->assertSame('Modifié', ModuleFormation::withoutGlobalScopes()->where('id_filiere', $aa->id_filiere)->where('numero', 1)->value('intitule'));

        // Page de chargement : aucun nom d'établissement ni anomalie de la liste reçue ; dans le référentiel
        // de la filière, l'école voit les trous et doublons de sa propre liste.
        $this->get('/configuration/modulaire')->assertOk()->assertSee('déjà présente')->assertDontSee('IFP')->assertDontSee('Numéros absents');
        $this->get("/configuration/modulaire/filieres/{$mia->id_filiere}")->assertOk()
            ->assertSee('Numéros absents de la liste : 3 à 7, 29, 35 à 37.', false)
            ->assertSee('Modules 33 et 34 : même intitulé.', false);

        // Filière inconnue refusée.
        $this->post('/configuration/modulaire/referentiel', ['codes' => ['XYZ']])->assertSessionHasErrors('codes.0');
    }

    public function test_modules_ajout_modification_suppression(): void
    {
        $this->ouvrir();
        $this->post('/configuration/modulaire/filieres', ['code' => 'el', 'nom_filiere' => 'Électricité'])->assertSessionHasNoErrors();
        $filiere = Filiere::withoutGlobalScopes()->where('id_ecole', $this->ecole)->where('code', 'EL')->firstOrFail();
        $this->post('/configuration/modulaire/filieres', ['code' => 'EL', 'nom_filiere' => 'Doublon'])->assertSessionHasErrors('code');

        $url = "/configuration/modulaire/filieres/{$filiere->id_filiere}/modules";
        $this->post($url, ['numero' => 1, 'intitule' => 'Câblage', 'rubrique' => 'particuliere', 'seuil' => 60, 'annee_formation' => 1])->assertSessionHasNoErrors();
        $this->post($url, ['numero' => 2, 'intitule' => 'Français', 'rubrique' => 'generale', 'seuil' => 50, 'enseignement_general' => 1])->assertSessionHasNoErrors();
        $this->post($url, ['numero' => 1, 'intitule' => 'Doublon', 'rubrique' => 'particuliere', 'seuil' => 60])->assertSessionHasErrors('numero');
        $this->post($url, ['numero' => 3, 'intitule' => 'X', 'rubrique' => 'inconnue', 'seuil' => 60])->assertSessionHasErrors('rubrique');

        $francais = ModuleFormation::withoutGlobalScopes()->where('id_filiere', $filiere->id_filiere)->where('numero', 2)->firstOrFail();
        $this->assertTrue($francais->enseignement_general);
        $this->assertFalse($francais->surReleveCompetences());
        $this->assertSame(1.5, $francais->coefficient());

        $this->put("/configuration/modulaire/modules/{$francais->id_module}", ['numero' => 2, 'intitule' => 'Français', 'rubrique' => 'transversale', 'seuil' => 55])->assertSessionHasNoErrors();
        $francais->refresh();
        $this->assertSame('transversale', $francais->rubrique);
        $this->assertFalse($francais->enseignement_general); // case décochée

        $this->get("/configuration/modulaire/filieres/{$filiere->id_filiere}")->assertOk()->assertSee('Câblage')->assertSee('Total des coefficients : <strong>4,5</strong>', false);

        $this->delete("/configuration/modulaire/modules/{$francais->id_module}")->assertSessionHas('success');
        $this->assertNull(ModuleFormation::withoutGlobalScopes()->find($francais->id_module));

        // Suppression de la filière : ses modules partent avec elle.
        $this->delete("/configuration/modulaire/filieres/{$filiere->id_filiere}")->assertRedirect('/configuration/modulaire');
        $this->assertSame(0, ModuleFormation::withoutGlobalScopes()->where('id_filiere', $filiere->id_filiere)->count());
    }

    public function test_import_excel_des_modules(): void
    {
        $this->ouvrir();
        $this->get('/configuration/modulaire/modules/modele')->assertOk()->assertDownload('modele_referentiel_modules.xlsx');

        $this->post('/configuration/modulaire/filieres', ['code' => 'EL', 'nom_filiere' => 'Électricité']);
        $filiere = Filiere::withoutGlobalScopes()->where('id_ecole', $this->ecole)->where('code', 'EL')->firstOrFail();
        ModuleFormation::create(['id_ecole' => $this->ecole, 'id_filiere' => $filiere->id_filiere, 'numero' => 1, 'intitule' => 'Ancien', 'rubrique' => 'particuliere', 'seuil' => 60]);
        $url = "/configuration/modulaire/filieres/{$filiere->id_filiere}/import";

        // Une ligne fausse : rien n'est importé.
        $this->post($url, ['fichier' => $this->fichier([
            [1, 'Câblage', 'Compétence particulière', 'Non', 1, 40, 60, 'Non'],
            ['x', '', 'Bizarre', 'peut-être', '', '', 150, ''],
        ])])->assertSessionHas('error', fn ($m) => str_contains($m, 'Ligne 3'));
        $this->assertSame('Ancien', ModuleFormation::withoutGlobalScopes()->where('id_filiere', $filiere->id_filiere)->where('numero', 1)->value('intitule'));

        $this->post($url, ['fichier' => $this->fichier([
            [1, 'Câblage', 'Compétence particulière', 'Non', 1, 40, 60, 'Non'],
            [2, 'Mathématiques', 'generale', 'Oui', 1, 60, '50', 'Non'],
            [3, 'Stage', '', 'Non', 2, '', '', 'Oui'],
        ])])->assertSessionHas('success', fn ($m) => str_contains($m, '2 module(s) ajouté(s), 1 mis à jour'));

        $modules = ModuleFormation::withoutGlobalScopes()->where('id_filiere', $filiere->id_filiere)->orderBy('numero')->get();
        $this->assertSame(['Câblage', 'Mathématiques', 'Stage'], $modules->pluck('intitule')->all());
        $this->assertSame(['particuliere', 'generale', 'particuliere'], $modules->pluck('rubrique')->all());
        $this->assertTrue($modules[1]->enseignement_general);
        $this->assertSame(50.0, $modules[1]->seuil);
        $this->assertTrue($modules[2]->est_stage);
        $this->assertSame(60.0, $modules[2]->seuil);
    }

    public function test_cohortes(): void
    {
        $this->ouvrir();
        $bt = $this->cycleBt();
        $this->post('/configuration/modulaire/referentiel', ['codes' => ['AA'], 'id_cycle' => $bt->id_cycle]);
        $aa = Filiere::withoutGlobalScopes()->where('id_ecole', $this->ecole)->where('code', 'AA')->firstOrFail();
        Classe::withoutGlobalScopes()->where('idEcole', $this->ecole)->where('nom_classe', 'like', 'BT AA 2025%')->delete();

        $champs = ['id_cycle' => $bt->id_cycle, 'id_filiere' => $aa->id_filiere, 'promotion' => 2025, 'groupe' => 'g1'];
        $this->post('/configuration/modulaire/cohortes', $champs)->assertSessionHasNoErrors();
        $classe = Classe::withoutGlobalScopes()->where('idEcole', $this->ecole)->where('nom_classe', 'BT AA 2025 G1')->firstOrFail();
        $this->assertTrue($classe->estModulaire());
        $this->assertSame('secondairetechniqueetprofessionnel', $classe->ordreEnseignement);
        $this->assertSame([2025, 'G1'], [(int) $classe->promotion, $classe->groupe]);

        // Même cohorte : refusée.
        $this->post('/configuration/modulaire/cohortes', $champs)->assertSessionHasErrors('groupe');

        $this->put("/configuration/modulaire/cohortes/{$classe->id_classe}", ['groupe' => 'G2'] + $champs)->assertSessionHasNoErrors();
        $this->assertSame('BT AA 2025 G2', $classe->fresh()->nom_classe);

        // Le formulaire classique (matières) ne s'applique pas à une cohorte.
        $this->get("/classes/{$classe->id_classe}/edit")->assertRedirect(route('configuration.modulaire').'#cohortes');
        $this->get('/configuration/modulaire')->assertSee('BT AA 2025 G2');
    }

    public function test_permissions_et_isolation(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['formation_modulaire' => true]);
        $enseignant = $this->compte('Enseignant', $this->ecole);
        DB::table('user_permission')->where('user_id', $enseignant->idUtilisateur)->delete();
        $this->actingAs($enseignant->fresh())->withSession(['idEcole' => $this->ecole]);
        $this->get('/configuration/modulaire')->assertForbidden();

        DB::table('user_permission')->insert(['user_id' => $enseignant->idUtilisateur, 'permission_id' => DB::table('permissions')->where('name', 'modulaire_apercu')->value('id')]);
        $this->actingAs($enseignant->fresh());
        $this->get('/configuration/modulaire')->assertOk()->assertDontSee('Charger les filières cochées');
        $this->post('/configuration/modulaire/cycles/par-defaut')->assertForbidden();

        // Filière d'une autre école : introuvable.
        $autre = $this->autreEcole($this->ecole);
        $id = DB::table('filieres')->insertGetId(['id_ecole' => $autre, 'nom_filiere' => 'Ailleurs', 'code' => 'ZZ', 'actif' => 1]);
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
        $this->get("/configuration/modulaire/filieres/{$id}")->assertNotFound();
        $this->post("/configuration/modulaire/filieres/{$id}/modules", ['numero' => 1, 'intitule' => 'X', 'rubrique' => 'particuliere', 'seuil' => 60])->assertNotFound();
    }

    private function fichier(array $lignes): UploadedFile
    {
        $classeur = app(ExcelModules::class)->modele();
        $feuille = $classeur->getSheetByName('Modules');
        $feuille->removeRow(2, 2);
        $feuille->fromArray($lignes, null, 'A2');
        $chemin = tempnam(sys_get_temp_dir(), 'mod').'.xlsx';
        (new Xlsx($classeur))->save($chemin);

        return new UploadedFile($chemin, 'modules.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
