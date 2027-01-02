<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Élève qui passe de « Régulier » (subventionné) à « CL » : sa formule lui est attribuée pour qu'il apparaisse dans les paiements. */
class EleveRegulierClTest extends IntegrationTestCase
{
    private int $ecole;

    private int $annee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $this->ecole = (int) DB::table('ecole as e')->join('utilisateurs as u', 'u.idEcole', '=', 'e.idEcole')
            ->whereRaw("LOWER(TRIM(e.statut)) = 'prive'")->where('u.droit', 'Admin')->where('u.statut', 1)->value('e.idEcole');
        if (!$this->ecole) {
            $this->markTestSkipped('Aucune école privée avec Admin.');
        }
        $this->annee = (int) \App\Support\AnneeAffichee::id($this->ecole);
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
    }

    private function eleveSubventionne(int $nbFormules): array
    {
        $classe = (int) DB::table('classe')->insertGetId(['nom_classe' => 'ZT SES'.$nbFormules, 'ordreEnseignement' => 'secondairegenerale', 'idEcole' => $this->ecole]);
        $formules = [];
        foreach (array_slice(['Mensuelle', 'Annuelle'], 0, $nbFormules) as $motif) {
            $formules[] = (int) DB::table('planification')->insertGetId(['motif' => $motif, 'id_classe' => $classe, 'id_annee' => $this->annee,
                'date_debut' => '2026-10-01', 'date_fin' => '2027-06-30', 'montant_planification' => 150000]);
        }
        $eleve = (int) DB::table('eleve')->insertGetId(['prenom_eleve' => 'Awa', 'nom_eleve' => 'ZTCL', 'genre_eleve' => 'Féminin', 'date_naissance' => '2010-01-01',
            'lieu_naiss' => 'X', 'id_classe' => $classe, 'id_annee' => $this->annee, 'id_ecole' => $this->ecole, 'date_inscription' => '2026-10-01', 'image' => '',
            'cas_social' => 'Normal', 'etat_dossier' => 0, 'matricule' => 'ZTCL'.$nbFormules, 'statut_paiement' => 'subventionne']);
        DB::table('ligne_inscription')->insert(['id_eleve' => $eleve, 'id_classe' => $classe, 'id_annee' => $this->annee, 'id_planification' => null, 'date_inscription' => '2026-10-01']);
        DB::table('subvention_etat_eleve')->insert(['id_eleve' => $eleve, 'id_annee' => $this->annee, 'id_classe' => $classe, 'id_ecole' => $this->ecole, 'created_at' => now(), 'updated_at' => now()]);

        return [$classe, $eleve, $formules];
    }

    private function passerCl(int $classe, int $eleve, array $extra = [])
    {
        return $this->put(route('eleves.update', $eleve), ['prenom_eleve' => 'Awa', 'nom_eleve' => 'ZTCL', 'genre_eleve' => 'Féminin', 'id_classe' => $classe,
            'id_annee' => $this->annee, 'statut_paiement' => 'normal', 'cas_social' => 'Normal', 'matricule' => '', 'lieu_naiss' => 'X'] + $extra);
    }

    private function formule(int $eleve): ?int
    {
        $id = DB::table('ligne_inscription')->where('id_eleve', $eleve)->where('id_annee', $this->annee)->value('id_planification');

        return $id ? (int) $id : null;
    }

    public function test_une_seule_formule_attribuee_automatiquement(): void
    {
        [$classe, $eleve, $formules] = $this->eleveSubventionne(1);
        $this->get(route('eleves.edit', $eleve))->assertOk()->assertSee('CL — payé par la famille')->assertSee('Régulier');
        $this->passerCl($classe, $eleve)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame($formules[0], $this->formule($eleve));
        $this->assertFalse(DB::table('subvention_etat_eleve')->where('id_eleve', $eleve)->exists());
    }

    public function test_plusieurs_formules_choix_dans_la_fiche(): void
    {
        [$classe, $eleve, $formules] = $this->eleveSubventionne(2);
        $this->passerCl($classe, $eleve)->assertSessionHas('error');
        $this->assertNull($this->formule($eleve));
        $this->get(route('eleves.edit', $eleve))->assertOk()->assertSee('name="id_planification"', false);
        $this->passerCl($classe, $eleve, ['id_planification' => $formules[1]])->assertSessionHasNoErrors();
        $this->assertSame($formules[1], $this->formule($eleve));
        // Une formule d'une autre classe est ignorée ; une formule déjà en place n'est pas remplacée.
        $this->passerCl($classe, $eleve, ['id_planification' => $formules[0]]);
        $this->assertSame($formules[1], $this->formule($eleve));
    }
}
