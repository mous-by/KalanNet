<?php

namespace Tests\Integration;

use App\Services\Eleves\BonFournitures;
use Illuminate\Support\Facades\DB;

/** Bon de garantie des fournitures (secondaire) : années du cycle, A5 et thermique, élève seul ou toute la classe. */
class BonFournituresTest extends IntegrationTestCase
{
    public function test_annees_du_cycle(): void
    {
        $this->assertSame([['annee' => '2026-2027', 'classe' => '10e'], ['annee' => '2027-2028', 'classe' => '11e'], ['annee' => '2028-2029', 'classe' => 'Terminale (12e)']], BonFournitures::anneesDuCycle('10e Sciences', '2026-2027'));
        $this->assertSame([['annee' => '2026-2027', 'classe' => 'Terminale (12e)']], BonFournitures::anneesDuCycle('Terminale SE', '2026-2027'));
        $this->assertCount(3, BonFournitures::anneesDuCycle('Classe X', '2026-2027'), 'niveau inconnu : trois lignes à compléter');
    }

    public function test_impression_eleve_et_classe(): void
    {
        $annee = (int) DB::table('eleve')->where('id_ecole', 1)->value('id_annee');
        $classe = DB::table('classe')->insertGetId(['nom_classe' => '11e SES ZZ', 'idEcole' => 1, 'ordreEnseignement' => 'secondairegenerale']);
        $eleve = DB::table('eleve')->insertGetId(['nom_eleve' => 'TRAORE', 'prenom_eleve' => 'Awa', 'genre_eleve' => 'Féminin', 'lieu_naiss' => 'Bamako', 'image' => '',
            'cas_social' => 0, 'date_inscription' => now()->toDateString(), 'id_classe' => $classe, 'id_annee' => $annee, 'id_ecole' => 1, 'etat_dossier' => 0, 'matricule' => 'ZZ-001']);
        $fondamental = DB::table('eleve')->where('id_ecole', 1)->whereIn('id_classe', DB::table('classe')->where('ordreEnseignement', 'fondamentale2')->pluck('id_classe'))->value('id_eleve');
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);

        $this->get('/eleves/'.$eleve)->assertOk()->assertSee('Bon de fournitures');
        foreach (['a5', 'thermique'] as $format) {
            $reponse = $this->get(route('eleves.bon-fournitures', ['id' => $eleve, 'format' => $format]))->assertOk();
            $this->assertStringStartsWith('%PDF', $reponse->getContent());
        }
        $this->post(route('eleves.bons-fournitures'), ['id_classe' => $classe, 'id_annee' => $annee, 'format' => 'a5'])->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Remise : enregistrée une fois par année ; la deuxième est refusée ; la page du QR code le montre ; le bon se remplit.
        $this->get(route('fournitures.verifier', $eleve))->assertOk()->assertSee('pas encore servi');
        $this->post(route('fournitures.remettre', $eleve))->assertSessionHas('success');
        $this->post(route('fournitures.remettre', $eleve))->assertSessionHas('error');
        $this->postJson(route('fournitures.remettre', $eleve))->assertStatus(409);
        $this->assertSame(1, DB::table('remises_fournitures')->where('id_eleve', $eleve)->count());
        $this->get(route('fournitures.verifier', $eleve))->assertOk()->assertSee('Déjà servi');
        $this->get(route('fournitures.classe', ['id_classe' => $classe, 'id_annee' => $annee]))->assertOk()->assertSee('1 / 1 servi(s)');
        $bon = app(\App\Services\Eleves\BonFournitures::class);
        $remises = \App\Http\Controllers\FournituresController::remises([$eleve]);
        $this->assertArrayHasKey($annee, $remises[$eleve]);
        $this->delete(route('fournitures.annuler', $eleve))->assertSessionHas('success');
        $this->assertSame(0, DB::table('remises_fournitures')->where('id_eleve', $eleve)->count());

        // Élève d'une autre école : refusé.
        $autre = DB::table('eleve')->where('id_ecole', '!=', 1)->value('id_eleve');
        if ($autre) {
            $this->get(route('fournitures.verifier', $autre))->assertForbidden();
        }

        if ($fondamental) {
            $this->get('/eleves/'.$fondamental)->assertOk()->assertDontSee('Bon de fournitures');
            $this->get(route('eleves.bon-fournitures', ['id' => $fondamental]))->assertRedirect();
        }
    }
}
