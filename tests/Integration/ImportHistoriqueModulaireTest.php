<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/**
 * Reprise de l'historique d'une école modulaire (kalannet:historique-modulaire), sur un petit fichier fictif :
 * référentiel, cohortes, apprenants et fiche ETP, anciens, formateurs et carrière, sessions 1 et 2, simulation
 * sans trace, refus d'une école non vide, aucune autre école touchée.
 */
class ImportHistoriqueModulaireTest extends IntegrationTestCase
{
    private int $ecole;
    private string $fichier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ecole = (int) DB::table('ecole')->insertGetId(['nomEcole' => 'IFP test reprise', 'typeEcole' => 'Secondaire Technique et Professionnel',
            'academie' => 'AE test', 'formation_modulaire' => 1]);
        DB::table('utilisateurs')->insert(['nomPrenom' => 'Admin reprise', 'email' => 'reprise'.$this->ecole.'@test.local', 'droit' => 'Admin', 'idEcole' => $this->ecole, 'statut' => 1]);

        $eleve = fn (string $mat, string $fil, ?int $promo, int $groupe, array $plus = []) => $plus + [
            't' => 'IFP', 'PRENOM' => 'Prénom'.$mat, 'NOM' => 'NOM'.$mat, 'N°MATRICULE' => $mat, 'SEXE' => 'F', 'JOUR' => '12', 'MOIS' => 'MARS', 'ANNEE' => 2004,
            'FILIERE' => $fil, 'CYCLE' => 'BT', 'PROMOTION' => $promo, 'GROUPE' => $groupe, 'LIEU DE NAISSANCE' => 'Ségou', 'ANNEE DEF' => 2020,
            'PRENOM PERE' => 'Père', 'PRENOM MERE' => 'Mère', 'NOM MERE' => 'X', 'CAP' => 'SEGOU', 'EXCLUS' => false,
        ];
        $note = fn (string $mat, int $num, ?int $n1, ?int $n2, string $fil = 'AA', int $promo = 2024, int $groupe = 1) => [
            't' => '+NOTES MODULES PARTICULIAIRES', 'N°MATRICULE' => $mat, 'CYCLE' => 'BT', 'PROMOTION' => $promo, 'GROUPE' => $groupe,
            'N°MODULE' => $num, 'TITRE' => "Module {$num}", 'FILIERE' => $fil, 'SEUIL' => 60, 'NOTE1' => $n1, 'NOTE2' => $n2,
        ];
        $lignes = [
            ['t' => '+FILIERE/CYCLE', 'FILIERE' => 'AA', 'CYCLE' => 'BT'],
            ['t' => '+MODULE/TITRE/FILIERE', 'N°MODULE' => 1, 'TITRE' => 'Module 1', 'FILIERE' => 'AA', 'SEUIL' => 60, 'COMPETENCE' => 'PARTICULIAIRE'],
            ['t' => '+MODULE/TITRE/FILIERE', 'N°MODULE' => 2, 'TITRE' => 'Module 2', 'FILIERE' => 'AA', 'SEUIL' => 60, 'COMPETENCE' => 'DISCIPLINAIRE'],
            ['t' => '+MODULE/TITRE/FILIERE', 'N°MODULE' => 1, 'TITRE' => 'Module 1', 'FILIERE' => 'TFL', 'SEUIL' => 60, 'COMPETENCE' => 'GENERALE'],
            $eleve('T-1', 'AA', 2024, 1),
            $eleve('T-2', 'AA', 2024, 2, ['EXCLUS' => true, 'MOTIF' => 'Abandon', "ANNEE D'EXCLUSION" => '2025']),
            $eleve('T-3', '', null, 1, ['MOIS' => 'VERS']),
            $eleve('T-4', 'TFL', 2012, 1) + [],
            ['t' => "ANCIENS ELEVES DE L'IFP", 'PRENOM' => 'Ancien', 'NOM' => 'A', 'N°MATRICULE' => 'T-5', 'SEXE' => 'M', 'FILIERE' => 'AA', 'CYCLE' => 'BT', 'PROMOTION' => 2010,
                'GROUPE' => 1, "STRUCTURE D'EMBAUCHE" => 'Entreprise X', "TACHE DE L'ANCIEN ELEVE" => 'Technicien', "DATE D'EMBAUCHE" => '2015-03-01T00:00'],
            ['t' => '+ENSEIGNANT', 'PRENOM' => 'Formateur', 'NOM' => 'Un', 'N° MATRICULE' => 'F-1', 'SEXE' => 'M', 'STATUT' => 'FONCTIONNAIRE - COLLECTIVITÉS',
                'GRADE' => 'PROFESSEUR PRINCIPAL', 'CATEGORIE' => ' B2', 'CLASSE' => '2', 'ECHELLON' => '3', "NIVEAU D'ETUDE" => 'BAC+5', 'PAYS DE NAISSANCE' => 'MALI',
                'DATE DE NAISSANCE' => '01/02/1980', 'DATE DE PRISE DE SERVICE' => '2010-10-01T00:00'],
            ['t' => '+ENREGISTREMENT DES MODULES CORRIGES', 'ANNEE SCOLAIRE' => '2024-2025', 'N° MATRICULE' => 'F-1', 'FILIERE' => 'AA', 'NOMBRE DE COPIES' => 2,
                'DATE DE DECHARGE' => '2024-12-10T00:00', 'TITRE' => 'MODULE 1', 'CYCLE' => 'BT', 'PROMOTION' => 2024, 'GROUPE' => 1],
            $note('T-1', 1, 45, 70), $note('T-1', 2, 80, null), $note('T-1', 9, 65, null), $note('T-1', 3, null, null),
            $note('T-2', 1, 75, null, 'AA', 2024, 2),
            $note('T-4', 1, 61, null, 'TFL', 2012),
            $note('INCONNU', 1, 50, null),
        ];
        $this->fichier = tempnam(sys_get_temp_dir(), 'reprise');
        file_put_contents($this->fichier, implode("\n", array_map(fn ($l) => json_encode($l, JSON_UNESCAPED_UNICODE), $lignes))."\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->fichier);
        parent::tearDown();
    }

