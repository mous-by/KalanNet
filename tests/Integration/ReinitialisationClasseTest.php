<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/** Réinitialiser une classe : un paiement annulé ne bloque pas, un paiement valide oui. */
class ReinitialisationClasseTest extends IntegrationTestCase
{
    private function classeAvecEleve(string $statutPaiement): array
    {
        $annee = (int) DB::table('eleve')->where('id_ecole', 1)->value('id_annee');
        $classe = DB::table('classe')->insertGetId(['nom_classe' => 'ZZ Reset '.$statutPaiement, 'idEcole' => 1]);
        $eleve = DB::table('eleve')->insertGetId([
            'nom_eleve' => 'TEST', 'prenom_eleve' => 'Reset', 'genre_eleve' => 'M', 'lieu_naiss' => 'Bamako', 'image' => '',
            'cas_social' => 0, 'date_inscription' => now()->toDateString(), 'id_classe' => $classe, 'id_annee' => $annee, 'id_ecole' => 1,
        ]);
        $paiement = DB::table('paiement')->insertGetId([
            'montant' => 5000, 'montant_paye' => 5000, 'statut' => $statutPaiement, 'id_classe' => $classe, 'id_annee' => $annee,
            'id_trimestre' => 0, 'reference' => 'ZZ', 'idEcole' => 1, 'id_eleve' => $eleve, 'nom_payeur' => 'X', 'telephone' => '0', 'id_planification' => 0,
        ]);
        DB::table('ligne_paiement_eleve')->insert(['id_classe' => $classe, 'id_annee' => $annee, 'id_paiement' => $paiement, 'id_eleve' => $eleve, 'id_trimestre' => 0, 'idEcole' => 1]);
        DB::table('plans_paiement')->insert(['eleve_id' => $eleve, 'ecole_id' => 1, 'classe_id' => $classe, 'annee_scolaire_id' => $annee, 'mode_paiement' => 'tranche']);

        return [$classe, $eleve, $paiement];
    }

    public function test_paiement_annule_ne_bloque_pas_la_reinitialisation(): void
    {
        [$classe, $eleve, $paiement] = $this->classeAvecEleve('annule');
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1])
            ->delete("/classes/{$classe}/eleves/reinitialiser", ['confirmation_classe' => 'ZZ Reset annule'])
            ->assertSessionHas('success');

        $this->assertFalse(DB::table('eleve')->where('id_eleve', $eleve)->exists());
        $this->assertFalse(DB::table('paiement')->where('id_paiement', $paiement)->exists());
        $this->assertFalse(DB::table('plans_paiement')->where('eleve_id', $eleve)->exists());
    }

    public function test_paiement_valide_bloque_toujours(): void
    {
        [$classe, $eleve] = $this->classeAvecEleve('valide');
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1])
            ->delete("/classes/{$classe}/eleves/reinitialiser", ['confirmation_classe' => 'ZZ Reset valide'])
            ->assertSessionHas('error');

        $this->assertTrue(DB::table('eleve')->where('id_eleve', $eleve)->exists());
    }
}
