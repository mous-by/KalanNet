<?php

namespace Tests\Unit;

use App\Support\Modulaire\CalculModulaire as C;
use App\Support\Modulaire\Mentions;
use App\Support\Modulaire\ReglesModulaires as R;
use App\Support\Modulaire\Rubriques;
use PHPUnit\Framework\TestCase;

/** Exemples tirés des documents de l'IFP de Ségou et des réponses du Directeur des Études. */
class CalculModulaireTest extends TestCase
{
    public function test_note_retenue_par_defaut_est_la_meilleure_des_deux_colonnes(): void
    {
        $this->assertSame(55.0, C::noteRetenue([1 => 55, 2 => 40]));
        $this->assertSame(64.0, C::noteRetenue([1 => 47, 2 => 64]));
        // La 3e session écrase la colonne 2 ; la meilleure des deux colonnes reste retenue.
        $this->assertSame(50.0, C::noteRetenue([1 => 50, 2 => 58, 3 => 45]));
        $this->assertSame(70.0, C::noteRetenue([1 => 40, 2 => 52, 3 => 70]));
        $this->assertSame(55.0, C::noteRetenue([1 => 55, 2 => null]));
    }

    public function test_note_retenue_derniere_session_si_l_ecole_le_choisit(): void
    {
        $this->assertSame(40.0, C::noteRetenue([1 => 55, 2 => 40], R::DERNIERE));
        $this->assertSame(0.0, C::noteRetenue([1 => 55, 2 => null], R::DERNIERE));
    }

    public function test_note_retenue_cas_communs(): void
    {
        $this->assertSame(65.0, C::noteRetenue([1 => 65]));
        $this->assertSame(64.0, C::noteRetenue([1 => 47, 2 => 64]));
        $this->assertSame(43.0, C::noteRetenue([1 => 0, 2 => 43]));
        // 3e session : elle remplace la colonne 2.
        $this->assertSame(70.0, C::noteRetenue([1 => 40, 2 => 52, 3 => 70]));
        $this->assertSame(70.0, C::noteRetenue([3 => 70, 1 => 40, 2 => 52]));
        $this->assertNull(C::noteRetenue([]));
    }

    public function test_absent_vaut_zero(): void
    {
        $this->assertSame(0.0, C::noteRetenue([1 => ['note' => null, 'absent' => true]]));
        $this->assertSame(0.0, C::noteRetenue([1 => null]));
    }

    public function test_deux_colonnes_du_document(): void
    {
        $this->assertSame(['session1' => 40.0, 'session2' => 70.0], C::colonnes([1 => 40, 2 => 52, 3 => 70]));
        $this->assertSame(['session1' => 65.0, 'session2' => null], C::colonnes([1 => 65]));
        $this->assertSame(['session1' => null, 'session2' => null], C::colonnes([]));
    }

    public function test_observation(): void
    {
        $this->assertSame(C::VALIDE, C::observation(60, 60, true));
        $this->assertSame(C::VALIDE, C::observation(100, 60, true));
        $this->assertSame(C::SESSION, C::observation(59.99, 60, true));
        $this->assertSame(C::SESSION, C::observation(0, 60, true));
        $this->assertSame(C::SESSION, C::observation(null, 60, true));
        $this->assertSame(C::NON_EVALUE, C::observation(null, 60, false));
        // Seuil propre au module.
        $this->assertSame(C::SESSION, C::observation(65, 70, true));
    }

    public function test_moyenne_promotion_aa_2025(): void
    {
        // 7 modules évalués, même rubrique : la moyenne pondérée égale la moyenne simple des captures.
        $p = Rubriques::coefficient(Rubriques::PARTICULIERE);
        $marama = [65, 66, 43, 70, 52, 60, null];
        $modules = array_map(fn ($n) => ['note' => $n, 'coefficient' => $p, 'evalue' => true], $marama);
        $this->assertSame(50.86, C::moyenne($modules));

        $diarra = [65, null, null, null, null, null, null];
        $modules = array_map(fn ($n) => ['note' => $n, 'coefficient' => $p, 'evalue' => true], $diarra);
        $this->assertSame(9.29, C::moyenne($modules));
    }

