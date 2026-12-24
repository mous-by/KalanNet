<?php

namespace Tests\Integration;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Support\ClassesAnnee;
use Illuminate\Support\Facades\DB;

/**
 * Impressions groupées de l'emploi du temps : EDT annuel d'une filière (une page par cohorte en formation) et
 * EDT individuels de tous les enseignants, calculés à partir des grilles. Données fictives, transaction annulée.
 */
class ImpressionsEdtGroupeesTest extends IntegrationTestCase
{
    public function test_edt_annuel_de_filiere_et_individuels(): void
    {
        $ecole = (int) DB::table('ecole')->where('formation_modulaire', 1)
            ->whereExists(fn ($q) => $q->from('enseignants')->whereColumn('enseignants.id_ecole', 'ecole.idEcole'))->value('idEcole');
        if (!$ecole) {
            $this->markTestSkipped('Aucune école modulaire avec des enseignants.');
        }
        $annee = AnneeScolaire::enCours($ecole);
        $idFiliere = (int) Classe::where('idEcole', $ecole)->where('mode_evaluation', Classe::MODE_MODULAIRE)->whereNotNull('id_filiere')
            ->groupBy('id_filiere')->orderByRaw('count(*) desc')->value('id_filiere');
        $cohortes = ClassesAnnee::pourListe(Classe::where('idEcole', $ecole)->where('id_filiere', $idFiliere)
            ->where('mode_evaluation', Classe::MODE_MODULAIRE)->get(), null, $annee)->take(2)->values();
        if ($cohortes->count() < 2) {
            $this->markTestSkipped('Pas deux cohortes en formation dans une même filière.');
        }
        $formateurs = DB::table('enseignants')->where('id_ecole', $ecole)->limit(2)->pluck('id_enseignant')->all();
        DB::table('emploi_du_temps')->whereIn('id_classe', $cohortes->pluck('id_classe'))->where('id_annee_scolaire', $annee->id_anneeScolaire)->delete();
        foreach ($cohortes as $i => $c) {
            $module = DB::table('modules_formation')->where('id_filiere', $c->id_filiere)->value('id_module');
            foreach ([['Lundi', '08:00', '10:00'], ['Mardi', '10:00', '12:00']] as [$jour, $debut, $fin]) {
                DB::table('emploi_du_temps')->insert(['id_classe' => $c->id_classe, 'id_module' => $module, 'id_enseignant' => $formateurs[$i % count($formateurs)],
                    'id_annee_scolaire' => $annee->id_anneeScolaire, 'jour' => $jour, 'heure_debut' => $debut, 'heure_fin' => $fin]);
            }
        }

        $admin = $this->adminComplet($ecole);
        $page = $this->actingAs($admin)->withSession(['idEcole' => $ecole])->get('/pedagogie/timetable')->assertOk();
        $page->assertSee('Impressions groupées')->assertSee('EDT annuel de la filière')->assertSee('Tous les EDT individuels');

        $pdf = $this->actingAs($admin)->withSession(['idEcole' => $ecole])
            ->get('/pedagogie/timetable/filiere?filiere='.$idFiliere.'&annee='.$annee->id_anneeScolaire.'&du=2026-10-01&au=2026-12-31');
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertGreaterThanOrEqual(2, preg_match_all('#/Type\s*/Page\b#', $pdf->getContent()));

        $pdf = $this->actingAs($admin)->withSession(['idEcole' => $ecole])->get('/pedagogie/timetable/individuels?annee='.$annee->id_anneeScolaire);
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        // Récapitulatif + une page par formateur.
        $this->assertGreaterThanOrEqual(1 + count(array_unique($formateurs)), preg_match_all('#/Type\s*/Page\b#', $pdf->getContent()));

        // Filière d'une autre école : refusée.
        $autre = (int) DB::table('filieres')->where('id_ecole', '!=', $ecole)->value('id_filiere');
        if ($autre) {
            $this->actingAs($admin)->withSession(['idEcole' => $ecole])->get('/pedagogie/timetable/filiere?filiere='.$autre)->assertNotFound();
        }
        // Un enseignant n'a pas accès aux impressions groupées.
        $prof = \App\Models\User::withoutGlobalScopes()->where('droit', 'enseignant')->where('statut', 1)->limit(200)->get()
            ->first(fn ($u) => !\App\Support\SubscriptionGate::isBlocked((int) $u->idEcole));
        if ($prof) {
            $this->actingAs($prof)->withSession(['idEcole' => $prof->idEcole])->get('/pedagogie/timetable/individuels')->assertForbidden();
        }
    }
}
