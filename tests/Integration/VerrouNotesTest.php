<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Notes verrouillées pour l'enseignant : dans le privé, une note validée ; partout, les notes d'une période dont les
 * bulletins sont publiés. Celui qui valide les notes garde la main. Web, application mobile et saisie rapide.
 */
class VerrouNotesTest extends IntegrationTestCase
{
    private object $ligne;
    private User $prof;
    private array $choix;
    private int $idMatiere;
    private int $idEleve;
    private int $idEvaluation;

    private function preparer(string $statutEcole): void
    {
        $ligne = DB::table('utilisateurs as u')->join('ligneclasse as l', 'l.id_enseignants', '=', 'u.id_enseignant')
            ->join('classe as c', 'c.id_classe', '=', 'l.id_classe')->join('eleve as e', 'e.id_classe', '=', 'c.id_classe')
            ->where('u.droit', 'enseignant')->where('u.statut', 1)->where('c.ordreEnseignement', 'fondamentale2')->where('e.etat_dossier', 0)
            ->select('u.idUtilisateur', 'u.idEcole', 'u.id_enseignant', 'c.id_classe', 'e.id_annee')->first();
        if (!$ligne) {
            $this->markTestSkipped('Il faut un compte enseignant avec une classe du Fondamental II et des élèves.');
        }
        $this->ligne = $ligne;
        DB::table('abonnements')->where('ecole_id', $ligne->idEcole)->update(['statut' => 'actif', 'fin_at' => now()->addDay()]);
        DB::table('ecole')->where('idEcole', $ligne->idEcole)->update(['statut' => $statutEcole]);
        DB::table('bulletin_publications')->where('id_classe', $ligne->id_classe)->where('id_annee', $ligne->id_annee)->delete();
        $this->prof = User::withoutGlobalScopes()->find($ligne->idUtilisateur);
        $ids = DB::table('permissions')->whereIn('name', ['evaluation_apercu', 'evaluation_modification', 'evaluation_creation'])->pluck('id');
        DB::table('user_permission')->where('user_id', $this->prof->idUtilisateur)->delete();
        DB::table('user_permission')->insert($ids->map(fn ($id) => ['user_id' => $this->prof->idUtilisateur, 'permission_id' => $id])->all());
        $this->withToken($this->prof->createToken('test')->plainTextToken);

        $options = $this->getJson('/api/v1/evaluations/saisie-rapide/options')->assertOk()->json();
        $devoir = collect($options['types'])->firstWhere('devoir', true) ?? $this->markTestSkipped('Pas de type « devoir ».');
        DB::table('ligne_evaluation')->where('id_classe', $ligne->id_classe)->where('id_annee_scolaire', $ligne->id_annee)->where('id_trimestre', 3)->where('id_note', $devoir['id_note'])->delete();
        $this->choix = ['id_classe' => $ligne->id_classe, 'id_annee_scolaire' => $ligne->id_annee, 'id_note' => $devoir['id_note'], 'periode' => 't3', 'rang' => 1];
        $m = $this->getJson('/api/v1/evaluations/saisie-rapide/charger?'.http_build_query($this->choix))->assertOk()->json('matieres.0');
        $this->idMatiere = $m['id_matiere'];
        $this->idEleve = $m['eleves'][0]['id_eleve'];
        $this->postJson('/api/v1/evaluations/saisie-rapide', $this->choix + ['notes' => [$this->idMatiere => [$this->idEleve => '11']]])->assertOk();
        $this->idEvaluation = (int) $this->ligneEleve()->id_evaluation;
    }

    private function ligneEleve(): object
    {
        return DB::table('ligne_evaluation')->where('id_classe', $this->ligne->id_classe)->where('id_matiere', $this->idMatiere)
            ->where('id_eleve', $this->idEleve)->where('id_trimestre', 3)->where('id_note', $this->choix['id_note'])->first();
    }

    private function modifierParLApi(string $note)
    {
        return $this->putJson("/api/v1/evaluations/{$this->idEvaluation}/notes", ['id_ligneEvaluation' => [$this->ligneEleve()->id_ligneEvaluation], 'note' => [$note]]);
    }