    private function lancer(bool $simulation = false): int
    {
        return $this->artisan('kalannet:historique-modulaire', array_filter(['fichier' => $this->fichier, '--ecole' => $this->ecole, '--simulation' => $simulation, '--no-interaction' => true]))->run();
    }

    public function test_simulation_ne_laisse_aucune_trace(): void
    {
        $this->assertSame(0, $this->lancer(true));
        $this->assertFalse(DB::table('classe')->where('idEcole', $this->ecole)->exists());
        $this->assertFalse(DB::table('eleve')->where('id_ecole', $this->ecole)->exists());
        $this->assertFalse(DB::table('anneescolaire')->where('id_ecole', $this->ecole)->exists());
    }

    public function test_import_complet_et_limite_a_l_ecole(): void
    {
        $autres = fn () => [DB::table('eleve')->where('id_ecole', '!=', $this->ecole)->count(), DB::table('anneescolaire')->whereNull('id_ecole')->count(), DB::table('classe')->where('idEcole', '!=', $this->ecole)->count()];
        $avant = $autres();
        $this->assertSame(0, $this->lancer());
        $this->assertSame($avant, $autres(), 'Aucune autre école ni année commune touchée');

        // Référentiel : TFL devient TFLM ; le module 9 (seulement dans les notes) est archivé ; le disciplinaire est d'enseignement général.
        $filieres = DB::table('filieres')->where('id_ecole', $this->ecole)->pluck('id_filiere', 'code');
        $this->assertEqualsCanonicalizing(['AA', 'TFLM', 'NR'], $filieres->keys()->all());
        $this->assertSame(0, (int) DB::table('modules_formation')->where('id_filiere', $filieres['AA'])->where('numero', 9)->value('actif'));
        $this->assertSame(1, (int) DB::table('modules_formation')->where('id_filiere', $filieres['AA'])->where('numero', 2)->value('enseignement_general'));
        $this->assertSame('generale', DB::table('modules_formation')->where('id_filiere', $filieres['TFLM'])->value('rubrique'));

        // Cohortes : deux groupes en AA 2024 ; filière et promotion inconnues => « BT NR sans promotion ».
        $cohortes = DB::table('classe')->where('idEcole', $this->ecole)->pluck('nom_classe')->all();
        $this->assertEqualsCanonicalizing(['BT AA 2024 G1', 'BT AA 2024 G2', 'BT NR sans promotion', 'BT TFLM 2012', 'BT AA 2010'], $cohortes);

        // Apprenants : date de naissance, « vers », fiche ETP, exclusion, année (en cours ou dernière année de formation).
        $e1 = DB::table('eleve')->where('id_ecole', $this->ecole)->where('matricule', 'T-1')->first();
        $this->assertSame('2004-03-12', $e1->date_naissance);
        $this->assertSame('Féminin', $e1->genre_eleve);
        $this->assertSame('vers 2004', DB::table('eleve')->where('id_ecole', $this->ecole)->where('matricule', 'T-3')->value('date_naissance'));
        $e2 = DB::table('eleve')->where('id_ecole', $this->ecole)->where('matricule', 'T-2')->value('id_eleve');
        $this->assertSame('Abandon', DB::table('eleves_etp')->where('id_eleve', $e2)->value('exclusion_motif'));
        $e4 = DB::table('eleve')->where('id_ecole', $this->ecole)->where('matricule', 'T-4')->first();
        $this->assertSame('2015-2016', DB::table('anneescolaire')->where('id_anneeScolaire', $e4->id_annee)->value('annee'));
        $this->assertSame($this->ecole, (int) DB::table('anneescolaire')->where('id_anneeScolaire', $e4->id_annee)->value('id_ecole'));
        $this->assertTrue(DB::table('ligne_inscription')->where('id_eleve', $e1->id_eleve)->exists());

        // Ancien : suivi d'insertion.
        $ancien = DB::table('anciens_apprenants')->where('id_ecole', $this->ecole)->first();
        $this->assertSame('Entreprise X', $ancien->employeur);
        $this->assertSame('2015-03-01', $ancien->date_embauche);

        // Formateur et carrière.
        $f = DB::table('enseignants')->where('id_ecole', $this->ecole)->where('matricule', 'F-1')->first();
        $this->assertSame('1980-02-01', $f->date_naissance_enseignant);
        $c = DB::table('enseignants_etp')->where('id_enseignant', $f->id_enseignant)->first();
        $this->assertSame(['fonctionnaire_collectivites', 'Professeur principal', 'B2', 2, 3, 'BAC+5', 'Mali', '2010-10-01'],
            [$c->statut_agent, $c->grade, $c->categorie, (int) $c->classe, (int) $c->echelon, $c->niveau_etude, $c->pays_naissance, $c->date_prise_service]);

        // Sessions : module 1 de T-1 en deux sessions arrêtées (45 puis 70), formateur et date de la correction enregistrée.
        $m1 = DB::table('modules_formation')->where('id_filiere', $filieres['AA'])->where('numero', 1)->value('id_module');
        $sessions = DB::table('sessions_modules')->where('id_classe', $e1->id_classe)->where('id_module', $m1)->orderBy('numero')->get();
        $this->assertCount(2, $sessions);
        $this->assertNotNull($sessions[0]->arretee_le);
        $this->assertSame($f->id_enseignant, (int) $sessions[0]->id_enseignant);
        $this->assertSame('2024-12-10', $sessions[0]->date_session);
        $this->assertSame([45.0, 70.0], DB::table('notes_modules')->where('id_eleve', $e1->id_eleve)->whereIn('id_session_module', $sessions->pluck('id_session_module'))
            ->orderBy('id_session_module')->pluck('note')->map(fn ($n) => (float) $n)->all());
        $this->assertTrue(DB::table('affectations_modules')->where('id_classe', $e1->id_classe)->where('id_module', $m1)->where('id_enseignant', $f->id_enseignant)->exists());
        // Le module sans note n'a pas de session ; la note d'un matricule inconnu est ignorée.
        $this->assertSame(0, DB::table('notes_modules')->where('id_ecole', $this->ecole)->whereNotIn('id_eleve', DB::table('eleve')->where('id_ecole', $this->ecole)->pluck('id_eleve'))->count());
        $this->assertSame(6, DB::table('notes_modules')->where('id_ecole', $this->ecole)->count());

        // Le calcul retient la meilleure note : module 1 validé à la session 2.
        $dettes = (new \App\Support\Modulaire\DocumentsModulaires(\App\Models\Classe::withoutGlobalScopes()->find($e1->id_classe)))->dettes();
        $this->assertSame([$e1->id_eleve], $dettes['sans']->map(fn ($l) => (int) $l['apprenant']->id_eleve)->all());
    }