    public function test_moyenne_ponderee_et_modules_non_evalues(): void
    {
        $modules = [
            ['note' => 80, 'coefficient' => 3.0, 'evalue' => true],
            ['note' => 50, 'coefficient' => 1.5, 'evalue' => true],
            ['note' => null, 'coefficient' => 3.0, 'evalue' => false],
        ];
        // Par défaut, moyenne simple : (80 + 50) ÷ 2 = 65.
        $this->assertSame(65.0, C::moyenne($modules));
        // Pondérée si l'école le choisit : (80×3 + 50×1,5) ÷ 4,5 = 70.
        $this->assertSame(70.0, C::moyenne($modules, true));
        $this->assertNull(C::moyenne([['note' => null, 'coefficient' => 3.0, 'evalue' => false]]));
    }

    public function test_coefficients_des_rubriques(): void
    {
        $this->assertSame(3.0, Rubriques::coefficient('particuliere'));
        $this->assertSame(1.5, Rubriques::coefficient('generale'));
        $this->assertSame(1.5, Rubriques::coefficient('transversale'));
        $this->assertSame(1.5, Rubriques::coefficient('disciplinaire'));
        $this->assertSame(3.0, Rubriques::coefficient(null));
    }

    public function test_coefficients_reglables_par_ecole(): void
    {
        $r = new R(R::MEILLEURE, R::PONDEREE, ['particuliere' => 2, 'disciplinaire' => 1]);
        $this->assertSame(2.0, $r->coefficient('particuliere'));
        $this->assertSame(1.5, $r->coefficient('generale'));
        $this->assertSame(1.5, $r->coefficient('transversale'));
        $this->assertSame(1.0, $r->coefficient('disciplinaire'));
        $this->assertFalse($r->parDefaut());
        $this->assertTrue((new R())->parDefaut());
    }

    public function test_mentions_des_captures(): void
    {
        $attendu = [
            [84.61, 'Très Bien'], [80.32, 'Très Bien'], [79.04, 'Bien'], [70.43, 'Bien'],
            [69.86, 'Assez Bien'], [66.29, 'Assez Bien'], [50.86, 'Passable'], [32.29, 'Faible'],
            [30.00, 'Faible'], [26.43, 'Médiocre'], [9.29, 'Nul'],
        ];
        foreach ($attendu as [$moyenne, $mention]) {
            $this->assertSame($mention, Mentions::pour($moyenne), "moyenne $moyenne");
        }
    }

    public function test_bornes_du_bareme_sur_20(): void
    {
        $this->assertSame('Excellent', Mentions::pour(90.0));
        $this->assertSame('Très Bien', Mentions::pour(89.99));
        $this->assertSame('Insuffisant', Mentions::pour(40.0));
        $this->assertSame('Faible', Mentions::pour(39.99));
        $this->assertSame('Mal', Mentions::pour(10.0));
        $this->assertSame('Nul', Mentions::pour(0.0));
        $this->assertNull(Mentions::pour(null));
    }

    public function test_frais_de_correction_par_copie_ponderee(): void
    {
        $f = \App\Support\Modulaire\FraisCorrection::class;
        // 10 copies d'un module particulier (×3) à 475 F le point d'indice ; 10 copies disciplinaires (×1,5).
        $this->assertSame(14250, $f::montant($f::INDICE, 475, 10, 3.0));
        $this->assertSame(7125, $f::montant($f::INDICE, 475, 10, 1.5));
        // Par copie simple : le coefficient ne compte pas.
        $this->assertSame(4750, $f::montant($f::COPIE, 475, 10, 3.0));
    }
}
