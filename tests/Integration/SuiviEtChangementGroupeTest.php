<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Support\Modulaire\ResultatsCohorte;
use App\Support\Modulaire\SuiviCohorte;
use Illuminate\Support\Facades\DB;

/** Formation modulaire : suivi « à faire » des modules d'une cohorte et changement de cohorte de plusieurs apprenants. */
class SuiviEtChangementGroupeTest extends IntegrationTestCase
{
    use PreparationModulaire;

    private function suivi(): array
    {
        $classe = $this->classe->fresh();
        $r = new ResultatsCohorte($classe);
        $ids = ResultatsCohorte::apprenants($classe)->pluck('id_eleve');
        $affectes = DB::table('affectations_modules')->where('id_classe', $classe->id_classe)->pluck('id_module')->flip();

        return $r->modules->mapWithKeys(fn ($m) => [$m->numero => SuiviCohorte::etat($r, $m, $ids, isset($affectes[$m->id_module]), 2)])->all();
    }

    public function test_suivi_des_modules_de_la_cohorte(): void
    {
        $enseignant = (int) DB::table('enseignants')->where('id_ecole', $this->ecole)->value('id_enseignant');
        DB::table('affectations_modules')->insert(['id_ecole' => $this->ecole, 'id_classe' => $this->classe->id_classe, 'id_module' => $this->m2->id_module, 'id_enseignant' => $enseignant]);

        $s = $this->suivi();
        $this->assertSame(['sans_formateur', 'a_commencer', 'sans_formateur'], [$s[1]['suivi'], $s[2]['suivi'], $s[3]['suivi']]);
        // Module de 2e année : pas encore attendu d'une promotion en 1re année.
        $r = new ResultatsCohorte($this->classe->fresh());
        $this->assertSame('a_commencer', SuiviCohorte::etat($r, $this->m3, collect(array_values($this->eleves)), false, 1)['suivi']);

        $this->saisir($this->m1, 1, ['Awa' => 75])->assertSessionHasNoErrors();
        $s = $this->suivi();
        $this->assertSame(['en_saisie', 1, 3], [$s[1]['suivi'], $s[1]['saisies'], $s[1]['attendues']]);

        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => 40], ['Coumba'])->assertSessionHasNoErrors();
        $this->assertSame('a_arreter', $this->suivi()[1]['suivi']);
        $this->get("/modulaire/classes/{$this->classe->id_classe}")->assertOk()->assertSee('À faire')->assertSee('à arrêter')->assertSee('Affecter les formateurs');
        $this->get('/modulaire/classes?annee=toutes')->assertOk()->assertSee('session(s) à arrêter ou en saisie')->assertSee('module(s) sans formateur');

        $this->post($this->url($this->m1, 'arreter'), ['session' => 1])->assertSessionHasNoErrors();
        $this->assertSame('arrete', $this->suivi()[1]['suivi']);
    }

    public function test_tableau_de_bord_memorise_mais_a_jour(): void
    {
        $ligne = fn () => \App\Support\Modulaire\TableauDeBord::avancement($this->ecole)->firstWhere('id', $this->classe->id_classe);
        $this->assertSame(0, $ligne()['evalues']);
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => 70])->assertSessionHasNoErrors();
        $this->assertSame([1, 2, 1], [$ligne()['evalues'], $ligne()['valides'], $ligne()['ouvertes']]);
        // Note retirée dans une session ouverte (case vidée : « effacer ») : le calcul mémorisé suit.
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => ''], [], ['effacer' => [$this->eleves['Bakary'] => 1]])->assertSessionHasNoErrors();
        $this->assertSame(1, $ligne()['valides']);
    }

    public function test_changement_de_cohorte_en_groupe(): void
    {
        $cree = fn (string $nom, int $idFiliere) => Classe::withoutGlobalScopes()->create([
            'nom_classe' => $nom, 'idEcole' => $this->ecole, 'ordreEnseignement' => 'secondairetechniqueetprofessionnel',
            'mode_evaluation' => 'modulaire', 'id_cycle' => $this->classe->id_cycle, 'id_filiere' => $idFiliere, 'promotion' => 2025,
        ]);
        $b = $cree('TBT TST 2025 G2', $this->classe->id_filiere);
        $autreFiliere = DB::table('filieres')->insertGetId(['id_ecole' => $this->ecole, 'code' => 'TS2', 'nom_filiere' => 'Autre filière test', 'id_cycle' => $this->classe->id_cycle, 'actif' => 1]);
        $c = $cree('TBT TS2 2025', $autreFiliere);
        $url = "/modulaire/classes/{$this->classe->id_classe}/changer-cohorte";

        $this->get("/modulaire/classes/{$this->classe->id_classe}")->assertOk()->assertSee('Changer des apprenants de cohorte')->assertDontSee('TBT TS2 2025');
        // Rien de coché, autre filière, apprenant d'une autre cohorte : refusés.
        $this->post($url, ['id_cible' => $b->id_classe])->assertSessionHasErrors('id_eleves');
        $this->post($url, ['id_eleves' => [$this->eleves['Coumba']], 'id_cible' => $c->id_classe])->assertSessionHasErrors('id_cible');
        $etranger = (int) DB::table('eleve')->where('id_ecole', '!=', $this->ecole)->value('id_eleve');
        $this->post($url, ['id_eleves' => [$this->eleves['Awa'], $etranger], 'id_cible' => $b->id_classe])->assertSessionHasErrors('id_eleves');
        $this->assertSame($this->classe->id_classe, (int) DB::table('eleve')->where('id_eleve', $this->eleves['Awa'])->value('id_classe'));

        $this->post($url, ['id_eleves' => [$this->eleves['Awa'], $this->eleves['Bakary']], 'id_cible' => $b->id_classe])
            ->assertSessionHasNoErrors()->assertRedirect("/modulaire/classes/{$this->classe->id_classe}#changement");
        $this->assertSame([$b->id_classe, $b->id_classe, $this->classe->id_classe],
            array_map(fn ($p) => (int) DB::table('eleve')->where('id_eleve', $this->eleves[$p])->value('id_classe'), ['Awa', 'Bakary', 'Coumba']));

        // « Filière à préciser » : toutes les cohortes sont proposées, et les inscriptions suivent.
        $nr = DB::table('filieres')->insertGetId(['id_ecole' => $this->ecole, 'code' => 'NR', 'nom_filiere' => 'Filière à préciser', 'id_cycle' => $this->classe->id_cycle, 'actif' => 1]);
        $n = $cree('TBT NR 2025', $nr);
        DB::table('eleve')->where('id_eleve', $this->eleves['Coumba'])->update(['id_classe' => $n->id_classe]);
        $annee = (int) DB::table('eleve')->where('id_eleve', $this->eleves['Coumba'])->value('id_annee');
        DB::table('ligne_inscription')->insert(['id_eleve' => $this->eleves['Coumba'], 'id_classe' => $n->id_classe, 'id_annee' => $annee, 'date_inscription' => now()->toDateString()]);
        $this->get("/modulaire/classes/{$n->id_classe}")->assertOk()->assertSee('la filière n\'était pas connue', false)->assertSee('TBT TS2 2025');
        $this->post("/modulaire/classes/{$n->id_classe}/changer-cohorte", ['id_eleves' => [$this->eleves['Coumba']], 'id_cible' => $c->id_classe])
            ->assertSessionHasNoErrors()->assertRedirect("/modulaire/classes/{$c->id_classe}");
        $this->assertSame($c->id_classe, (int) DB::table('eleve')->where('id_eleve', $this->eleves['Coumba'])->value('id_classe'));
        $this->assertSame($c->id_classe, (int) DB::table('ligne_inscription')->where('id_eleve', $this->eleves['Coumba'])->value('id_classe'));
    }
}