    public function test_a_partir_d_une_promotion(): void
    {
        $code = $this->artisan('kalannet:historique-modulaire', ['fichier' => $this->fichier, '--ecole' => $this->ecole, '--depuis' => 2015, '--no-interaction' => true])->run();
        $this->assertSame(0, $code);
        // 2012, l'ancien de 2010 et l'apprenant sans promotion ne sont pas repris, ni leurs notes ; les formateurs le sont.
        $this->assertEqualsCanonicalizing(['T-1', 'T-2'], DB::table('eleve')->where('id_ecole', $this->ecole)->pluck('matricule')->all());
        $this->assertEqualsCanonicalizing(['BT AA 2024 G1', 'BT AA 2024 G2'], DB::table('classe')->where('idEcole', $this->ecole)->pluck('nom_classe')->all());
        $this->assertFalse(DB::table('anciens_apprenants')->where('id_ecole', $this->ecole)->exists());
        $this->assertSame(5, DB::table('notes_modules')->where('id_ecole', $this->ecole)->count());
        $this->assertTrue(DB::table('enseignants')->where('id_ecole', $this->ecole)->where('matricule', 'F-1')->exists());
        $this->assertFalse(DB::table('anneescolaire')->where('id_ecole', $this->ecole)->where('annee', '2015-2016')->exists());
    }

