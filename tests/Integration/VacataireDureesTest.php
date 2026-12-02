<?php

namespace Tests\Integration;

use App\Http\Controllers\TeacherSalaryController;
use App\Models\Enseignant;
use App\Support\Duree;
use Illuminate\Support\Facades\DB;

/**
 * Vacataire (VCT) payé à l'heure : séances de 10, 30, 40, 45 min… comptées
 * exactement, montant arrondi au franc, durées affichées en minutes.
 */
class VacataireDureesTest extends IntegrationTestCase
{
    public function test_seances_courtes_comptees_exactement_et_payees_au_franc(): void
    {
        $admin = $this->adminComplet(1);
        $ligne = DB::table('ligneclasse')->join('classe', 'classe.id_classe', '=', 'ligneclasse.id_classe')
            ->where('classe.idEcole', 1)->whereNotNull('ligneclasse.id_enseignants')->select('ligneclasse.*')->first();
        DB::table('enseignants')->where('id_enseignant', $ligne->id_enseignants)
            ->update(['type_contrat_enseignant' => 'VCT', 'prix_heure' => 1500, 'nombre_heure' => 0]);
        $annee = (int) DB::table('anneescolaire')->where('date_debut', '<=', '2026-11-10')->where('date_fin', '>=', '2026-11-10')->value('id_anneeScolaire');
        DB::table('presences')->where('id_enseignant', $ligne->id_enseignants)->whereBetween('date_presence', ['2026-11-01', '2026-11-30'])->delete();

        // Une journée d'anglais : 3 séances de 10 min et une de 45 min.
        $this->actingAs($admin)->withSession(['idEcole' => 1])->post('/enseignants/presences', [
            'id_enseignant' => $ligne->id_enseignants, 'id_classe' => $ligne->id_classe, 'date_presence' => '2026-11-10',
            'nombre_heure' => '1.2501', 'id_trimestre' => 1, 'id_anneeScolaire' => $annee,
            'lecons' => [
                ['titre' => 'Greetings', 'nombre_heure' => '0.1667'],
                ['titre' => 'Colours', 'nombre_heure' => '0.1667'],
                ['titre' => 'Numbers', 'nombre_heure' => '0.1667'],
                ['titre' => 'Song', 'nombre_heure' => '0.75'],
            ],
        ])->assertSessionHasNoErrors();
        $presence = DB::table('presences')->where('id_enseignant', $ligne->id_enseignants)->where('date_presence', '2026-11-10')->first();
        $this->assertEqualsWithDelta(1.2501, (float) $presence->nombre_heure, 0.00001, '10 min = 0,1667 h, pas 0,17 h');
        DB::table('presences')->where('id_presence', $presence->id_presence)->update(['valide' => 1]);

        $controleur = new class extends TeacherSalaryController {
            public function ligne(Enseignant $e, array $f, array $p): array { return $this->salaryRow($e, $f, $p); }
        };
        $row = $controleur->ligne(Enseignant::withoutGlobalScopes()->find($ligne->id_enseignants),
            ['source' => 'presence', 'annee' => '2026', 'mois' => '11'],
            ['start' => '2026-11-01 00:00:00', 'end' => '2026-11-30 23:59:59']);
        $this->assertSame('1 h 15', Duree::libelle($row['hours']));
        $this->assertSame(1875.0, $row['amount_due'], '1 h 15 à 1 500 F/h = 1 875 F, arrondi au franc');

        $this->assertSame('40 min', Duree::libelle(0.6667));
        $this->assertSame('10 min', Duree::libelle(0.1667));
        $html = $this->actingAs($admin)->withSession(['idEcole' => 1])->get('/enseignants/presences')->assertOk()->getContent();
        $this->assertStringContainsString('40 minutes', $html);
        $this->assertStringContainsString('20 minutes', $html);
    }
}
