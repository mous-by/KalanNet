<?php

namespace Tests\Integration;

use App\Support\Modulaire\DocumentsModulaires;
use Illuminate\Support\Facades\DB;

/** Formation modulaire : filtres immédiats des listes, titre et nom du Directeur des études sur le résultat de module. */
class ModulaireFiltresSignatureTest extends IntegrationTestCase
{
    use PreparationModulaire;

    public function test_les_pages_ont_leur_filtre_et_expliquent_le_transfert(): void
    {
        // Plus de 5 apprenants : le filtre apparaît dans la saisie des notes.
        $annee = DB::table('eleve')->where('id_eleve', reset($this->eleves))->value('id_annee');
        foreach (['Dado', 'Fanta', 'Issa'] as $prenom) {
            DB::table('eleve')->insert([
                'nom_eleve' => 'ZTEST', 'prenom_eleve' => $prenom, 'genre_eleve' => 'M', 'lieu_naiss' => 'Ségou', 'image' => '',
                'cas_social' => 0, 'date_inscription' => now()->toDateString(), 'id_classe' => $this->classe->id_classe,
                'id_annee' => $annee, 'id_ecole' => $this->ecole,
            ]);
        }

        $this->get("/modulaire/classes/{$this->classe->id_classe}")->assertOk()
            ->assertSee('data-filtre-module', false)
            ->assertSee('Un apprenant a quitté l\'établissement (transfert) ?', false);
        $this->get($this->url($this->m1))->assertOk()
            ->assertSee('data-filtre-liste=".ligne-apprenant"', false)
            ->assertSee('data-filtre-texte="Fanta ZTEST', false);
        $this->get("/modulaire/classes/{$this->classe->id_classe}/formateurs")->assertOk();
        $this->get('/modulaire/anciens')->assertOk();
        $this->get('/modulaire/frais-correction')->assertOk();
        $this->get('/modulaire/classes')->assertOk();
    }

    public function test_titre_et_nom_du_directeur_des_etudes_reglables(): void
    {
        $doc = fn () => (new DocumentsModulaires($this->classe->fresh()))->entete();

        // Rien de réglé : le titre par défaut, sans nom (comme avant).
        $this->assertSame('Le Directeur des études', $doc()['de_titre']);
        $this->assertSame('', $doc()['de_nom']);

        $this->put('/configuration/modulaire/signataire', ['de_titre' => 'La Directrice des études', 'de_nom' => 'Aminata Diarra'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('La Directrice des études', $doc()['de_titre']);
        $this->assertSame('Aminata Diarra', $doc()['de_nom']);
        $this->get('/configuration/modulaire')->assertOk()->assertSee('Aminata Diarra');

        $html = view('pdf.modulaire.resultat_module', [
            'e' => $doc(), 'titre' => 'Résultat', 'module' => $this->m1, 'lignes' => collect(),
            'libelles' => \App\Support\Modulaire\CalculModulaire::LIBELLES, 'rubriques' => \App\Support\Modulaire\Rubriques::LIBELLES,
            'doc' => new DocumentsModulaires($this->classe->fresh()),
        ])->render();
        $this->assertStringContainsString('La Directrice des études', $html);
        $this->assertStringContainsString('<b>Aminata Diarra</b>', $html);
        $this->get("/modulaire/classes/{$this->classe->id_classe}/documents/modules/{$this->m1->id_module}")->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Vidé : retour au titre par défaut, sans nom.
        $this->put('/configuration/modulaire/signataire', ['de_titre' => '', 'de_nom' => ''])->assertRedirect();
        $this->assertSame('Le Directeur des études', $doc()['de_titre']);
        $this->assertSame('', $doc()['de_nom']);
    }

    public function test_enregistrement_automatique_et_passage_au_module_suivant(): void
    {
        // Saisie du module 1 : lien vers le module 2 et liste des modules de la cohorte (1re puis 2e année).
        $this->get($this->url($this->m1))->assertOk()
            ->assertSee('data-etat-enregistrement', false)
            ->assertSee('Module suivant : 2', false)
            ->assertSeeInOrder(['Module 1 – Module test 1', 'Module 2 – Module test 2', 'Module 3 – Module test 3'], false);
        // Dernier module : un lien vers le précédent, plus de « suivant ».
        $this->get($this->url($this->m3))->assertOk()
            ->assertSee(route('modulaire.saisie', [$this->classe->id_classe, $this->m2->id_module]), false)
            ->assertDontSee('Module suivant :', false);

        // Envoi automatique (JSON) : rien ne recharge la page, la ligne reçoit le résultat recalculé.
        $id = $this->eleves['Awa'];
        $r = $this->postJson($this->url($this->m1, 'notes'), ['session' => 1, 'notes' => [$id => '72.5']])->assertOk()
            ->assertJsonStructure(['message', 'heure', 'resultats' => [$id => ['session1', 'session2', 'observation', 'libelle']]]);
        $this->assertEquals(72.5, $r->json("resultats.{$id}.session1"));

        // Note fausse : erreur lisible, rien d'enregistré.
        $this->postJson($this->url($this->m1, 'notes'), ['session' => 1, 'notes' => [$id => 140]])->assertStatus(422);
        $this->assertEquals(72.5, $this->resultat('Awa', $this->m1)['session1']);

        // Le formulaire classique continue de rediriger.
        $this->saisir($this->m1, 1, ['Bakary' => 50])->assertRedirect();
    }

    public function test_un_enseignant_ne_change_pas_la_signature(): void
    {
        $enseignant = \App\Models\User::withoutGlobalScopes()->where('idEcole', $this->ecole)->where('droit', 'Enseignant')->where('statut', 1)->whereNotNull('id_enseignant')->first();
        DB::table('user_permission')->where('user_id', $enseignant->idUtilisateur)->delete();
        $this->actingAs($enseignant)->withSession(['idEcole' => $this->ecole])
            ->put('/configuration/modulaire/signataire', ['de_titre' => 'Pirate', 'de_nom' => 'X'])->assertForbidden();
        $this->assertNotSame('Pirate', DB::table('ecole')->where('idEcole', $this->ecole)->value('modulaire_de_titre'));
    }
}
