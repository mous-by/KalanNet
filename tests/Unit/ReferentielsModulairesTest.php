<?php

namespace Tests\Unit;

use App\Support\Modulaire\Referentiels;
use PHPUnit\Framework\TestCase;

class ReferentielsModulairesTest extends TestCase
{
    public function test_plages_de_numeros(): void
    {
        $this->assertSame('3 à 7, 29, 35 à 37', Referentiels::plages([29, 3, 4, 5, 6, 7, 35, 36, 37]));
        $this->assertSame('3, 4', Referentiels::plages([4, 3]));
        $this->assertSame('31', Referentiels::plages([31]));
    }

    public function test_anomalies_numeros_absents_et_intitules_repetes(): void
    {
        $modules = [
            ['numero' => 1, 'intitule' => 'Métier'],
            ['numero' => 3, 'intitule' => 'Recherche d’emploi'],
            ['numero' => 4, 'intitule' => 'recherche d’emploi '],
        ];
        $this->assertSame(['Numéro absent de la liste : 2.', 'Modules 3 et 4 : même intitulé.'], Referentiels::anomalies($modules));
        $this->assertSame([], Referentiels::anomalies([['numero' => 1, 'intitule' => 'A'], ['numero' => 2, 'intitule' => 'B']]));
    }

    public function test_fichier_ifp_segou(): void
    {
        $donnees = json_decode(file_get_contents(__DIR__.'/../../resources/data/referentiels/ifp_segou.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(9, $donnees['filieres']);
        $this->assertSame(339, array_sum(array_map(fn ($f) => count($f['modules']), $donnees['filieres'])));
        foreach ($donnees['filieres'] as $f) {
            $numeros = array_column($f['modules'], 'numero');
            $this->assertSame(count($numeros), count(array_unique($numeros)), "Numéros en double dans {$f['code']}");
        }
    }
}
