<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\LmdEcue;
use App\Models\LmdParcours;
use App\Models\LmdSeance;
use App\Models\LmdUe;
use App\Support\ProfilEcole;
use App\Support\Universite\ServiceEnseignants;
use App\Support\Universite\Vocabulaire;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;

/** Enseignement supérieur (LMD), lot 4 : grades, séances CM/TD/TP, vacations par grade et type, heures complémentaires, paie. */
class UniversiteServiceTest extends IntegrationTestCase
{
    private int $ecole;
    private int $annee;
    private Classe $classe;
    private LmdEcue $ecue;
    private Enseignant $vacataire;
    private Enseignant $permanent;

    protected function setUp(): void
    {
        parent::setUp();
        $ids = DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->orderBy('idEcole')->limit(300)->pluck('idEcole');
        foreach ($ids as $id) {
            if (!\App\Support\SubscriptionGate::isBlocked((int) $id)) {
                $this->ecole = (int) $id;
                break;
            }
        }
        if (!isset($this->ecole)) {
            $this->markTestSkipped('Aucune école avec Admin et abonnement en cours.');
        }
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['enseignement_superieur' => true, 'lmd_remuneration' => json_encode([
            'equivalences' => ['CM' => 1.5, 'TD' => 1, 'TP' => 1],
            'grades' => [
                'maitre_assistant' => ['heures_dues' => 192, 'CM' => 8000, 'TD' => 6000, 'TP' => 5000, 'complementaire' => 6000],
                'professeur' => ['heures_dues' => 10, 'CM' => 12000, 'TD' => 9000, 'TP' => 7000, 'complementaire' => 9000],
            ],
        ])]);
        Once::flush();
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);

        $p = LmdParcours::create(['id_ecole' => $this->ecole, 'code' => 'ZTS', 'nom' => 'ZTEST Service']);
        $ue = LmdUe::create(['id_ecole' => $this->ecole, 'id_parcours' => $p->id_parcours, 'semestre' => 1, 'code' => 'A', 'intitule' => 'UE A', 'nature' => 'fondamentale']);
        $this->ecue = LmdEcue::create(['id_ecole' => $this->ecole, 'id_ue' => $ue->id_ue, 'intitule' => 'ZTEST Algorithmique', 'credits' => 4, 'cm' => 10, 'td' => 10, 'tp' => 0]);
        $this->classe = Classe::create(['idEcole' => $this->ecole, 'nom_classe' => 'L1 ZTS', 'ordreEnseignement' => Classe::ORDRE_SUPERIEUR,
            'mode_evaluation' => Classe::MODE_LMD, 'id_lmd_parcours' => $p->id_parcours, 'niveau_lmd' => 1]);
        $this->annee = (int) \App\Support\AnneeAffichee::id($this->ecole);
        $prof = fn ($nom, $contrat, $grade) => Enseignant::create(['nom_prenom_enseignant' => $nom, 'genre_enseignant' => 'M', 'type_contrat_enseignant' => $contrat,
            'grade_universitaire' => $grade, 'id_ecole' => $this->ecole, 'is_deleted' => 0, 'salaire_enseignant' => $contrat === 'CDI' ? 300000 : 0,
            'telephone_enseignant' => '70000000', 'matricule' => 'ZTS-'.$contrat]);
        $this->vacataire = $prof('ZTEST Vacataire', 'VCT', 'maitre_assistant');
        $this->permanent = $prof('ZTEST Permanent', 'CDI', 'professeur');
    }

    private function seance(Enseignant $e, string $type, string $date, float $heures, bool $valide = true): LmdSeance
    {
        return LmdSeance::create(['id_ecole' => $this->ecole, 'id_annee' => $this->annee, 'id_enseignant' => $e->id_enseignant, 'id_classe' => $this->classe->id_classe,
            'id_ecue' => $this->ecue->id_ecue, 'type' => $type, 'date_seance' => $date, 'heures' => $heures, 'valide' => $valide]);
    }

    private function moisDeLAnnee(int $decalage = 0): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse(\App\Models\AnneeScolaire::find($this->annee)->date_debut)->startOfMonth()->addMonths(1 + $decalage);
    }

    public function test_vacations_par_grade_et_type_de_cours(): void
    {
        $m = $this->moisDeLAnnee();
        $this->seance($this->vacataire, 'CM', $m->copy()->addDays(2)->toDateString(), 2);
        $this->seance($this->vacataire, 'TD', $m->copy()->addDays(4)->toDateString(), 3);
        $this->seance($this->vacataire, 'TP', $m->copy()->addDays(5)->toDateString(), 1, false);   // non validée : pas payée

        $v = ServiceEnseignants::vacations($this->vacataire, $m->year, $m->month);
        $this->assertSame(['CM' => 2.0, 'TD' => 3.0, 'TP' => 0.0], $v['par_type']);
        $this->assertSame(34000.0, $v['montant']);   // 2 × 8 000 + 3 × 6 000

        // Paie : source « Cours de licence ».
        $page = $this->get(route('enseignants.salaires', ['mois' => $m->format('m'), 'annee' => $m->year, 'source' => 'cours_lmd']))->assertOk()->getContent();
        $this->assertStringContainsString('Cours de licence', $page);
        $this->assertMatchesRegularExpression('/ZTEST Vacataire.*?34 000 F/s', $page);
    }

    public function test_heures_complementaires_du_permanent_mois_par_mois(): void
    {
        $m1 = $this->moisDeLAnnee();
        $m2 = $this->moisDeLAnnee(1);
        $this->seance($this->permanent, 'CM', $m1->copy()->addDays(1)->toDateString(), 4);   // 6 h éq. TD
        $this->seance($this->permanent, 'TD', $m2->copy()->addDays(1)->toDateString(), 7);   // 13 h éq. TD au total

        $c1 = ServiceEnseignants::complementaires($this->permanent, $m1->year, $m1->month);
        $this->assertSame(0.0, $c1['sup']);
        $c2 = ServiceEnseignants::complementaires($this->permanent, $m2->year, $m2->month);
        $this->assertSame(13.0, $c2['cumul']);
        $this->assertSame(3.0, $c2['sup']);          // au-delà des 10 h dues
        $this->assertEquals(27000, $c2['montant']);  // 3 × 9 000

        $page = $this->get(route('enseignants.salaires', ['mois' => $m2->format('m'), 'annee' => $m2->year, 'source' => 'cours_lmd']))->assertOk()->getContent();
        $this->assertStringContainsString('Heures complémentaires', $page);
    }

    public function test_saisie_validation_et_suppression_des_seances(): void
    {
        $date = $this->moisDeLAnnee()->addDays(3)->toDateString();
        $url = route('universite.seances.enregistrer', ['annee' => $this->annee]);
        $element = $this->classe->id_classe.':'.$this->ecue->id_ecue;

        $this->post($url, ['id_enseignant' => $this->vacataire->id_enseignant, 'element' => $element, 'type' => 'CM', 'date_seance' => '1990-01-01', 'heures' => 2])->assertSessionHas('error');
        $this->post($url, ['id_enseignant' => $this->vacataire->id_enseignant, 'element' => $element, 'type' => 'XX', 'date_seance' => $date, 'heures' => 2])->assertSessionHasErrors('type');
        $this->post($url, ['id_enseignant' => $this->vacataire->id_enseignant, 'element' => $element, 'type' => 'CM', 'date_seance' => $date, 'heures' => 2])->assertSessionHas('success');
        $seance = LmdSeance::where('id_enseignant', $this->vacataire->id_enseignant)->firstOrFail();
        $this->assertFalse($seance->valide);

        $this->get(route('universite.seances', ['annee' => $this->annee]))->assertOk()->assertSee('ZTEST Algorithmique')->assertSee('À valider');
        $this->post(route('universite.seances.valider'), ['ids' => [$seance->id_seance], 'action' => 'valider'])->assertSessionHas('success');
        $this->assertTrue($seance->fresh()->valide);
        $this->delete(route('universite.seances.supprimer', $seance->id_seance))->assertSessionHas('error');
        $this->post(route('universite.seances.valider'), ['ids' => [$seance->id_seance], 'action' => 'devalider']);
        $this->delete(route('universite.seances.supprimer', $seance->id_seance))->assertSessionHas('success');
        $this->assertNull($seance->fresh());

        // Grades et service.
        $this->post(route('universite.enseignants.grades'), ['grades' => [$this->vacataire->id_enseignant => 'professeur']])->assertSessionHas('success');
        $this->assertSame('professeur', $this->vacataire->fresh()->grade_universitaire);
        $this->get(route('universite.enseignants', ['annee' => $this->annee]))->assertOk()->assertSee('ZTEST Permanent')->assertSee('Avancement des enseignements');
    }

    public function test_grille_de_remuneration_et_profil_du_superieur(): void
    {
        $data = ['equivalences' => ['CM' => 2, 'TD' => 1, 'TP' => 0.75], 'grades' => []];
        foreach (array_keys(ServiceEnseignants::GRADES) as $g) {
            $data['grades'][$g] = ['heures_dues' => 200, 'CM' => 1000, 'TD' => 800, 'TP' => 600, 'complementaire' => 700];
        }
        $this->put(route('configuration.universite.remuneration'), $data)->assertSessionHas('success');
        $grille = ServiceEnseignants::grille(\App\Models\Ecole::withoutGlobalScopes()->find($this->ecole));
        $this->assertSame(2.0, $grille['equivalences']['CM']);
        $this->assertSame(600.0, $grille['grades']['assistant']['TP']);

        // Établissement du supérieur : pas de fournitures, « carte d'étudiant ».
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['typeEcole' => \App\Models\Ecole::TYPE_SUPERIEUR]);
        Once::flush();
        auth()->user()->unsetRelation('ecole');
        $this->assertTrue(ProfilEcole::exclut(ProfilEcole::FOURNITURES));
        $this->get(route('fournitures.classe'))->assertRedirect();
        $this->assertSame('Cartes d’étudiant — CARTE D’ÉTUDIANT', Vocabulaire::remplacer('Cartes scolaires — CARTE D’IDENTITÉ SCOLAIRE'));
    }
}
