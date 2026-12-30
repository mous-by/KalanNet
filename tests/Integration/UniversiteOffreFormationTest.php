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
        $this->get(route('classes.show', $classe->id_classe))->assertRedirect(route('universite.classe', $classe->id_classe));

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

    public function test_maquette_en_excel_telechargee_puis_reimportee(): void
    {
        $parcours = LmdParcours::create(['id_ecole' => $this->ecole, 'code' => 'ZTXL', 'nom' => 'ZTEST Excel']);
        $this->get(route('configuration.universite.maquette.excel', $parcours->id_parcours))->assertOk()->assertDownload('maquette_ztxl.xlsx');
        $url = route('configuration.universite.maquette.import', $parcours->id_parcours);

        // Une ligne fausse : rien n'est importé.
        $this->post($url, ['fichier' => $this->fichier([
            [1, 'UEF1.1', 'Algorithmique', 'Fondamentale', 'Non', 'ALGO1', 'Algorithmique 1', 4, null, 20, 15, 10, 30],
            [7, 'UEF7', 'Master', '', '', '', 'Hors licence', 2],
        ])])->assertSessionHas('error');
        $this->assertSame(0, LmdUe::where('id_parcours', $parcours->id_parcours)->count());

        $this->post($url, ['fichier' => $this->fichier([
            [1, 'uef1.1', 'Algorithmique', 'Fondamentale', 'Non', 'ALGO1', 'Algorithmique 1', 4, null, 20, 15, 10, 30],
            [1, 'UEF1.1', '', '', '', '', 'Programmation C', 2, '1,5'],
            [2, 'PT2', 'Projet tutoré', 'méthodologique', 'Oui', '', 'Projet', 6],
        ])])->assertSessionHas('success');
        $ue = LmdUe::where('id_parcours', $parcours->id_parcours)->where('code', 'UEF1.1')->with('ecues')->firstOrFail();
        $this->assertSame(6, $ue->credits());
        $this->assertSame(1.5, $ue->ecues[1]->poids());
        $pt = LmdUe::where('id_parcours', $parcours->id_parcours)->where('code', 'PT2')->firstOrFail();
        $this->assertSame('methodologique', $pt->nature);
        $this->assertTrue($pt->non_compensable);

        // Réimport : mise à jour par code (ou intitulé), sans doublon ni suppression.
        $this->post($url, ['fichier' => $this->fichier([
            [1, 'UEF1.1', 'Algorithmique et programmation', 'Fondamentale', 'Non', 'ALGO1', 'Algorithmique 1', 5],
            [1, 'UEF1.1', '', '', '', '', 'programmation c', 1],
        ])])->assertSessionHas('success');
        $ue->refresh()->load('ecues');
        $this->assertSame('Algorithmique et programmation', $ue->intitule);
        $this->assertCount(2, $ue->ecues);
        $this->assertSame(6, $ue->credits());
        $this->assertTrue(LmdUe::whereKey($pt->id_ue)->exists());
    }

    public function test_reinscription_vers_le_niveau_suivant_du_meme_parcours(): void
    {
        $info = LmdParcours::create(['id_ecole' => $this->ecole, 'code' => 'ZTRI', 'nom' => 'ZTEST Réseaux']);
        $autre = LmdParcours::create(['id_ecole' => $this->ecole, 'code' => 'ZTAU', 'nom' => 'ZTEST Autre']);
        $classe = fn ($p, $n, $g = null) => Classe::create(['idEcole' => $this->ecole, 'nom_classe' => \App\Http\Controllers\UniversiteController::nomClasse($n, $p->code, $g),
            'ordreEnseignement' => Classe::ORDRE_SUPERIEUR, 'mode_evaluation' => Classe::MODE_LMD, 'id_lmd_parcours' => $p->id_parcours, 'niveau_lmd' => $n, 'groupe' => $g]);
        $l1 = $classe($info, 1);
        $l1g2 = $classe($info, 1, 'G2');
        $classe($autre, 2);
        $l2 = $classe($info, 2);
        $l2g2 = $classe($info, 2, 'G2');
        $l3 = $classe($info, 3);
        $toutes = Classe::where('idEcole', $this->ecole)->get();

        $suivante = \App\Http\Controllers\InscriptionController::class;
        $this->assertSame($l2->id_classe, $suivante::classeLmdSuivante($l1, $toutes)?->id_classe);
        $this->assertSame($l2g2->id_classe, $suivante::classeLmdSuivante($l1g2, $toutes)?->id_classe);
        $this->assertSame($l3->id_classe, $suivante::classeLmdSuivante($l2g2, $toutes)?->id_classe);   // pas de L3 G2 : la L3
        $this->assertNull($suivante::classeLmdSuivante($l3, $toutes));

        $annees = \App\Models\AnneeScolaire::orderBy('date_debut')->get();
        if ($annees->count() < 2) {
            $this->markTestSkipped('Il faut deux années scolaires.');
        }
        $this->post(route('inscriptions.reinscription.preview'), [
            'source_classe_id' => $l1->id_classe, 'source_annee_id' => $annees[$annees->count() - 2]->id_anneeScolaire,
            'target_annee_id' => $annees->last()->id_anneeScolaire,
        ])->assertOk()->assertSee('L2 ZTRI');
    }

    public function test_carte_d_etudiant_avec_parcours_et_niveau(): void
    {
        $parcours = LmdParcours::create(['id_ecole' => $this->ecole, 'code' => 'ZTCA', 'nom' => 'ZTEST Banque et finance']);
        $classe = Classe::create(['idEcole' => $this->ecole, 'nom_classe' => 'L2 ZTCA', 'ordreEnseignement' => Classe::ORDRE_SUPERIEUR,
            'mode_evaluation' => Classe::MODE_LMD, 'id_lmd_parcours' => $parcours->id_parcours, 'niveau_lmd' => 2]);
        $eleve = new \App\Models\Eleve(['nom_eleve' => 'ZTEST', 'prenom_eleve' => 'Awa']);
        foreach (['elegant', 'recto_verso'] as $modele) {
            $html = view('pdf.cartes_scolaires', [
                'eleves' => collect([$eleve]), 'classe' => $classe, 'annee' => \App\Models\AnneeScolaire::first(), 'ecole' => null,
                'config' => ['template' => $modele, 'primary_color' => '#1e3a8a', 'secondary_color' => '#3b82f6', 'card_title' => "CARTE D'IDENTITÉ SCOLAIRE", 'signature_label' => 'Le Directeur',
                    'signature_image' => null, 'show_mali_flag' => false, 'mali_flag_style' => 'corner', 'show_school_logo' => false, 'show_qr' => false],
                'qrCodes' => [], 'schoolName' => 'École', 'schoolLogoPath' => null, 'adminPhone' => null,
            ])->render();
            $this->assertStringContainsString('CARTE D’ÉTUDIANT', $html, $modele);
            $this->assertStringContainsString('ZTEST Banque et finance', $html, $modele);
            $this->assertStringContainsString('Année universitaire', $html, $modele);
            $this->assertStringNotContainsString('lib">Année scolaire', $html, $modele);
        }
    }

    public function test_type_enseignement_superieur_a_la_creation_de_l_ecole(): void
    {
        $this->actingAs($this->compte('SupAdmin'));
        $this->get('/configuration/ecoles')->assertOk()->assertSee('<option value="Enseignement Supérieur"', false);
        $mali = DB::table('pays')->whereRaw('lower(nom) like ?', ['%mali%'])->value('id');
        $reponse = $this->post(route('configuration.ecoles.store'), array_filter([
            'nomEcole' => 'ZTEST Université privée', 'typeEcole' => 'Enseignement Supérieur', 'statut' => 'prive', 'id_pays' => $mali,
        ]));
        $reponse->assertSessionHasNoErrors();
        $ecole = \App\Models\Ecole::withoutGlobalScopes()->where('nomEcole', 'ZTEST Université privée')->firstOrFail();
        $this->assertTrue($ecole->enseignement_superieur);   // coché d'office
        $this->assertTrue($ecole->estSuperieur());
        $this->assertNull($ecole->id_cap);
    }

    public function test_un_etablissement_du_superieur_n_a_pas_les_ecrans_classiques(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['typeEcole' => \App\Models\Ecole::TYPE_SUPERIEUR]);
        $this->assertTrue(\App\Support\ProfilEcole::exclut(\App\Support\ProfilEcole::BULLETINS));
        $this->assertTrue(\App\Support\ProfilEcole::exclut(\App\Support\ProfilEcole::MATIERES));
        $this->assertTrue(\App\Support\ProfilEcole::exclut(\App\Support\ProfilEcole::PRESENCES));   // remplacé par les séances de cours
        $this->get(route('classes.create'))->assertRedirect(route('configuration.universite').'#classes');
        $this->assertFalse(\App\Support\Ordres::proposeJardin(\App\Models\Ecole::TYPE_SUPERIEUR));
    }

    private function fichier(array $lignes): \Illuminate\Http\UploadedFile
    {
        $classeur = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->fromArray(array_column(\App\Support\Universite\ExcelMaquette::COLONNES, 1), null, 'A1');
        $feuille->fromArray($lignes, null, 'A2', true);
        $chemin = tempnam(sys_get_temp_dir(), 'lmd').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($classeur))->save($chemin);

        return new \Illuminate\Http\UploadedFile($chemin, 'maquette.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
