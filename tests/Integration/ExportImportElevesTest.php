<?php

namespace Tests\Integration;

use App\Models\Classe;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** L'export Excel de la liste des élèves a le format même du modèle d'import : il se réimporte tel quel. */
class ExportImportElevesTest extends IntegrationTestCase
{
    public function test_le_fichier_exporte_se_reimporte_tel_quel(): void
    {
        $classe = Classe::where('ordreEnseignement', 'fondamentale1')
            ->whereExists(fn ($q) => $q->from('eleve')->whereColumn('eleve.id_classe', 'classe.id_classe')->where('etat_dossier', 0))
            ->whereExists(fn ($q) => $q->from('utilisateurs')->whereColumn('utilisateurs.idEcole', 'classe.idEcole')->where('droit', 'Admin')->where('statut', 1))
            ->first();
        if (!$classe) {
            $this->markTestSkipped('Aucune classe avec des élèves et un Admin.');
        }
        $annee = (int) DB::table('eleve')->where('id_classe', $classe->id_classe)->where('etat_dossier', 0)->value('id_annee');
        $attendus = DB::table('eleve')->where('id_classe', $classe->id_classe)->where('id_annee', $annee)->where('etat_dossier', 0)->count();
        DB::table('abonnements')->where('ecole_id', $classe->idEcole)->update(['fin_at' => now()->addDay()]);
        $admin = $this->adminComplet((int) $classe->idEcole);
        $session = ['idEcole' => $admin->idEcole];

        $reponse = $this->actingAs($admin)->withSession($session)->post(route('eleves.list.excel'), ['id_classe' => $classe->id_classe, 'id_annee' => $annee]);
        $reponse->assertOk();
        $chemin = tempnam(sys_get_temp_dir(), 'export').'.xlsx';
        file_put_contents($chemin, $reponse->streamedContent());

        // Format du modèle : titres en ligne 1 (Prénom, Nom, Date de naissance…), un élève par ligne dès la ligne 2.
        $feuille = IOFactory::load($chemin)->getSheet(0);
        $this->assertSame('Élèves', $feuille->getTitle());
        $this->assertSame('Prénom *', $feuille->getCell('A1')->getValue());
        $this->assertSame('Date de naissance', $feuille->getCell('C1')->getValue());
        $this->assertSame('Matricule', $feuille->getCell('H1')->getValue());
        $this->assertSame($attendus + 1, $feuille->getHighestDataRow('A'));

        // Réimporté dans la même classe : chaque élève est reconnu (même identité, même matricule), aucune erreur.
        $this->actingAs($admin)->withSession($session)->post(route('inscriptions.group.import'), [
            'fichier_excel' => new UploadedFile($chemin, 'Liste_eleves.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'id_classe' => $classe->id_classe,
            'id_annee' => $annee,
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, '0 élève(s) inscrits') && str_contains($m, "{$attendus} doublon(s)"));
        @unlink($chemin);
    }
}
