<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Tenue scolaire : réservée au privé ; prix par classe, encaissement en une ou plusieurs fois dans la caisse Tenue
 * (créée toute seule), versement vers la grande caisse confirmé par celle-ci ; annulations.
 */
class TenueScolaireTest extends IntegrationTestCase
{
    private int $ecole;

    private User $admin;

    private object $eleve;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $ligne = DB::table('ecole as e')->join('utilisateurs as u', 'u.idEcole', '=', 'e.idEcole')
            ->join('caisse as c', 'c.id_ecole', '=', 'e.idEcole')->join('eleve as el', 'el.id_ecole', '=', 'e.idEcole')
            ->whereRaw("LOWER(TRIM(e.statut)) = 'prive'")->where('u.droit', 'Admin')->where('u.statut', 1)->where('c.status', 1)
            ->where('el.etat_dossier', 0)->whereNotNull('el.id_classe')
            ->first(['e.idEcole', 'el.id_eleve']);
        if (!$ligne) {
            $this->markTestSkipped('Aucune école privée avec Admin, caisse et élève.');
        }
        $this->ecole = (int) $ligne->idEcole;
        $this->admin = $this->adminComplet($this->ecole);
        $this->eleve = DB::table('eleve')->where('id_eleve', $ligne->id_eleve)->first();
        $this->actingAs($this->admin)->withSession(['idEcole' => $this->ecole]);
    }

    private function grandeCaisse(): float
    {
        return (float) DB::table('caisse')->where('id_ecole', $this->ecole)->where('status', 1)->value('montant_net');
    }

    private function caisseTenue(): float
    {
        return app(\App\Services\TenueScolaire\TenueScolaire::class)->soldes($this->ecole)['solde'];
    }

    private function prix(int $prix): void
    {
        DB::table('tenues_ventes')->where('id_eleve', $this->eleve->id_eleve)->delete();
        $this->post('/tenues/prix', ['prix' => [$this->eleve->id_classe => $prix === 0 ? '' : number_format($prix, 0, ',', ' ')]])->assertSessionHasNoErrors();
    }

    private function encaisser(int $montant)
    {
        return $this->post('/tenues/encaisser', ['eleves' => [$this->eleve->id_eleve => ['choisi' => 1, 'montant' => $montant]]]);
    }

    public function test_reservee_au_prive(): void
    {
        $publique = (int) DB::table('ecole as e')->join('utilisateurs as u', 'u.idEcole', '=', 'e.idEcole')
            ->where('e.statut', 'public')->where('u.droit', 'Admin')->where('u.statut', 1)->value('e.idEcole');
        if (!$publique) {
            $this->markTestSkipped('Aucune école publique avec Admin.');
        }
        $this->actingAs($this->adminComplet($publique))->withSession(['idEcole' => $publique]);
        $this->get('/tenues/ventes')->assertRedirect(route('dashboard'));
        $this->get('/dashboard')->assertSee('réservée aux établissements privés')->assertDontSee(route('tenues.ventes'));
    }

    public function test_prix_par_classe_et_paiement_en_plusieurs_fois(): void
    {
        $this->prix(7500);
        $this->assertSame(7500.0, (float) DB::table('tenues_tarifs')->where('id_ecole', $this->ecole)->where('id_classe', $this->eleve->id_classe)->value('prix'));
        $q = ['id_annee' => $this->eleve->id_annee, 'id_classe' => $this->eleve->id_classe];
        $this->get(route('tenues.ventes', $q))->assertOk()->assertSee($this->eleve->prenom_eleve)->assertSee('pas encore prise');

        $grande = $this->grandeCaisse();
        $avant = $this->caisseTenue();
        $this->encaisser(3000)->assertSessionHasNoErrors()->assertSessionHas('recus_a_imprimer');
        $vente = DB::table('tenues_ventes')->where('id_eleve', $this->eleve->id_eleve)->first();
        $this->assertSame(7500.0, (float) $vente->montant_total);
        $this->assertSame($avant + 3000, $this->caisseTenue());
        $this->assertSame($grande, $this->grandeCaisse()); // l'argent reste dans la caisse Tenue
        $this->assertTrue(DB::table('tenues_caisses')->where('id_ecole', $this->ecole)->exists());
        $paiement = DB::table('tenues_paiements')->where('id_vente', $vente->id)->first();

        // Plus que le reste : refusé, rien ne change.
        $this->encaisser(5000)->assertSessionHasErrors('eleves');
        $this->assertSame($avant + 3000, $this->caisseTenue());

        // Un nouveau prix ne change pas la tenue déjà prise.
        $this->post('/tenues/prix', ['prix' => [$this->eleve->id_classe => 9000]]);
        $this->encaisser(4500)->assertSessionHasNoErrors();
        $recus = session('recus_a_imprimer');
        $this->assertSame(1, DB::table('tenues_ventes')->where('id_eleve', $this->eleve->id_eleve)->count());
        $this->assertSame($avant + 7500, $this->caisseTenue());
        $this->get(route('tenues.ventes', $q))->assertSee('Payée')->assertSee('Faire un versement');
        $this->get("/tenues/ventes/{$vente->id}")->assertOk()->assertSee('Soldée');
        $this->get('/tenues/paiements/'.$paiement->id.'/recu')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/tenues/recus?ids='.implode(',', $recus))->assertOk();
        // Ticket thermique (80 mm), seul ou en lot.
        $this->get('/tenues/paiements/'.$paiement->id.'/recu?format=thermique')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/tenues/recus?format=thermique&ids='.implode(',', $recus))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->encaisser(100)->assertSessionHasErrors('eleves');
    }

    public function test_reliquat_filtre_et_ticket(): void
    {
        $this->prix(8000);
        $q = ['id_annee' => $this->eleve->id_annee, 'id_classe' => $this->eleve->id_classe];
        // Liste : filtre des élèves et colonne Reliquat.
        $this->get(route('tenues.ventes', $q))->assertOk()->assertSee('id="filtre-eleve"', false)->assertSee('Reliquat');
        $this->encaisser(3000)->assertSessionHasNoErrors();
        $vente = DB::table('tenues_ventes')->where('id_eleve', $this->eleve->id_eleve)->first();
        $paiement = DB::table('tenues_paiements')->where('id_vente', $vente->id)->first();
        // Après l'encaissement : reçu A5 ou ticket au choix.
        $this->get(route('tenues.ventes', $q))->assertSee('Ticket thermique')->assertSee('format=thermique', false);
        $this->get("/tenues/ventes/{$vente->id}")->assertOk()->assertSee('Reliquat après ce paiement')
            ->assertSee(route('tenues.recu', ['id' => $paiement->id, 'format' => 'thermique']), false);

        // Ticket : reliquat de 5 000 après ce paiement, même si l'élève paie plus tard.
        $this->post("/tenues/ventes/{$vente->id}/paiements", ['montant' => 5000])->assertSessionHasNoErrors();
        $controleur = app(\App\Http\Controllers\TenueScolaireController::class);
        $ecole = \App\Models\Ecole::find($this->ecole);
        $donnees = (fn ($p) => $this->donneesRecu($p, $this->venteDeLEcole($ecole, (int) $p->id_vente)))->call($controleur, $paiement);
        $this->assertSame(5000.0, $donnees['reste']);
        $html = view('pdf.tenues.recus_thermique', ['ecole' => $ecole, 'recus' => [$donnees]])->render();
        $this->assertStringContainsString('Reliquat (reste à payer)', $html);
        $this->assertMatchesRegularExpression('/5[\s\x{202F}\x{00A0}.]?000/u', $html);
    }

    public function test_sans_prix_puis_tenue_payee_plus_tard(): void
    {
        $this->prix(0);
        $this->encaisser(1000)->assertSessionHasErrors('eleves');
        $this->assertSame(0, DB::table('tenues_ventes')->where('id_eleve', $this->eleve->id_eleve)->count());

        $this->prix(6000);
        $avant = $this->caisseTenue();
        $this->encaisser(0)->assertSessionHasNoErrors();
        $vente = DB::table('tenues_ventes')->where('id_eleve', $this->eleve->id_eleve)->first();
        $this->assertNotNull($vente);
        $this->assertSame(0, DB::table('tenues_paiements')->where('id_vente', $vente->id)->count());
        $this->assertSame($avant, $this->caisseTenue());
        $this->post("/tenues/ventes/{$vente->id}/paiements", ['montant' => 6000])->assertSessionHasNoErrors();
        $this->assertSame($avant + 6000, $this->caisseTenue());
    }

    public function test_annulations(): void
    {
        $this->prix(5000);
        $avant = $this->caisseTenue();
        $this->encaisser(2000);
        $vente = DB::table('tenues_ventes')->where('id_eleve', $this->eleve->id_eleve)->first();
        $p = DB::table('tenues_paiements')->where('id_vente', $vente->id)->first();

        $this->post("/tenues/ventes/{$vente->id}/annuler", ['motif' => 'Erreur'])->assertSessionHasErrors('motif');
        $this->post("/tenues/paiements/{$p->id}/annuler", ['motif' => 'Erreur de saisie'])->assertSessionHasNoErrors();
        $this->assertSame($avant, $this->caisseTenue());
        $this->post("/tenues/ventes/{$vente->id}/annuler", ['motif' => 'Erreur'])->assertSessionHasNoErrors();
        $this->assertSame('annulee', DB::table('tenues_ventes')->where('id', $vente->id)->value('statut'));
        // Une tenue annulée : l'élève peut la reprendre.
        $this->encaisser(0)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('tenues_ventes')->where('id_eleve', $this->eleve->id_eleve)->where('statut', 'active')->count());
    }

    public function test_versement_confirme_par_la_grande_caisse(): void
    {
        $this->prix(8000);
        $this->encaisser(8000);
        $solde = $this->caisseTenue();
        $grande = $this->grandeCaisse();
        $this->get('/tenues/caisse')->assertOk()->assertSee('Versements vers la grande caisse');

        $this->post('/tenues/versements', ['montant' => $solde + 1])->assertSessionHasErrors('montant');
        $this->post('/tenues/versements', ['montant' => 8000, 'motif' => 'Semaine 1'])->assertSessionHasNoErrors();
        $v = DB::table('tenues_versements')->where('id_ecole', $this->ecole)->orderByDesc('id')->first();
        $this->assertSame('en_attente', $v->statut);
        $this->assertSame($grande, $this->grandeCaisse()); // pas encore confirmé
        $this->assertSame($solde - 8000, $this->caisseTenue());
        // Tableau de bord : la caisse Tenue et le versement à confirmer sous le solde de la grande caisse.
        $this->get(route('dashboard'))->assertOk()->assertSee('Caisse Tenue')->assertSee('Versement à confirmer');

        // Un paiement déjà versé ne s'annule plus dans la caisse Tenue.
        $p = DB::table('tenues_paiements')->join('tenues_ventes as v', 'v.id', '=', 'tenues_paiements.id_vente')
            ->where('v.id_eleve', $this->eleve->id_eleve)->orderByDesc('tenues_paiements.id')->first(['tenues_paiements.id']);
        if ($this->caisseTenue() < 8000) {
            $this->post("/tenues/paiements/{$p->id}/annuler", ['motif' => 'x'])->assertSessionHasErrors('motif');
        }

        $this->post("/tenues/versements/{$v->id}", ['action' => 'confirmer'])->assertSessionHasNoErrors();
        $this->assertSame($grande + 8000, $this->grandeCaisse());
        $this->assertSame('confirme', DB::table('tenues_versements')->where('id', $v->id)->value('statut'));
    }

    public function test_acces_sans_permission(): void
    {
        $g = User::withoutGlobalScopes()->create(['nomPrenom' => 'Gestionnaire Sans Tenue', 'email' => 'gestionnaire.sanstenue'.rand(1000, 9999).'@charge.kalannet.test',
            'pwd' => bcrypt('x'), 'droit' => 'Gestionnaire', 'idEcole' => $this->ecole, 'statut' => 1, 'doit_changer_mdp' => 0]);
        $this->actingAs($g)->get('/tenues/ventes')->assertForbidden();
        $this->post('/tenues/encaisser', ['eleves' => []])->assertForbidden();

        DB::table('user_permission')->insert(['user_id' => $g->idUtilisateur, 'permission_id' => DB::table('permissions')->where('name', 'tenues_vendre')->value('id')]);
        $this->actingAs($g->fresh())->get('/tenues/ventes')->assertOk();
        $this->post('/tenues/prix', ['prix' => [$this->eleve->id_classe => 1]])->assertForbidden();
    }
}
