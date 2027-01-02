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

    /** Réimport du fichier complété : les fiches sont complétées (cases vides seulement), sans doublon. */
    public function test_reimport_complete_les_fiches_sans_doublon(): void
    {
        $formule = DB::table('planification as p')->join('classe as c', 'c.id_classe', '=', 'p.id_classe')
            ->where('c.idEcole', 1)->orderByDesc('p.id_annee')->select('p.*')->first();
        if (!$formule) {
            $this->markTestSkipped('Aucune formule de paiement dans l\'école 1.');
        }
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);
        $champs = ['id_classe' => $formule->id_classe, 'id_annee' => $formule->id_annee, 'id_planification' => $formule->id_planification];
        $eleves = fn () => DB::table('eleve')->where('nom_eleve', 'ZZREIMPORT')->where('id_annee', $formule->id_annee)->orderBy('prenom_eleve')->get();

        // Premier import : date, lieu et adresse manquants ; Binta a déjà son lieu.
        $this->post(route('inscriptions.group.import'), $champs + ['fichier_excel' => $this->fichier([
            ['Awa', 'ZZREIMPORT', '', '', '', 'F'],
            ['Binta', 'ZZREIMPORT', '', 'Ségou', '', 'F'],
        ])])->assertSessionHas('success');
        $this->assertCount(2, $eleves());

        // Réimport complété : date ajoutée (changeait l'identité, d'où un doublon avant), lieu et adresse.
        $this->post(route('inscriptions.group.import'), $champs + ['fichier_excel' => $this->fichier([
            ['Awa', 'ZZREIMPORT', '03/04/2014', 'Kati', 'Hamdallaye', 'F'],
            ['Binta', 'ZZREIMPORT', '05/06/2013', 'Bamako', '', 'F'],
            ['Coumba', 'ZZREIMPORT', '07/08/2012', 'Kita', '', 'F'],
        ])])->assertSessionHas('success', fn ($m) => str_contains($m, '1 élève(s) inscrits') && str_contains($m, '2 fiche(s)'));

        $liste = $eleves();
        $this->assertCount(3, $liste, 'aucun doublon : seule Coumba est nouvelle');
        $this->assertSame('2014-04-03', substr((string) $liste[0]->date_naissance, 0, 10));
        $this->assertSame('Kati', $liste[0]->lieu_naiss, 'lieu « Non renseigné » complété');
        $this->assertSame('Hamdallaye', $liste[0]->adresse_eleve);
        $this->assertSame('Ségou', $liste[1]->lieu_naiss, 'un lieu déjà rempli n\'est jamais écrasé');

        // Même fichier encore : rien à compléter, rien de créé.
        $this->post(route('inscriptions.group.import'), $champs + ['fichier_excel' => $this->fichier([
            ['Awa', 'ZZREIMPORT', '03/04/2014', 'Kati', 'Hamdallaye', 'F'],
        ])])->assertSessionHas('success', fn ($m) => str_contains($m, '0 élève(s) inscrits') && str_contains($m, '1 doublon'));
        $this->assertCount(3, $eleves());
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
