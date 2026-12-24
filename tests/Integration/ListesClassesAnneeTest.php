<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Support\ClassesAnnee;
use Illuminate\Support\Facades\DB;

/**
 * Listes déroulantes de classes : les cohortes modulaires d'une promotion sortie ne sont plus proposées pour
 * l'année affichée ; une classe déjà choisie reste ; les classes classiques ne changent pas.
 */
class ListesClassesAnneeTest extends IntegrationTestCase
{
    public function test_cohortes_sorties_retirees_des_listes(): void
    {
        $ecole = (int) DB::table('ecole')->where('formation_modulaire', 1)->whereExists(fn ($q) => $q->from('classe as c')
            ->whereColumn('c.idEcole', 'ecole.idEcole')->where('c.mode_evaluation', Classe::MODE_MODULAIRE)->where('c.promotion', '<=', 2016)
            ->whereExists(fn ($e) => $e->from('eleve')->whereColumn('eleve.id_classe', 'c.id_classe')))->value('idEcole');
        if (!$ecole) {
            $this->markTestSkipped('Aucune école modulaire avec une ancienne promotion.');
        }
        $sortie = Classe::where('idEcole', $ecole)->where('mode_evaluation', Classe::MODE_MODULAIRE)->where('promotion', '<=', 2016)
            ->whereExists(fn ($e) => $e->from('eleve')->whereColumn('eleve.id_classe', 'classe.id_classe'))->first();

        $admin = $this->adminComplet($ecole);
        $session = ['idEcole' => $ecole];

        $html = $this->actingAs($admin)->withSession($session)->get('/pedagogie/timetable')->assertOk()->getContent();
        $this->assertStringNotContainsString('value="' . $sortie->id_classe . '"', $html);

        foreach (['/eleves/dossiers', '/enseignants/presences', '/fournitures', '/eleves/photos', '/inscriptions', '/finances/planifications'] as $url) {
            $reponse = $this->actingAs($admin)->withSession($session)->get($url);
            $this->assertContains($reponse->status(), [200, 302, 403, 404], $url);
            if ($reponse->status() === 200) {
                $this->assertStringNotContainsString('value="' . $sortie->id_classe . '"', $reponse->getContent(), $url);
            }
        }

        // Configuration › Formation modulaire : promotion sortie masquée, visible avec « toutes ».
        $config = $this->actingAs($admin)->withSession($session)->get('/configuration/modulaire')->assertOk();
        $config->assertDontSee('>'.e($sortie->nom_classe).'<', false)->assertSee('masquée(s)');
        $this->actingAs($admin)->withSession($session)->get('/configuration/modulaire?annee=toutes')->assertOk()->assertSee(e($sortie->nom_classe), false);

        // Classe déjà choisie : gardée.
        $toutes = Classe::where('idEcole', $ecole)->get();
        $this->assertTrue(ClassesAnnee::pourListe($toutes, $sortie->id_classe)->contains('id_classe', $sortie->id_classe));
        $this->assertFalse(ClassesAnnee::pourListe($toutes)->contains('id_classe', $sortie->id_classe));
        // Pour l'année de sa promotion, elle est proposée.
        $anneePromo = DB::table('anneescolaire')->whereYear('date_debut', $sortie->promotion)->value('id_anneeScolaire');
        if ($anneePromo) {
            $this->assertTrue(ClassesAnnee::pourListe($toutes, null, $anneePromo)->contains('id_classe', $sortie->id_classe));
        }
    }

    public function test_ecole_classique_inchangee(): void
    {
        $ecole = (int) DB::table('classe')->whereNull('mode_evaluation')->orWhere('mode_evaluation', '!=', Classe::MODE_MODULAIRE)->value('idEcole');
        $classes = Classe::where('idEcole', $ecole)->where(fn ($q) => $q->whereNull('mode_evaluation')->orWhere('mode_evaluation', '!=', Classe::MODE_MODULAIRE))->get();
        $this->assertSame($classes->pluck('id_classe')->all(), ClassesAnnee::pourListe($classes)->pluck('id_classe')->all());
    }
}
