<?php

namespace Tests\Integration;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Inscription par groupe : le résultat de l'import est clairement affiché ; un fichier vide donne une erreur lisible. */
class ImportGroupeTest extends IntegrationTestCase
{
    private function fichier(array $lignes): UploadedFile
    {
        $classeur = new Spreadsheet();
        $classeur->getActiveSheet()->fromArray([['Prénom', 'Nom', 'Naissance', 'Lieu', '', 'Genre'], ...$lignes]);
        $chemin = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($classeur))->save($chemin);

        return new UploadedFile($chemin, 'eleves.xlsx', null, null, true);
    }

    public function test_message_de_reussite_et_fichier_vide(): void
    {
        $formule = DB::table('planification as p')->join('classe as c', 'c.id_classe', '=', 'p.id_classe')
            ->where('c.idEcole', 1)->orderByDesc('p.id_annee')->select('p.*')->first();
        if (!$formule) {
            $this->markTestSkipped('Aucune formule de paiement dans l\'école 1.');
        }
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);
        $champs = ['id_classe' => $formule->id_classe, 'id_annee' => $formule->id_annee, 'id_planification' => $formule->id_planification];

        $this->from('/pedagogie/inscriptions?tab=group')
            ->post(route('inscriptions.group.import'), $champs + ['fichier_excel' => $this->fichier([['Awa', 'ZZIMPORT', '01/02/2015', 'Bamako', '', 'F']])])
            ->assertRedirect()->assertSessionHas('success');
        $this->get('/pedagogie/inscriptions?tab=group')->assertOk()
            ->assertSee('Import effectué : 1 élève(s) inscrits.', false)
            ->assertSee('Swal.fire', false);

        $this->from('/pedagogie/inscriptions?tab=group')
            ->post(route('inscriptions.group.import'), $champs + ['fichier_excel' => $this->fichier([])])
            ->assertRedirect('/pedagogie/inscriptions?tab=group')->assertSessionHasErrors('fichier_excel');
    }
}
