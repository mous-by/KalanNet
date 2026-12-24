<?php

namespace Tests\Integration;

use App\Models\CycleFormation;
use App\Models\ModuleFormation;
use App\Support\Modulaire\DocumentsModulaires;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** Formation modulaire, lot 7 : le BT passe par le CAP en fin de 2e année ; documents du palier sur les années 1 à 2. */
class PalierCapTest extends IntegrationTestCase
{
    use PreparationModulaire { setUp as setUpModulaire; }

    private ModuleFormation $m4;

    protected function setUp(): void
    {
        $this->setUpModulaire();
        $this->m4 = ModuleFormation::withoutGlobalScopes()->create([
            'id_ecole' => $this->ecole, 'id_filiere' => $this->classe->id_filiere, 'numero' => 4, 'intitule' => 'Module test 4',
            'rubrique' => 'particuliere', 'annee_formation' => 3, 'seuil' => 60, 'actif' => true,
        ]);
    }

    private function base(): string
    {
        return "/modulaire/classes/{$this->classe->id_classe}/documents";
    }

    /** Prénoms présents dans une feuille Excel. */
    private function prenoms(string $url): array
    {
        $chemin = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
        file_put_contents($chemin, $this->get($url)->assertOk()->streamedContent());

        return collect(IOFactory::load($chemin)->getActiveSheet()->toArray(null, true, false))->flatten()
            ->filter(fn ($v) => in_array($v, ['Awa', 'Bakary', 'Coumba'], true))->values()->all();
    }

    public function test_documents_du_palier_sur_les_annees_un_et_deux(): void
    {
        // Sans palier sur le cycle : rien à montrer.
        $this->get($this->base().'/resultats?palier=1')->assertNotFound();

        DB::table('cycles_formation')->where('id_cycle', $this->classe->id_cycle)->update(['palier_code' => 'CAP', 'palier_annee' => 2]);
        // Awa valide le module 1 (1re année) mais échoue au module 4 (3e année).
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => 40, 'Coumba' => 65])->assertSessionHasNoErrors();
        $this->saisir($this->m4, 1, ['Awa' => 20, 'Bakary' => 70, 'Coumba' => 80])->assertSessionHasNoErrors();

        $this->get("/modulaire/classes/{$this->classe->id_classe}")->assertOk()->assertSee('Palier CAP – modules des années 1 à 2')->assertSee('Sans dette CAP');

        // Palier CAP : seul le module 1 compte, Awa est sans dette ; sur tout le BT, elle a une dette (module 4).
        $this->assertContains('Awa', $this->prenoms($this->base().'/dettes/sans?palier=1&format=xlsx'));
        $this->assertNotContains('Awa', $this->prenoms($this->base().'/dettes/sans?format=xlsx'));
        $this->assertContains('Bakary', $this->prenoms($this->base().'/dettes/avec?palier=1&format=xlsx'));

        $doc = new DocumentsModulaires($this->classe->fresh(), false, true);
        $this->assertSame([$this->m1->id_module], $doc->modulesEvalues()->pluck('id_module')->all());
        $this->assertSame(75.0, $doc->resultats->moyenne($this->eleves['Awa']));

        foreach (['/releves/notes?format=pdf&', '/releves/competences?format=pdf&', '/releves/notes/'.$this->eleves['Awa'].'?', '/resultats?', '/dettes/sans?', '/dettes/avec?'] as $chemin) {
            $this->get($this->base().$chemin.'palier=1')->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        // Générateur du palier : chaque relevé est demandé pour le palier.
        $this->get($this->base().'/releves/notes?palier=1')->assertOk()->assertSee('Génération des relevés de notes – CAP');
        foreach ($this->getJson($this->base().'/releves/notes/apprenants?palier=1')->assertOk()->json() as $ligne) {
            $this->assertStringEndsWith('?palier=1', $ligne['url']);
        }

        // Vérification par QR code : le document du palier se vérifie sur les mêmes modules.
        $v = $doc->verification('LS', (int) $this->classe->promotion);
        $this->assertStringStartsWith('LSP-', $v['code']);
        $this->get($v['lien'])->assertOk()->assertSee('Palier CAP')->assertSee('Awa');
    }

    public function test_reglage_du_palier_dans_la_configuration(): void
    {
        $cycle = CycleFormation::withoutGlobalScopes()->findOrFail($this->classe->id_cycle);
        $champs = ['code' => $cycle->code, 'nom' => $cycle->nom, 'duree_annees' => 4, 'duree_max_annees' => 6];

        $this->put("/configuration/modulaire/cycles/{$cycle->id_cycle}", $champs + ['palier_code' => 'cap', 'palier_annee' => 4])->assertSessionHasErrors('palier_annee');
        $this->put("/configuration/modulaire/cycles/{$cycle->id_cycle}", $champs + ['palier_code' => 'cap', 'palier_annee' => 2])->assertSessionHasNoErrors();
        $this->assertSame(['CAP', 2], [$cycle->fresh()->palier_code, $cycle->fresh()->palier_annee]);
        $this->put("/configuration/modulaire/cycles/{$cycle->id_cycle}", $champs + ['palier_code' => '', 'palier_annee' => ''])->assertSessionHasNoErrors();
        $this->assertNull($cycle->fresh()->palier_code);

        // Cycles par défaut : le BT reçoit le palier CAP en fin de 2e année ; le CAP reste un cycle à part.
        $this->post('/configuration/modulaire/cycles/par-defaut')->assertRedirect();
        $bt = CycleFormation::withoutGlobalScopes()->where('id_ecole', $this->ecole)->where('code', 'BT')->firstOrFail();
        $this->assertSame(['CAP', 2], [$bt->palier_code, $bt->palier_annee]);
        $this->assertTrue(CycleFormation::withoutGlobalScopes()->where('id_ecole', $this->ecole)->where('code', 'CAP')->exists());
    }
}
