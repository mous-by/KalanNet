<?php

namespace Tests\Integration;

use App\Models\User;

/** Liste « Notes & Évaluations » du SupAdmin sans école choisie : limitée aux évaluations en cours (sinon des millions de lignes). */
class ListeEvaluationsSupAdminTest extends IntegrationTestCase
{
    public function test_sans_ecole_la_periode_est_ramenee_a_en_cours(): void
    {
        $supAdmin = User::withoutGlobalScopes()->where('droit', 'SupAdmin')->where('statut', 1)->first()
            ?? $this->markTestSkipped('Aucun SupAdmin actif.');

        $debut = microtime(true);
        $this->actingAs($supAdmin)->withSession(['idEcole' => null])
            ->get('/evaluations?periode=tout')
            ->assertOk()
            ->assertSee('seules les évaluations en cours de toutes les écoles sont affichées');
        $this->assertLessThan(30, microtime(true) - $debut, 'La liste du SupAdmin doit rester rapide.');
    }
}
