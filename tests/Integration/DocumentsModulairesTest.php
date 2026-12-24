<?php

namespace Tests\Integration;

use App\Support\Modulaire\DocumentsModulaires;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** Formation modulaire, lot 3 : documents PDF et Excel d'une cohorte, vérification par QR code. */
class DocumentsModulairesTest extends IntegrationTestCase
{
    use PreparationModulaire;

    private function notes(): void
    {
        // Module 1 (particulière) : Awa 75, Bakary 40, Coumba 65. Module 2 (disciplinaire) : Awa 50, Bakary 70, Coumba 80.
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => 40, 'Coumba' => 65])->assertSessionHasNoErrors();
        $this->saisir($this->m2, 1, ['Awa' => 50, 'Bakary' => 70, 'Coumba' => 80])->assertSessionHasNoErrors();
    }

    private function base(): string
    {
        return "/modulaire/classes/{$this->classe->id_classe}/documents";
    }

    /** @return list<list<mixed>> lignes de la feuille, sans les cellules vides de fin */
    private function excel(string $url): array
    {
        $reponse = $this->get($url)->assertOk();
        $chemin = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
        file_put_contents($chemin, $reponse->streamedContent());

        return IOFactory::load($chemin)->getActiveSheet()->toArray(null, true, false);
    }

    private function ligneDe(array $feuille, string $prenom): ?array
    {
        foreach ($feuille as $ligne) {
            if (in_array($prenom, $ligne, true)) {
                return $ligne;
            }
        }

        return null;
    }

    public function test_les_pdf_se_generent(): void
    {
        $this->notes();
        $pdf = fn ($url) => $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');

        $pdf($this->base().'/liste');
        $pdf($this->base().'/modules/'.$this->m1->id_module);
        $pdf($this->base().'/releves/notes?format=pdf');
        $pdf($this->base().'/releves/competences?format=pdf');
        // Générateur (comme les bulletins) : page, liste des apprenants avec l'adresse de leur relevé, relevé de chacun.
        $this->get($this->base().'/releves/competences')->assertOk()->assertSee('Génération des relevés de compétences')
            ->assertSee('Releves_competences')->assertDontSee('Génération des bulletins');
        $liste = $this->getJson($this->base().'/releves/notes/apprenants')->assertOk()->json();
        $this->assertCount(count($this->eleves), $liste);
        $this->assertContains((int) $this->eleves['Awa'], array_column($liste, 'id'));
        foreach ($liste as $ligne) {
            $this->assertStringContainsString('/releves/notes/'.$ligne['id'], $ligne['url']);
            $pdf(parse_url($ligne['url'], PHP_URL_PATH));
        }
        $pdf($this->base().'/releves/notes/'.$this->eleves['Awa']);
        $pdf($this->base().'/releves/competences/'.$this->eleves['Awa']);
        $pdf($this->base().'/resultats');
        $pdf($this->base().'/dettes/sans');
        $pdf($this->base().'/dettes/avec');

        // Apprenant d'une autre classe, module d'une autre filière : introuvables.
        $this->get($this->base().'/releves/notes/999999999')->assertNotFound();
        $autreModule = DB::table('modules_formation')->where('id_filiere', '!=', $this->classe->id_filiere)->value('id_module');
        if ($autreModule) {
            $this->get($this->base().'/modules/'.$autreModule)->assertNotFound();
        }

        // Boutons sur l'écran de la classe et de la saisie.
        $this->get("/modulaire/classes/{$this->classe->id_classe}")->assertOk()->assertSee('Les relevés de compétences')->assertSee('Relevé individuel');
        $this->get("/modulaire/classes/{$this->classe->id_classe}/modules/{$this->m1->id_module}")->assertOk()->assertSee('Résultat du module');
    }

    public function test_releves_moyennes_et_mentions(): void
    {
        $this->notes();
        $doc = new DocumentsModulaires($this->classe->fresh());
        $awa = $doc->apprenants->firstWhere('id_eleve', $this->eleves['Awa']);

        $notes = $doc->releve($awa, false);
        $this->assertSame([1, 2], $notes['lignes']->map(fn ($l) => $l['module']->numero)->all());
        // Moyenne simple par défaut : (75 + 50) ÷ 2.
        $this->assertSame(62.5, $notes['moyenne']);
        // La mention vient du relevé de compétences, même sur le relevé de notes : 75/100 = 15/20 -> Bien.
        $this->assertSame('Bien', $notes['mention']);

        $competences = $doc->releve($awa, true);
        $this->assertSame([1], $competences['lignes']->map(fn ($l) => $l['module']->numero)->all());
        $this->assertSame(75.0, $competences['moyenne']);
        $this->assertSame($competences['mention'], $notes['mention']);
        $this->assertSame(1, $competences['valides']);
    }

    public function test_excel_resultats_et_dettes(): void
    {
        $this->notes();

        $module = $this->excel($this->base().'/modules/'.$this->m1->id_module.'?format=xlsx');
        $this->assertEquals([75, null, 'Validé'], array_slice($this->ligneDe($module, 'Awa'), 4, 3));
        $this->assertSame('Session', $this->ligneDe($module, 'Bakary')[6]);

        $resultats = $this->excel($this->base().'/resultats?format=xlsx');
        $coumba = $this->ligneDe($resultats, 'Coumba');
        $this->assertEquals([65, 80, '2/2'], array_slice($coumba, 4, 3));
        $this->assertEqualsWithDelta(72.5, $coumba[7], 0.001);
        $this->assertEqualsWithDelta(65.0, $coumba[8], 0.001);

        // Le module 2 est disciplinaire : il n'est jamais une dette (Awa l'a raté mais n'est pas endettée).
        $sans = $this->excel($this->base().'/dettes/sans?format=xlsx');
        $this->assertNotNull($this->ligneDe($sans, 'Coumba'));
        $this->assertNotNull($this->ligneDe($sans, 'Awa'));
        $this->assertNull($this->ligneDe($sans, 'Bakary'));

        $avec = $this->excel($this->base().'/dettes/avec?format=xlsx');
        // Notes des seuls modules de compétence (comme sur la liste de l'IFP), puis modules validés et à reprendre.
        $this->assertEquals([40, '0/1', '1'], array_slice($this->ligneDe($avec, 'Bakary'), 4, 3));
        $this->assertNull($this->ligneDe($avec, 'Awa'));
        $this->assertNull($this->ligneDe($avec, 'Coumba'));

        $liste = $this->excel($this->base().'/liste?format=xlsx');
        $this->assertNotNull($this->ligneDe($liste, 'Bakary'));
    }

    public function test_verification_publique_par_qr_code(): void
    {
        $this->notes();
        $code = 'RC-'.$this->classe->id_classe.'-'.$this->eleves['Awa'];
        $cle = DocumentsModulaires::cle($code);

        auth()->logout();
        $this->get("/modulaire/verifier/{$code}/{$cle}")->assertOk()
            ->assertSee('Document reconnu par KalanNet')->assertSee('Relevé de compétences')->assertSee('Awa')->assertSee('75 / 100', false);
        $this->get("/modulaire/verifier/{$code}/".str_repeat('0', 16))->assertNotFound();
        $this->get('/modulaire/verifier/RC-'.$this->classe->id_classe.'-'.$this->eleves['Bakary'].'/'.$cle)->assertNotFound();

        $liste = 'LS-'.$this->classe->id_classe.'-2025';
        $this->get("/modulaire/verifier/{$liste}/".DocumentsModulaires::cle($liste))->assertOk()->assertSee('Coumba')->assertDontSee('Bakary');
    }

    public function test_acces(): void
    {
        $enseignant = \App\Models\User::withoutGlobalScopes()->where('idEcole', $this->ecole)->where('droit', 'Enseignant')->where('statut', 1)->first();
        DB::table('user_permission')->where('user_id', $enseignant->idUtilisateur)->delete();
        $this->actingAs($enseignant->fresh());
        $this->get($this->base().'/liste')->assertForbidden();
        $this->get($this->base().'/releves/notes')->assertForbidden();
    }
}
