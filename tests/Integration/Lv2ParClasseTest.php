<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Support\Lv2;
use Illuminate\Support\Facades\DB;

/** LV2 : seules les langues de la classe sont proposées ; une classe du secondaire sans LV2 n'en demande pas. */
class Lv2ParClasseTest extends IntegrationTestCase
{
    public function test_langues_proposees_par_classe(): void
    {
        $allemand = (int) DB::table('matiere')->where('est_lv2', 1)->where('nom_matiere', 'like', 'Allemand%')->value('id_matiere');
        $autre = DB::table('matiere')->where('est_lv2', 0)->value('id_matiere');
        if (!$allemand || !$autre) {
            $this->markTestSkipped('Matières LV2 absentes de la base locale.');
        }
        $avec = DB::table('classe')->insertGetId(['nom_classe' => 'ZZ 10e avec LV2', 'idEcole' => 1, 'ordreEnseignement' => 'secondairegenerale']);
        $sans = DB::table('classe')->insertGetId(['nom_classe' => 'ZZ 10e sans LV2', 'idEcole' => 1, 'ordreEnseignement' => 'secondairegenerale']);
        $fondamental = DB::table('classe')->insertGetId(['nom_classe' => 'ZZ 5e année', 'idEcole' => 1, 'ordreEnseignement' => 'fondamentale1']);
        DB::table('ligneclasse')->insert([
            ['id_classe' => $avec, 'id_matiere' => $allemand, 'coefficient' => 2],
            ['id_classe' => $avec, 'id_matiere' => $autre, 'coefficient' => 2],
            ['id_classe' => $sans, 'id_matiere' => $autre, 'coefficient' => 2],
            ['id_classe' => $fondamental, 'id_matiere' => $allemand, 'coefficient' => 1],
        ]);

        $langues = Lv2::parClasse(Classe::withoutGlobalScopes()->whereIn('id_classe', [$avec, $sans, $fondamental])->get());
        $this->assertSame([$avec => [$allemand]], $langues, 'seule la classe du secondaire qui a une LV2 la propose');

        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);
        $html = $this->get('/pedagogie/inscriptions')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="'.$avec.'" data-subvention="\d" data-lv2="'.$allemand.'"/', $html);
        $this->assertMatchesRegularExpression('/value="'.$sans.'" data-subvention="\d" data-lv2=""/', $html);
    }
}
