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

    public function test_la_liste_des_classes_filtre_les_cohortes(): void
    {
        $c = $this->classe->fresh();
        // Une 2e promotion de la même filière : la liste des promotions a un choix à faire.
        \App\Models\Classe::withoutGlobalScopes()->create([
            'nom_classe' => 'TBT TST 2024', 'idEcole' => $this->ecole, 'ordreEnseignement' => $c->ordreEnseignement,
            'mode_evaluation' => 'modulaire', 'id_cycle' => $c->id_cycle, 'id_filiere' => $c->id_filiere, 'promotion' => 2024,
        ]);
        $this->get('/classes?annee='.\App\Support\ClassesAnnee::TOUTES)->assertOk()
            ->assertSee('data-filtre-liste=".ligne-classe"', false)
            ->assertSee('data-filtre-cle="promotion"', false)
            ->assertSee('<option value="2024">Promotion 2024</option>', false)
            ->assertSee('data-filtre-cycle="'.$c->id_cycle.'" data-filtre-filiere="'.$c->id_filiere.'" data-filtre-promotion="'.$c->promotion.'"', false);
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

    public function test_certificat_de_frequentation_et_sa_verification(): void
    {
        $id = $this->eleves['Awa'];
        $this->get("/modulaire/classes/{$this->classe->id_classe}")->assertOk()
            ->assertSee('<option value="frequentation">Certificat de fréquentation</option>', false)
            ->assertSee(route('modulaire.documents.frequentation', [$this->classe->id_classe, '__E__']), false);

        $this->get(route('modulaire.documents.frequentation', [$this->classe->id_classe, $id]))->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        // Un élève hors de la cohorte : refusé.
        $autre = DB::table('eleve')->where('id_ecole', '!=', $this->ecole)->value('id_eleve');
        $this->get(route('modulaire.documents.frequentation', [$this->classe->id_classe, $autre]))->assertNotFound();

        DB::table('eleves_etp')->insert(['id_eleve' => $id, 'id_ecole' => $this->ecole, 'reoriente' => 0, 'pere_prenom' => 'Moussa', 'mere_nom_prenom' => 'Fanta ZTEST']);
        $doc = new DocumentsModulaires($this->classe->fresh());
        $c = $doc->frequentation($id);
        $this->assertTrue($c['femme']);
        // Année de formation plafonnée à la durée du cycle (4 ans ici), jamais en dessous de 1.
        $this->assertGreaterThanOrEqual(1, $c['annee_formation']);
        $this->assertLessThanOrEqual(4, $c['annee_formation']);
        $this->classe->forceFill(['promotion' => 2010])->save();
        $this->assertSame(4, (new DocumentsModulaires($this->classe->fresh()))->frequentation($id)['annee_formation']);
        $this->classe->forceFill(['promotion' => 2025])->save();
        $html = view('pdf.modulaire.frequentation', $c + ['e' => $doc->entete(), 'doc' => $doc])->render();
        $this->assertStringContainsString('Certificat de fréquentation', $html);
        $this->assertStringContainsString('Awa ZTEST', $html);
        $this->assertStringContainsString('Certificat de fréquentation scolaire', $html);
        $this->assertStringContainsString('La nommée', $html);
        $this->assertStringContainsString('Fille de</td><td class="parents">: Moussa et de Fanta ZTEST', $html);
        $this->assertStringContainsString('elle est inscrite sous le numéro', $html);
        $this->assertStringContainsString('de la filière de formation', $html);

        // Code de vérification : reconnu tant que l'apprenant(e) est inscrit(e), refusé après son départ.
        $lien = $c['verification']['lien'];
        $this->assertStringContainsString('/CF-', $lien);
        $this->get($lien)->assertOk()->assertSee('Certificat de fréquentation')->assertSee('Inscrite dans cette classe');
        DB::table('eleve')->where('id_eleve', $id)->update(['etat_dossier' => 1]);
        $this->get($lien)->assertNotFound();
    }

    public function test_une_note_saisie_par_erreur_se_retire(): void
    {
        $awa = $this->eleves['Awa'];
        $bakary = $this->eleves['Bakary'];
        $this->saisir($this->m1, 1, ['Awa' => 70], ['Bakary'])->assertRedirect();
        $note = fn ($id) => DB::table('notes_modules as n')->join('sessions_modules as s', 's.id_session_module', '=', 'n.id_session_module')
            ->where('s.id_classe', $this->classe->id_classe)->where('s.id_module', $this->m1->id_module)->where('n.id_eleve', $id)->first(['n.note', 'n.absent']);

        // Case vide sans « effacer » (page ancienne, autre saisie) : rien n'est retiré.
        $this->assertNotNull($note($awa), 'note saisie');
        $this->postJson($this->url($this->m1, 'notes'), ['session' => 1, 'notes' => [$awa => '']])->assertOk();
        $this->assertNotNull($note($awa), 'case vide sans effacer');

        // Case vidée et « Abs. » décoché par la personne qui saisit : les deux notes sont retirées.
        $this->postJson($this->url($this->m1, 'notes'), ['session' => 1, 'notes' => [$awa => '', $bakary => ''], 'effacer' => [$awa => 1, $bakary => 1]])
            ->assertOk()->assertJsonPath('bilan.retirees', 2);
        $this->assertNull($note($awa));
        $this->assertNull($note($bakary));

        // Session arrêtée : retrait seulement avec le motif, et tracé.
        $this->saisir($this->m1, 1, ['Awa' => 55])->assertRedirect();
        $this->post($this->url($this->m1, 'arreter'))->assertRedirect();
        $this->saisir($this->m1, 1, [], [], ['effacer' => [$awa => 1]])->assertSessionHasErrors('motif');
        $this->assertNotNull($note($awa), 'sans motif');
        $this->saisir($this->m1, 1, [], [], ['effacer' => [$awa => 1], 'motif' => 'Note portée sur le mauvais apprenant'])->assertRedirect();
        $this->assertNull($note($awa));
        $this->assertSame('Note portée sur le mauvais apprenant', DB::table('notes_modules_historique')->orderByDesc('id')->value('motif'));
    }
}
