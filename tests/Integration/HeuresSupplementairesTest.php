<?php

namespace Tests\Integration;

use App\Models\AnneeScolaire;
use App\Support\Modulaire\HeuresSupplementaires;
use Illuminate\Support\Facades\DB;

/** Heures supplémentaires : volume exécuté (emploi du temps) moins le volume normal du grade ; vacataire : tout. */
class HeuresSupplementairesTest extends IntegrationTestCase
{
    use PreparationModulaire;

    private int $annee;

    private function formateur(string $nom, ?array $carriere, float $heures, string $contrat = 'CDI'): int
    {
        $id = (int) DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => $nom, 'telephone_enseignant' => '7'.random_int(1000000, 9999999),
            'matricule' => 'ZT-'.random_int(10000, 99999), 'id_ecole' => $this->ecole, 'is_deleted' => 0, 'type_contrat_enseignant' => $contrat]);
        if ($carriere) {
            DB::table('enseignants_etp')->insert($carriere + ['id_enseignant' => $id, 'id_ecole' => $this->ecole]);
        }
        $jours = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
        for ($i = 0; $heures > 0; $i++, $heures -= 2) {
            $duree = min(2, $heures);
            DB::table('emploi_du_temps')->insert(['id_classe' => $this->classe->id_classe, 'id_module' => $this->m1->id_module, 'id_enseignant' => $id,
                'id_annee_scolaire' => $this->annee, 'jour' => $jours[intdiv($i, 4)], 'heure_debut' => sprintf('%02d:00:00', 7 + ($i % 4) * 2),
                'heure_fin' => sprintf('%02d:%02d:00', 7 + ($i % 4) * 2 + (int) $duree, ($duree - (int) $duree) * 60)]);
        }

        return $id;
    }

    public function test_liste_des_heures_supplementaires(): void
    {
        $this->annee = (int) (AnneeScolaire::enCours($this->ecole)?->id_anneeScolaire ?? DB::table('anneescolaire')->value('id_anneeScolaire'));
        $principal = $this->formateur('ZTEST Principal', ['grade' => 'Professeur principal'], 18);
        $vacataire = $this->formateur('ZTEST Vacataire', ['statut_agent' => 'vacataire'], 2);
        $sansGrade = $this->formateur('ZTEST Sans grade', null, 4);
        $sousService = $this->formateur('ZTEST Sous service', ['grade' => 'Professeur titulaire'], 10);
        $vct = $this->formateur('ZTEST VCT', null, 3, 'VCT');

        $liste = HeuresSupplementaires::liste($this->ecole, $this->annee)->keyBy(fn ($l) => $l['enseignant']->id_enseignant);
        $this->assertSame(2.0, $liste[$principal]['sup']);
        $this->assertSame(2.0, $liste[$vacataire]['sup']);
        $this->assertNull($liste[$sansGrade]['sup']);
        $this->assertSame(3.0, $liste[$vct]['sup']);
        $this->assertFalse($liste->has($sousService));
        $this->assertTrue(HeuresSupplementaires::liste($this->ecole, $this->annee, true)->contains(fn ($l) => $l['enseignant']->id_enseignant === $sousService));

        $this->get("/enseignants/heures-supplementaires?annee={$this->annee}")->assertOk()->assertSee('ZTEST Principal')->assertSee('À compléter')->assertDontSee('ZTEST Sous service');
        $this->get("/enseignants/heures-supplementaires/pdf?annee={$this->annee}&libelle=troisième trimestre&du=2026-04-06&au=2026-06-30&edt=1")
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        // École sans formation modulaire : la page n'existe pas.
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['formation_modulaire' => false]);
        $this->get("/enseignants/heures-supplementaires?annee={$this->annee}")->assertNotFound();
    }
}
