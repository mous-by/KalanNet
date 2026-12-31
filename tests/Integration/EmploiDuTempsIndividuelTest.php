<?php

namespace Tests\Integration;

use App\Models\AnneeScolaire;
use App\Models\Enseignant;
use App\Support\EmploiDuTempsIndividuel;
use Illuminate\Support\Facades\DB;

/** Emploi du temps individuel d'un enseignant (toutes classes) et période de l'emploi du temps d'une cohorte. */
class EmploiDuTempsIndividuelTest extends IntegrationTestCase
{
    use PreparationModulaire;

    public function test_edt_individuel_et_nombre_d_heures(): void
    {
        $annee = AnneeScolaire::enCours($this->ecole)?->id_anneeScolaire ?? DB::table('anneescolaire')->value('id_anneeScolaire');
        $id = (int) DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => 'ZTEST Formateur EDT', 'telephone_enseignant' => '70000029',
            'matricule' => 'ZT-EDT', 'id_ecole' => $this->ecole, 'is_deleted' => 0]);
        $cours = fn ($jour, $debut, $fin, $module) => DB::table('emploi_du_temps')->insert(['id_classe' => $this->classe->id_classe, 'id_module' => $module->id_module,
            'id_enseignant' => $id, 'id_annee_scolaire' => $annee, 'jour' => $jour, 'heure_debut' => $debut, 'heure_fin' => $fin]);
        $cours('Lundi', '07:45:00', '09:45:00', $this->m1);
        $cours('Lundi', '10:00:00', '12:00:00', $this->m1);
        $cours('Mercredi', '12:15:00', '14:15:00', $this->m3);
        $cours('Samedi', '06:00:00', '07:00:00', $this->m2);

        $edt = new EmploiDuTempsIndividuel(Enseignant::withoutGlobalScopes()->find($id), (int) $annee);
        $this->assertSame(7.0, $edt->heuresParSemaine());
        $this->assertSame(['06:00-07:00', '07:45-09:45', '10:00-12:00', '12:15-14:15'], $edt->creneaux());
        $this->assertContains('Samedi', $edt->joursAffiches());
        $this->assertSame('1 h 30', EmploiDuTempsIndividuel::format(1.5));

        $this->get("/pedagogie/timetable/enseignant/{$id}?annee={$annee}&affichage=1")->assertOk()->assertHeader('content-type', 'application/pdf');
        $etranger = (int) DB::table('enseignants')->where('id_ecole', '!=', $this->ecole)->value('id_enseignant');
        $this->get("/pedagogie/timetable/enseignant/{$etranger}?annee={$annee}")->assertNotFound();

        // Cohorte : période d'application sur le PDF.
        $this->withSession(['idEcole' => $this->ecole, 'timetable_id_classe' => $this->classe->id_classe, 'timetable_id_annee' => $annee])
            ->get('/pedagogie/timetable/download-pdf?affichage=1&du=2026-10-05&au=2026-12-19')->assertOk();
        $this->get('/pedagogie/timetable')->assertOk()->assertSee('Emploi du temps individuel')->assertSee('Période du');
    }

    /** École classique (ni modulaire ni lycée public) : pas d'emploi du temps individuel, ni à l'écran ni par l'adresse. */
    public function test_ecole_classique_sans_edt_individuel(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['formation_modulaire' => false, 'statut' => 'Privé']);
        $this->assertFalse(EmploiDuTempsIndividuel::concerne($this->ecole));
        $id = (int) DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => 'ZTEST Classique EDT', 'telephone_enseignant' => '70000030',
            'matricule' => 'ZT-EDT2', 'id_ecole' => $this->ecole, 'is_deleted' => 0]);

        $this->get("/pedagogie/timetable/enseignant/{$id}?affichage=1")->assertNotFound();
        $this->get('/pedagogie/timetable/individuels?affichage=1')->assertNotFound();
        $this->get('/pedagogie/timetable')->assertOk()->assertDontSee("Emploi du temps individuel d'un enseignant")->assertDontSee('Tous les EDT individuels');
        $this->get("/enseignants/{$id}")->assertDontSee('Emploi du temps individuel');
    }
}
