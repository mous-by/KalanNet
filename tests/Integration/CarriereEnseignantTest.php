<?php

namespace Tests\Integration;

use App\Support\Modulaire\CarriereEnseignant;
use Illuminate\Support\Facades\DB;

/** Carrière de l'enseignant (grade, échelon, volume horaire) : seulement avec la formation modulaire. */
class CarriereEnseignantTest extends IntegrationTestCase
{
    use PreparationModulaire;

    private function formateur(): int
    {
        return (int) DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => 'ZTEST Formateur', 'telephone_enseignant' => '70000019',
            'matricule' => 'ZT-CAR', 'id_ecole' => $this->ecole, 'is_deleted' => 0]);
    }

    private function envoyer(int $id, array $etp)
    {
        return $this->put("/enseignants/{$id}", [
            'nom_prenom' => 'ZTEST Formateur', 'telephone' => '70000019', 'matricule' => 'ZT-CAR', 'etp' => $etp,
        ]);
    }

    public function test_carriere_enregistree_et_volume_du_grade(): void
    {
        $id = $this->formateur();
        $this->get("/enseignants/{$id}/edit")->assertOk()->assertSee('Carrière')->assertSee('Volume horaire normal');

        $this->envoyer($id, ['grade' => 'Inconnu'])->assertSessionHasErrors('etp.grade');
        $this->envoyer($id, ['statut_agent' => 'fonctionnaire_etat', 'grade' => 'Professeur principal', 'categorie' => 'A', 'classe' => 2, 'echelon' => 5,
            'niveau_etude' => 'BAC+4', 'decision_grade' => '2019-0012/MEN', 'volume_horaire_normal' => ''])->assertSessionHasNoErrors();

        $carriere = CarriereEnseignant::lire($id);
        $this->assertSame(['Professeur principal', 'A', 5], [$carriere->grade, $carriere->categorie, (int) $carriere->echelon]);
        $this->assertNull($carriere->volume_horaire_normal);
        $this->assertSame(16.0, CarriereEnseignant::volumeNormal($carriere));
        $this->get("/enseignants/{$id}")->assertOk()->assertSee('Professeur principal')->assertSee('16 h/semaine');
        $this->get("/enseignants/{$id}/fiche-actualisation")->assertOk()->assertHeader('content-type', 'application/pdf');

        // Volume saisi à la main, vacataire sans volume normal.
        $this->envoyer($id, ['grade' => 'Professeur principal', 'volume_horaire_normal' => 14])->assertSessionHasNoErrors();
        $this->assertSame(14.0, CarriereEnseignant::volumeNormal(CarriereEnseignant::lire($id)));
        $this->envoyer($id, ['statut_agent' => 'vacataire', 'grade' => 'Professeur principal'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, CarriereEnseignant::volumeNormal(CarriereEnseignant::lire($id)));
    }

    public function test_ecole_classique_sans_carriere(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['formation_modulaire' => false]);
        $id = $this->formateur();
        $this->get("/enseignants/{$id}/edit")->assertOk()->assertDontSee('Volume horaire normal');
        $this->envoyer($id, ['grade' => 'Professeur principal'])->assertSessionHasNoErrors();
        $this->assertNull(CarriereEnseignant::lire($id));
    }
}
