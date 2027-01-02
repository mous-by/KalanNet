<?php

namespace Tests\Integration;

use App\Http\Middleware\Api\EnsureActiveSubscriptionApi;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * Notes envoyées par l'application mobile (toute la liste) : une case vide
 * n'efface jamais une note, une note inchangée n'est pas réécrite et reste validée.
 */
class SaisieNotesMobileTest extends IntegrationTestCase
{
    public function test_case_vide_et_note_inchangee_ne_touchent_a_rien(): void
    {
        $this->withoutMiddleware([EnsureActiveSubscriptionApi::class]);
        $idEvaluation = (int) DB::table('ligne_evaluation')->orderByDesc('id_ligneEvaluation')->value('id_evaluation');
        $lignes = DB::table('ligne_evaluation')->where('id_evaluation', $idEvaluation)->orderBy('id_ligneEvaluation')->limit(2)->get();
        if ($lignes->count() < 2) {
            $this->markTestSkipped('Aucune évaluation de deux élèves dans la base locale.');
        }
        $ecole = (int) DB::table('classe')->where('id_classe', $lignes[0]->id_classe)->value('idEcole');
        $admin = $this->adminComplet($ecole);
        [$a, $b] = [$lignes[0]->id_ligneEvaluation, $lignes[1]->id_ligneEvaluation];
        DB::table('ligne_evaluation')->whereIn('id_ligneEvaluation', [$a, $b])->update(['validation_status' => 'valide', 'validated_by' => $admin->idUtilisateur]);
        DB::table('ligne_evaluation')->where('id_ligneEvaluation', $a)->update(['note' => 12]);
        DB::table('ligne_evaluation')->where('id_ligneEvaluation', $b)->update(['note' => 8]);
        $ligne = fn ($id) => DB::table('ligne_evaluation')->where('id_ligneEvaluation', $id)->first();

        Sanctum::actingAs(User::withoutGlobalScopes()->find($admin->idUtilisateur));
        // Écran ouvert avant la saisie de A sur le web : A vide, B inchangée.
        $this->putJson("/api/v1/evaluations/{$idEvaluation}/notes", ['id_ligneEvaluation' => [$a, $b], 'note' => [null, 8]])->assertOk();
        $this->assertSame(12.0, (float) $ligne($a)->note, 'la case vide du téléphone n\'efface pas la note saisie ailleurs');
        $this->assertSame(8.0, (float) $ligne($b)->note);
        $this->assertSame((int) $admin->idUtilisateur, (int) $ligne($b)->validated_by, 'note inchangée : non réécrite');

        $this->putJson("/api/v1/evaluations/{$idEvaluation}/notes", ['id_ligneEvaluation' => [$a], 'note' => [15]])->assertOk();
        $this->assertSame(15.0, (float) $ligne($a)->note, 'une note modifiée est bien enregistrée');
    }
}
