<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/** Audit de sécurité : un compte d'une école ne lit ni ne modifie une évaluation d'une autre école (web et API). */
class AttaqueEvaluationsTest extends IntegrationTestCase
{
    public function test_evaluation_d_une_autre_ecole_inaccessible(): void
    {
        $etrangere = DB::table('ligne_evaluation as le')->join('classe as c', 'c.id_classe', '=', 'le.id_classe')
            ->where('c.idEcole', 29)->value('le.id_evaluation') ?? $this->markTestSkipped('Pas d\'évaluation dans l\'école 29.');
        $admin = $this->adminComplet(22);
        $this->actingAs($admin)->withSession(['idEcole' => 22]);

        foreach (["/evaluations/{$etrangere}", "/evaluations/{$etrangere}/edit", "/evaluations/{$etrangere}/pdf", "/evaluations/{$etrangere}/programme"] as $url) {
            $this->assertContains($this->get($url)->status(), [403, 404], "Lecture permise : {$url}");
        }
        $this->assertContains($this->put("/evaluations/{$etrangere}", ['notes' => []])->status(), [302, 403, 404, 422]);
        $this->assertContains($this->delete("/evaluations/{$etrangere}")->status(), [403, 404]);
        $this->assertTrue(DB::table('evaluation')->where('id_evaluation', $etrangere)->exists(), 'Évaluation étrangère supprimée !');

        $token = $admin->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $api = fn ($m, $u, $d = []) => $this->withHeader('Authorization', "Bearer {$token}")->json($m, '/api/v1'.$u, $d)->status();
        foreach ([['GET', "/evaluations/{$etrangere}"], ['GET', "/evaluations/{$etrangere}/pdf"], ['POST', "/evaluations/{$etrangere}/validate"],
                  ['POST', "/evaluations/{$etrangere}/note-classe"], ['PUT', "/evaluations/{$etrangere}/notes"], ['PUT', "/evaluations/{$etrangere}/programme"],
                  ['DELETE', "/evaluations/{$etrangere}"]] as [$m, $u]) {
            $this->assertContains($api($m, $u), [403, 404, 422], "API permise : {$m} {$u}");
        }
        $this->assertTrue(DB::table('evaluation')->where('id_evaluation', $etrangere)->exists(), 'Évaluation étrangère supprimée par l\'API !');
    }
}
