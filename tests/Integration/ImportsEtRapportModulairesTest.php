<?php

namespace Tests\Integration;

use App\Models\AnneeScolaire;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Formation modulaire : import en groupe des apprenants avec leur fiche ETP, import des enseignants avec leur
 * carrière, tableaux du rapport de rentrée.
 */
class ImportsEtRapportModulairesTest extends IntegrationTestCase
{
    use PreparationModulaire;

    private function charger($reponse): Spreadsheet
    {
        $fichier = tempnam(sys_get_temp_dir(), 'kn').'.xlsx';
        file_put_contents($fichier, $reponse->assertOk()->streamedContent());
        $classeur = IOFactory::load($fichier);
        unlink($fichier);

        return $classeur;
    }

    private function fichier(array $lignes): UploadedFile
    {
        $classeur = new Spreadsheet;
        $classeur->getActiveSheet()->fromArray($lignes, null, 'A1', true);
        $chemin = tempnam(sys_get_temp_dir(), 'kn').'.xlsx';
        (new Xlsx($classeur))->save($chemin);

        return new UploadedFile($chemin, 'import.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_inscription_en_groupe_avec_fiche_etp(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['statut' => 'public']);
        $modele = $this->charger($this->get('/pedagogie/inscriptions/groupe/template'))->getSheetByName('Élèves');
        $this->assertSame('N° de place au DEF', $modele->getCell('K1')->getValue());
        $this->assertSame('Prénom et nom de la mère', $modele->getCell('Q1')->getValue());

        $annee = AnneeScolaire::enCours($this->ecole)?->id_anneeScolaire ?? DB::table('anneescolaire')->value('id_anneeScolaire');
        $vide = array_fill(0, 10, null);
        $ligne = fn ($prenom, $etp) => array_replace($vide, [0 => $prenom, 1 => 'ZTESTIMPORT', 5 => 'Féminin']) + $etp;
        $this->post('/pedagogie/inscriptions/groupe/import', [
            'fichier_excel' => $this->fichier([
                array_fill(0, 17, 'titre'),
                $ligne('Mariam', [10 => '4521', 11 => 'Ségou', 12 => 'Lycée de Markala', 13 => null, 14 => 'Oui', 15 => 'Sidi', 16 => 'Korotimi Tangara']),
                $ligne('Sitan', []),
            ]),
            'id_classe' => $this->classe->id_classe, 'id_annee' => $annee,
        ])->assertSessionHasNoErrors();

        $mariam = DB::table('eleve')->where('nom_eleve', 'ZTESTIMPORT')->where('prenom_eleve', 'Mariam')->value('id_eleve');
        $etp = DB::table('eleves_etp')->where('id_eleve', $mariam)->first();
        $this->assertSame(['4521', 'Lycée de Markala', 1, 'Sidi', 'Korotimi Tangara'],
            [$etp->def_numero_place, $etp->etablissement_origine, (int) $etp->reoriente, $etp->pere_prenom, $etp->mere_nom_prenom]);
        $sitan = DB::table('eleve')->where('nom_eleve', 'ZTESTIMPORT')->where('prenom_eleve', 'Sitan')->value('id_eleve');
        $this->assertFalse(DB::table('eleves_etp')->where('id_eleve', $sitan)->exists(), 'pas de fiche vide');
    }

    public function test_import_des_enseignants_avec_carriere(): void
    {
        $modele = $this->charger($this->get('/enseignants/importer/modele'))->getSheetByName('Enseignants');
        $this->assertSame('Grade', $modele->getCell('P1')->getValue());
        $this->assertSame('list', $modele->getCell('P2')->getDataValidation()->getType());

        $titres = array_fill(0, 23, 'titre');
        $ligne = array_fill(0, 23, null);
        $ligne[0] = 'ZTEST Importé';
        $ligne[1] = '70009911';
        $ligne[14] = 'Vacataire';
        $ligne[15] = 'Professeur principal';
        $ligne[17] = 'A';
        $ligne[21] = 2015;
        $this->post('/enseignants/importer', ['fichier' => $this->fichier([$titres, $ligne])])->assertSessionHasNoErrors();
        $id = DB::table('enseignants')->where('nom_prenom_enseignant', 'ZTEST Importé')->value('id_enseignant');
        $carriere = DB::table('enseignants_etp')->where('id_enseignant', $id)->first();
        $this->assertSame(['vacataire', 'Professeur principal', 'A', 2015], [$carriere->statut_agent, $carriere->grade, $carriere->categorie, (int) $carriere->annee_recrutement]);

        // Grade inconnu : rien n'est importé.
        $ligne[1] = '70009912';
        $ligne[0] = 'ZTEST Refusé';
        $ligne[15] = 'Général';
        $this->post('/enseignants/importer', ['fichier' => $this->fichier([$titres, $ligne])])->assertSessionHas('erreurs_import');
        $this->assertFalse(DB::table('enseignants')->where('nom_prenom_enseignant', 'ZTEST Refusé')->exists());

        $this->get('/enseignants/create')->assertOk()->assertSee('liste-corps', false)->assertSee('data-par-contrat', false);
    }

    public function test_tableaux_du_rapport_de_rentree(): void
    {
        $classeur = $this->charger($this->get('/modulaire/rapport/rentree'));
        $this->assertSame(['Effectifs', 'Professeurs', 'Décision de maintien', 'Annexes'], $classeur->getSheetNames());
        $effectifs = collect($classeur->getSheetByName('Effectifs')->toArray());
        $ligne = $effectifs->first(fn ($l) => ($l[0] ?? null) === 'Filière test');
        $this->assertNotNull($ligne);
        $this->assertSame(3, (int) $ligne[7], 'trois apprenants');
        $decision = collect($classeur->getSheetByName('Décision de maintien')->toArray())->flatten()->filter()->implode(' ');
        $this->assertStringContainsString('Awa', $decision);
        $this->get('/modulaire/rapport/fin')->assertOk();
        $this->get('/modulaire/classes')->assertOk()->assertSee('Tableaux du rapport');
    }
}