    public function test_rapport_succinct_au_modele_etp(): void
    {
        $this->assertSame(0, $this->lancer());
        $ecole = \App\Models\Ecole::withoutGlobalScopes()->find($this->ecole);
        $annee = \App\Models\AnneeScolaire::enCours($this->ecole);
        $chemin = tempnam(sys_get_temp_dir(), 'succinct').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx((new \App\Support\Modulaire\RapportEtp($ecole, $annee, 'succinct'))->succinct()))->save($chemin);
        $x = \PhpOffice\PhpSpreadsheet\IOFactory::load($chemin);
        @unlink($chemin);

        $this->assertSame(['Tab ESP PUBLIC', 'CAP-Tab 2 ESP', 'BT-Tab 3 ESP'], $x->getSheetNames());
        // Le formateur fonctionnaire des collectivités : colonne « Fonctionnaires des CT », H ; total en formule.
        $prof = $x->getSheet(0);
        $this->assertSame("Fonctionnaires des CT", $prof->getCell('E4')->getValue());
        $this->assertSame(1, (int) $prof->getCell('E6')->getCalculatedValue());
        $this->assertSame(1, (int) $prof->getCell('S6')->getCalculatedValue());
        $this->assertTrue($prof->getCell('S6')->isFormula());

        // BT : la filière AA (promotion 2024, deux filles), redoublants à 0.
        $bt = $x->getSheet(2);
        $debut = (int) substr((string) $annee->annee, 0, 4);
        $niveau = $debut - 2024 + 1;
        $this->assertSame('Agroalimentaire', $bt->getCell('B7')->getValue());
        $colF = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(3 + 6 * ($niveau - 1) + 1);
        $this->assertSame(2, (int) $bt->getCell($colF.'7')->getCalculatedValue());
        // L'apprenant sans filière ni promotion (inscrit cette année, 1re année) : ligne « Filière à préciser ».
        $this->assertSame('Filière à préciser', $bt->getCell('B8')->getValue());
        $this->assertSame(1, (int) $bt->getCell('E8')->getCalculatedValue());
        $this->assertSame('Total', $bt->getCell('B9')->getValue());
        $this->assertSame(3, (int) $bt->getCell('AC9')->getCalculatedValue());
        $this->assertSame(0, (int) $bt->getCell('AF9')->getCalculatedValue());
        $this->assertSame('Aucune classe CAP', $x->getSheet(1)->getCell('B6')->getValue());
    }

    public function test_refus_si_l_ecole_n_est_pas_vide(): void
    {
        $this->assertSame(0, $this->lancer());
        $eleves = DB::table('eleve')->where('id_ecole', $this->ecole)->count();
        $this->assertSame(1, $this->lancer());
        $this->assertSame($eleves, DB::table('eleve')->where('id_ecole', $this->ecole)->count());
    }

    public function test_refus_si_l_ecole_n_est_pas_modulaire(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['formation_modulaire' => 0]);
        $this->assertSame(1, $this->lancer());
        $this->assertFalse(DB::table('classe')->where('idEcole', $this->ecole)->exists());
    }
}