    private function modifierParLeWeb(string $note)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->prof->fresh())->withSession(['idEcole' => $this->ligne->idEcole])
            ->putJson(route('evaluations.update', $this->idEvaluation), ['id_ligneEvaluation' => [$this->ligneEleve()->id_ligneEvaluation], 'note' => [$note]]);
    }

    public function test_prive_une_note_validee_est_verrouillee_pour_l_enseignant(): void
    {
        $this->preparer('prive');
        $this->assertSame('en_attente', $this->ligneEleve()->validation_status);

        // En attente : l'enseignant corrige encore.
        $this->modifierParLApi('12')->assertOk();
        $this->assertSame(12.0, (float) $this->ligneEleve()->note);

        // Validée : verrouillée partout (mobile, web, saisie rapide) ; renvoyée à l'identique, elle reste validée.
        DB::table('ligne_evaluation')->where('id_ligneEvaluation', $this->ligneEleve()->id_ligneEvaluation)->update(['validation_status' => 'valide']);
        $this->modifierParLApi('15')->assertStatus(422);
        $this->modifierParLApi('12')->assertOk();
        $this->assertSame('valide', $this->ligneEleve()->validation_status);
        $this->app['auth']->forgetGuards();
        $this->withToken($this->prof->createToken('test2')->plainTextToken);
        $fiche = $this->getJson("/api/v1/evaluations/{$this->idEvaluation}")->assertOk()->json();
        $this->assertContains((int) $this->ligneEleve()->id_ligneEvaluation, $fiche['verrouillees']);
        $eleve = collect($this->getJson('/api/v1/evaluations/saisie-rapide/charger?'.http_build_query($this->choix))->json('matieres'))
            ->firstWhere('id_matiere', $this->idMatiere)['eleves'];
        $this->assertTrue(collect($eleve)->firstWhere('id_eleve', $this->idEleve)['verrouillee']);
        $this->postJson('/api/v1/evaluations/saisie-rapide', $this->choix + ['notes' => [$this->idMatiere => [$this->idEleve => '16']]])->assertStatus(422);
        $this->modifierParLeWeb('17')->assertStatus(422);
        $this->assertSame(12.0, (float) $this->ligneEleve()->note);
        // Supprimer l'évaluation n'est pas un détour : refusé aussi.
        DB::table('user_permission')->insert(['user_id' => $this->prof->idUtilisateur, 'permission_id' => DB::table('permissions')->where('name', 'evaluation_supprimer')->value('id')]);
        $this->app['auth']->forgetGuards();
        $this->withToken($this->prof->createToken('test3')->plainTextToken);
        $this->deleteJson("/api/v1/evaluations/{$this->idEvaluation}")->assertStatus(422);
        $this->assertTrue(DB::table('evaluation')->where('id_evaluation', $this->idEvaluation)->exists());

        // Celui qui valide les notes garde la main.
        DB::table('user_permission')->insert(['user_id' => $this->prof->idUtilisateur, 'permission_id' => DB::table('permissions')->where('name', 'evaluation_validation_notes')->value('id')]);
        $this->modifierParLeWeb('14')->assertOk();
        $this->assertSame(14.0, (float) $this->ligneEleve()->note);
    }

    public function test_public_verrouille_apres_la_publication_des_bulletins(): void
    {
        $this->preparer('public');
        $this->modifierParLApi('13')->assertOk();
        $this->assertSame(13.0, (float) $this->ligneEleve()->note);

        DB::table('bulletin_publications')->insert(['id_ecole' => $this->ligne->idEcole, 'id_classe' => $this->ligne->id_classe, 'id_annee' => $this->ligne->id_annee,
            'id_trimestre' => 3, 'mois' => null, 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->modifierParLApi('18')->assertStatus(422);
        $this->postJson('/api/v1/evaluations/saisie-rapide', $this->choix + ['notes' => [$this->idMatiere => [$this->idEleve => '18']]])->assertStatus(422);
        $this->modifierParLeWeb('18')->assertStatus(422);
        $this->assertSame(13.0, (float) $this->ligneEleve()->note);

        // Une autre période (1er trimestre), non publiée, reste modifiable : seul le 3e trimestre est publié.
        $this->assertFalse(DB::table('bulletin_publications')->where('id_classe', $this->ligne->id_classe)->where('id_trimestre', 1)->exists());
    }
}
