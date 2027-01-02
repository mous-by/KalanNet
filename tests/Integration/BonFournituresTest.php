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

    public function test_garantie_encaissee_remise_globale_et_recus(): void
    {
        $annee = (int) DB::table('eleve')->where('id_ecole', 1)->value('id_annee');
        $classe = DB::table('classe')->insertGetId(['nom_classe' => '10e ZZ Garantie', 'idEcole' => 1, 'ordreEnseignement' => 'secondairegenerale']);
        $nouvel = fn ($prenom) => DB::table('eleve')->insertGetId(['nom_eleve' => 'ZZTEST', 'prenom_eleve' => $prenom, 'genre_eleve' => 'Féminin', 'lieu_naiss' => 'Bamako', 'image' => '',
            'cas_social' => 0, 'date_inscription' => now()->toDateString(), 'id_classe' => $classe, 'id_annee' => $annee, 'id_ecole' => 1, 'etat_dossier' => 0]);
        [$a, $b, $c] = [$nouvel('Awa'), $nouvel('Binta'), $nouvel('Coumba')];
        $caisse = DB::table('caisse')->where('id_ecole', 1)->where('status', 1)->first();
        if (!$caisse) {
            $this->markTestSkipped('Pas de caisse ouverte pour l\'école 1.');
        }
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);

        // Première remise : garantie de 2 000 F encaissée dans la caisse, une seule fois.
        $this->get(route('fournitures.verifier', $a))->assertOk()->assertSee('Encaisser 2 000 F et remettre');
        $this->post(route('fournitures.remettre', $a))->assertSessionHas('success')->assertSessionHas('recus_fournitures', [$a]);
        $this->assertSame(2000.0, (float) DB::table('garanties_fournitures')->where('id_eleve', $a)->value('montant'));
        $this->assertSame((float) $caisse->montant_net + 2000, (float) DB::table('caisse')->where('id_caisse', $caisse->id_caisse)->value('montant_net'));
        $this->assertTrue(DB::table('encaissement')->where('type_operation', 'Garantie fournitures')->where('motif_encaissement', 'like', '%Awa ZZTEST%')->exists());

        // Remise globale : A déjà servie (ignorée), B et C servies, deux garanties encaissées.
        $this->post(route('fournitures.remise-globale'), ['eleves' => [$a, $b, $c]])->assertSessionHas('success')->assertSessionHas('recus_fournitures', [$b, $c]);
        $this->assertSame(3, DB::table('remises_fournitures')->whereIn('id_eleve', [$a, $b, $c])->count());
        $this->assertSame(3, DB::table('garanties_fournitures')->whereIn('id_eleve', [$a, $b, $c])->count());
        $this->assertSame((float) $caisse->montant_net + 6000, (float) DB::table('caisse')->where('id_caisse', $caisse->id_caisse)->value('montant_net'));

        // Annuler puis refaire la remise : la garantie n'est pas encaissée une deuxième fois.
        $this->delete(route('fournitures.annuler', $a));
        $this->post(route('fournitures.remettre', $a))->assertSessionHas('success');
        $this->assertSame((float) $caisse->montant_net + 6000, (float) DB::table('caisse')->where('id_caisse', $caisse->id_caisse)->value('montant_net'));

        // Reçus : thermique et A5, un par élève.
        foreach (['thermique', 'a5'] as $format) {
            $this->assertStringStartsWith('%PDF', $this->get(route('fournitures.recus', ['eleves' => "$a,$b,$c", 'format' => $format]))->assertOk()->getContent());
        }
        $this->get(route('fournitures.classe', ['id_classe' => $classe, 'id_annee' => $annee]))->assertOk()->assertSee('3 / 3 servi(s)')->assertSee('Remise globale');
    }

    public function test_montant_de_garantie_regle_par_l_ecole(): void
    {
        $annee = (int) DB::table('eleve')->where('id_ecole', 1)->value('id_annee');
        $classe = DB::table('classe')->insertGetId(['nom_classe' => '11e ZZ Montant', 'idEcole' => 1, 'ordreEnseignement' => 'secondairegenerale']);
        $eleve = DB::table('eleve')->insertGetId(['nom_eleve' => 'ZZTEST', 'prenom_eleve' => 'Dado', 'genre_eleve' => 'Masculin', 'lieu_naiss' => 'Kayes', 'image' => '',
            'cas_social' => 0, 'date_inscription' => now()->toDateString(), 'id_classe' => $classe, 'id_annee' => $annee, 'id_ecole' => 1, 'etat_dossier' => 0]);
        if (!DB::table('caisse')->where('id_ecole', 1)->where('status', 1)->exists()) {
            $this->markTestSkipped('Pas de caisse ouverte pour l\'école 1.');
        }
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);

        $this->post(route('fournitures.montant'), ['montant_garantie' => 3500])->assertSessionHas('success');
        $this->get(route('fournitures.verifier', $eleve))->assertOk()->assertSee('Encaisser 3 500 F et remettre');
        $this->post(route('fournitures.remettre', $eleve))->assertSessionHas('success');
        $this->assertSame(3500.0, (float) DB::table('garanties_fournitures')->where('id_eleve', $eleve)->value('montant'));

        // Vide : retour au montant par défaut.
        $this->post(route('fournitures.montant'), ['montant_garantie' => ''])->assertSessionHas('success');
        $this->assertNull(DB::table('ecole')->where('idEcole', 1)->value('montant_garantie_fournitures'));
    }

    public function test_montant_de_garantie_par_permission_delegable(): void
    {
        $g = $this->compte('Gestionnaire');
        $ecole = (int) $g->idEcole;
        DB::table('abonnements')->where('ecole_id', $ecole)->update(['statut' => 'actif', 'fin_at' => now()->addDay()]);
        $perm = (int) DB::table('permissions')->where('name', 'fournitures_montant')->value('id');
        $dossier = (int) DB::table('permissions')->where('name', 'eleves_dossier')->value('id');
        DB::table('user_permission')->where('user_id', $g->idUtilisateur)->delete();
        DB::table('user_permission')->insert(['user_id' => $g->idUtilisateur, 'permission_id' => $dossier]);
        $this->actingAs($g->fresh())->withSession(['idEcole' => $ecole]);

        // Sans la permission : pas de réglage, refusé.
        $this->get(route('fournitures.classe'))->assertOk()->assertDontSee('name="montant_garantie"', false);
        $this->post(route('fournitures.montant'), ['montant_garantie' => 4000])->assertForbidden();

        // Déléguée par l'Admin : le gestionnaire règle le montant.
        DB::table('user_permission')->insert(['user_id' => $g->idUtilisateur, 'permission_id' => $perm]);
        $this->actingAs($g->fresh())->withSession(['idEcole' => $ecole]);
        $this->get(route('fournitures.classe'))->assertOk()->assertSee('name="montant_garantie"', false);
        $this->post(route('fournitures.montant'), ['montant_garantie' => 4000])->assertSessionHas('success');
        $this->assertSame(4000.0, (float) DB::table('ecole')->where('idEcole', $ecole)->value('montant_garantie_fournitures'));

        // L'Admin l'a par défaut (donnée à tous les Admin par la migration).
        $admin = \App\Models\User::withoutGlobalScopes()->where('droit', 'Admin')->first();
        $this->assertTrue($admin->userHasPermission('fournitures_montant'));
    }
}
