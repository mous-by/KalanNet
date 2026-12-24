<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Support\Modulaire\DocumentsModulaires;
use App\Support\Modulaire\ResultatsCohorte;
use Illuminate\Support\Facades\DB;

/** Formation modulaire, lot 8 : changement de groupe ou de promotion sans perdre les modules validés. */
class ChangementCohorteTest extends IntegrationTestCase
{
    use PreparationModulaire;

    public function test_les_modules_valides_suivent_l_apprenant(): void
    {
        $this->saisir($this->m1, 1, ['Awa' => 75, 'Bakary' => 40, 'Coumba' => 65])->assertSessionHasNoErrors();
        $this->post($this->url($this->m1, 'arreter'), ['session' => 1])->assertSessionHasNoErrors();

        $b = Classe::withoutGlobalScopes()->create([
            'nom_classe' => 'TBT TST 2025 G2', 'idEcole' => $this->ecole, 'ordreEnseignement' => 'secondairetechniqueetprofessionnel',
            'mode_evaluation' => 'modulaire', 'id_cycle' => $this->classe->id_cycle, 'id_filiere' => $this->classe->id_filiere, 'promotion' => 2025, 'groupe' => 'G2',
        ]);
        $this->get("/modulaire/classes/{$this->classe->id_classe}")->assertOk()->assertSee('Changer un apprenant de groupe ou de promotion');
        foreach (['Awa', 'Bakary'] as $prenom) {
            $this->post("/modulaire/classes/{$this->classe->id_classe}/changer-cohorte", ['id_eleve' => $this->eleves[$prenom], 'id_cible' => $b->id_classe])
                ->assertRedirect("/modulaire/classes/{$b->id_classe}");
        }
        // Une cohorte d'une autre filière est refusée.
        $this->post("/modulaire/classes/{$this->classe->id_classe}/changer-cohorte", ['id_eleve' => $this->eleves['Coumba'], 'id_cible' => 999999999])->assertSessionHasErrors('id_cible');

        $r = new ResultatsCohorte($b->fresh());
        $awa = $r->resultat($this->eleves['Awa'], $this->m1->id_module);
        $this->assertSame(['valide', true, 75.0], [$awa['observation'], $awa['acquis'], $awa['retenue']]);
        // Awa n'est pas convoquée dans sa nouvelle cohorte ; Bakary repasse le module.
        $this->assertSame([$this->eleves['Bakary']], $r->convoques($this->m1->id_module, 1, [$this->eleves['Awa'], $this->eleves['Bakary']]));

        $this->post("/modulaire/classes/{$b->id_classe}/modules/{$this->m1->id_module}/notes", ['session' => 1, 'notes' => [$this->eleves['Bakary'] => 70]])->assertSessionHasNoErrors();
        $bakary = (new ResultatsCohorte($b->fresh()))->resultat($this->eleves['Bakary'], $this->m1->id_module);
        $this->assertSame([40.0, 70.0, 70.0, 'valide'], [$bakary['session1'], $bakary['session2'], $bakary['retenue'], $bakary['observation']]);

        // Relevé d'Awa dans la nouvelle cohorte : le module acquis y figure.
        $doc = new DocumentsModulaires($b->fresh());
        $releve = $doc->releve($doc->apprenants->firstWhere('id_eleve', $this->eleves['Awa']), false);
        $this->assertSame([$this->m1->id_module], $releve['lignes']->pluck('module.id_module')->all());
        $this->assertTrue($releve['lignes'][0]['acquis']);
        $this->get("/modulaire/classes/{$b->id_classe}/documents/releves/notes/{$this->eleves['Awa']}")->assertOk();
        $this->get("/modulaire/classes/{$b->id_classe}/modules/{$this->m1->id_module}")->assertOk()->assertSee('Acquis (cohorte précédente)');
    }
}
