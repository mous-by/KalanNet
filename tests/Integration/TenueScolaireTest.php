<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Tenue scolaire : réservée au privé ; stock, vente payée en plusieurs fois, caisse Tenue, versement vers la grande
 * caisse confirmé par celle-ci (l'argent n'y entre qu'à la confirmation).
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

    private function article(string $libelle, string $taille, int $prix, int $stock): int
    {
        $this->post('/tenues/articles', ['libelle' => $libelle, 'taille' => $taille, 'prix' => $prix])->assertSessionHasNoErrors();
        $id = (int) DB::table('tenues_articles')->where('id_ecole', $this->ecole)->where('libelle', $libelle)->where('taille', $taille)->value('id');
        if ($stock) {
            $this->post('/tenues/stock', ['id_article' => $id, 'type' => 'entree', 'quantite' => $stock, 'motif' => 'Livraison'])->assertSessionHasNoErrors();
        }

        return $id;
    }

    private function grandeCaisse(): float
    {
        return (float) DB::table('caisse')->where('id_ecole', $this->ecole)->where('status', 1)->value('montant_net');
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

    public function test_vente_paiements_et_versement_confirme(): void
    {
        $this->get('/dashboard')->assertOk()->assertSee(route('tenues.ventes'));
        $this->get('/tenues/caisse')->assertOk()->assertSee('Créer la caisse Tenue');
        $this->post('/tenues/caisse', ['libelle' => 'Caisse Tenue ZTEST'])->assertSessionHasNoErrors();
        $chemise = $this->article('ZTEST Chemise', 'M', 3000, 5);
        $pantalon = $this->article('ZTEST Pantalon', 'M', 4000, 1);

        // Stock insuffisant : refusé, rien n'est vendu.
        $this->post('/tenues/ventes', ['id_eleve' => $this->eleve->id_eleve, 'quantites' => [$pantalon => 2]])->assertSessionHasErrors('quantites');
        $this->assertSame(0, DB::table('tenues_ventes')->where('id_ecole', $this->ecole)->count());

        // Vente de 2 chemises + 1 pantalon = 10 000, avec 4 000 payés tout de suite.
        $r = $this->post('/tenues/ventes', ['id_eleve' => $this->eleve->id_eleve, 'quantites' => [$chemise => 2, $pantalon => 1], 'montant' => 4000]);
        $vente = DB::table('tenues_ventes')->where('id_ecole', $this->ecole)->first();
        $r->assertRedirect(route('tenues.vente', $vente->id))->assertSessionHas('recu_a_imprimer');
        $this->assertEquals(10000, $vente->montant_total);
        $this->assertSame(3, (int) DB::table('tenues_articles')->where('id', $chemise)->value('stock'));
        $this->assertSame(0, (int) DB::table('tenues_articles')->where('id', $pantalon)->value('stock'));

        // Deuxième paiement ; dépasser le reste est refusé.
        $this->post("/tenues/ventes/{$vente->id}/paiements", ['montant' => 7000])->assertSessionHasErrors('montant');
        $this->post("/tenues/ventes/{$vente->id}/paiements", ['montant' => 6000])->assertSessionHasNoErrors();
        $this->get("/tenues/ventes/{$vente->id}")->assertOk()->assertSee('Soldée');
        $paiement = DB::table('tenues_paiements')->where('id_vente', $vente->id)->orderByDesc('id')->first();
        $this->get("/tenues/paiements/{$paiement->id}/recu")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Caisse Tenue : 10 000. Versement de 8 000 : en attente, la grande caisse ne bouge pas.
        $avant = $this->grandeCaisse();
        $this->post('/tenues/versements', ['montant' => 12000])->assertSessionHasErrors('montant');
        $this->post('/tenues/versements', ['montant' => 8000, 'motif' => 'Semaine 1'])->assertSessionHasNoErrors();
        $versement = DB::table('tenues_versements')->where('id_ecole', $this->ecole)->first();
        $this->assertSame('en_attente', $versement->statut);
        $this->assertEquals($avant, $this->grandeCaisse());
        $this->get('/tenues/caisse')->assertSee('Confirmer la réception');

        // Un paiement dont l'argent est parti (ou réservé) ne peut plus être annulé ici : 2 000 restent, 6 000 non annulables.
        $this->post("/tenues/paiements/{$paiement->id}/annuler", ['motif' => 'erreur'])->assertSessionHasErrors('motif');

        // Un gestionnaire auteur du versement ne peut pas le confirmer lui-même.
        $g = User::withoutGlobalScopes()->create(['nomPrenom' => 'Gestionnaire Tenue Test', 'email' => 'gestionnaire.tenue'.rand(1000, 9999).'@charge.kalannet.test',
            'pwd' => bcrypt('x'), 'droit' => 'Gestionnaire', 'idEcole' => $this->ecole, 'statut' => 1, 'doit_changer_mdp' => 0]);
        DB::table('user_permission')->insert(DB::table('permissions')->whereIn('name', ['tenues_caisse', 'tenues_versements_confirmer'])->pluck('id')
            ->map(fn ($id) => ['user_id' => $g->idUtilisateur, 'permission_id' => $id])->all());
        $this->actingAs($g->fresh())->post('/tenues/versements', ['montant' => 1000])->assertSessionHasNoErrors();
        $sien = DB::table('tenues_versements')->where('id_ecole', $this->ecole)->where('verse_par', $g->idUtilisateur)->first();
        $this->post("/tenues/versements/{$sien->id}", ['action' => 'confirmer'])->assertSessionHasErrors('versement');

        // La grande caisse (Admin) confirme : l'argent y entre.
        $this->actingAs($this->admin)->post("/tenues/versements/{$versement->id}", ['action' => 'confirmer'])->assertSessionHasNoErrors();
        $this->assertEquals($avant + 8000, $this->grandeCaisse());
        $v = DB::table('tenues_versements')->where('id', $versement->id)->first();
        $this->assertSame('confirme', $v->statut);
        $this->assertSame('Versement tenue scolaire', DB::table('encaissement')->where('id_encaissement', $v->id_encaissement)->value('type_operation'));
        $this->post("/tenues/versements/{$versement->id}", ['action' => 'confirmer'])->assertSessionHasErrors('versement');

        // Refus du versement du gestionnaire : le montant revient dans la caisse Tenue.
        $this->post("/tenues/versements/{$sien->id}", ['action' => 'refuser', 'motif' => 'non reçu'])->assertSessionHasNoErrors();
        $this->assertEquals($avant + 8000, $this->grandeCaisse());
        $soldes = app(\App\Services\TenueScolaire\TenueScolaire::class)->soldes($this->ecole);
        $this->assertEquals(2000, $soldes['solde']);
        $this->assertEquals(8000, $soldes['verse']);
    }

    public function test_annulations(): void
    {
        $this->post('/tenues/caisse', ['libelle' => 'Caisse Tenue ZTEST']);
        $jupe = $this->article('ZTEST Jupe', 'S', 2500, 3);
        $this->post('/tenues/ventes', ['id_eleve' => $this->eleve->id_eleve, 'quantites' => [$jupe => 2], 'montant' => 1000]);
        $vente = DB::table('tenues_ventes')->where('id_ecole', $this->ecole)->first();
        $paiement = DB::table('tenues_paiements')->where('id_vente', $vente->id)->first();

        // Vente avec paiement : d'abord annuler le paiement.
        $this->post("/tenues/ventes/{$vente->id}/annuler", ['motif' => 'erreur'])->assertSessionHasErrors('motif');
        $this->post("/tenues/paiements/{$paiement->id}/annuler", ['motif' => 'erreur de saisie'])->assertSessionHasNoErrors();
        $this->post("/tenues/ventes/{$vente->id}/annuler", ['motif' => 'erreur'])->assertSessionHasNoErrors();
        $this->assertSame(3, (int) DB::table('tenues_articles')->where('id', $jupe)->value('stock'));
        $this->assertSame('annulee', DB::table('tenues_ventes')->where('id', $vente->id)->value('statut'));

        // Correction d'inventaire : motif obligatoire, pas de stock négatif.
        $this->post('/tenues/stock', ['id_article' => $jupe, 'type' => 'ajustement', 'quantite' => -1])->assertSessionHasErrors('motif');
        $this->post('/tenues/stock', ['id_article' => $jupe, 'type' => 'ajustement', 'quantite' => -5, 'motif' => 'inventaire'])->assertSessionHasErrors('quantite');
        $this->post('/tenues/stock', ['id_article' => $jupe, 'type' => 'ajustement', 'quantite' => -1, 'motif' => 'abîmée'])->assertSessionHasNoErrors();
        $this->assertSame(2, (int) DB::table('tenues_articles')->where('id', $jupe)->value('stock'));
    }

    public function test_vente_groupee(): void
    {
        $eleves = DB::table('eleve')->where('id_ecole', $this->ecole)->where('id_classe', $this->eleve->id_classe)->where('id_annee', $this->eleve->id_annee)
            ->where('etat_dossier', 0)->limit(2)->pluck('id_eleve')->all();
        if (count($eleves) < 2) {
            $this->markTestSkipped('Il faut deux élèves dans la même classe.');
        }
        $this->post('/tenues/caisse', ['libelle' => 'Caisse Tenue ZTEST']);
        $chemiseM = $this->article('ZTEST Chemise', 'M', 3000, 3);
        $chemiseL = $this->article('ZTEST Chemise', 'L', 3000, 2);
        $pantalon = $this->article('ZTEST Pantalon', 'M', 4000, 2);
        $k = fn ($l) => base64_encode($l);
        $envoi = fn (array $tailles, array $extra = []) => $this->post('/tenues/ventes/groupe', $extra + [
            'kit' => [$k('ZTEST Chemise') => 2, $k('ZTEST Pantalon') => 1],
            'eleves' => [
                $eleves[0] => ['choisi' => 1, 'taille' => [$k('ZTEST Chemise') => $tailles[0], $k('ZTEST Pantalon') => $pantalon], 'montant' => 2000],
                $eleves[1] => ['choisi' => 1, 'taille' => [$k('ZTEST Chemise') => $tailles[1], $k('ZTEST Pantalon') => $pantalon], 'montant' => 0],
            ],
        ]);

        // Deux élèves en taille L (4 chemises L, 2 en stock) : rien n'est enregistré.
        $envoi([$chemiseL, $chemiseL])->assertSessionHasErrors('eleves');
        $this->assertSame(0, DB::table('tenues_ventes')->where('id_ecole', $this->ecole)->count());
        $this->assertSame(2, (int) DB::table('tenues_articles')->where('id', $chemiseL)->value('stock'));

        // M et L : deux ventes, un paiement (le second élève paiera plus tard).
        $envoi([$chemiseM, $chemiseL])->assertSessionHasNoErrors()->assertSessionHas('recus_a_imprimer');
        $ventes = DB::table('tenues_ventes')->where('id_ecole', $this->ecole)->orderBy('id')->get();
        $this->assertCount(2, $ventes);
        $this->assertEquals([10000, 10000], $ventes->pluck('montant_total')->map(fn ($m) => (float) $m)->all());
        $this->assertSame([1, 0, 0], [(int) DB::table('tenues_articles')->where('id', $chemiseM)->value('stock'),
            (int) DB::table('tenues_articles')->where('id', $chemiseL)->value('stock'), (int) DB::table('tenues_articles')->where('id', $pantalon)->value('stock')]);
        $paiements = session('recus_a_imprimer');
        $this->assertCount(1, $paiements);
        $this->get('/tenues/recus?ids='.implode(',', $paiements))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_acces_sans_permission(): void
    {
        $g = User::withoutGlobalScopes()->create(['nomPrenom' => 'Gestionnaire Sans Tenue', 'email' => 'gestionnaire.sanstenue'.rand(1000, 9999).'@charge.kalannet.test',
            'pwd' => bcrypt('x'), 'droit' => 'Gestionnaire', 'idEcole' => $this->ecole, 'statut' => 1, 'doit_changer_mdp' => 0]);
        $this->actingAs($g)->get('/tenues/ventes')->assertForbidden();
        $this->post('/tenues/caisse', ['libelle' => 'X'])->assertForbidden();

        DB::table('user_permission')->insert(['user_id' => $g->idUtilisateur, 'permission_id' => DB::table('permissions')->where('name', 'tenues_vendre')->value('id')]);
        $this->actingAs($g->fresh())->get('/tenues/ventes')->assertOk();
        $this->post('/tenues/caisse', ['libelle' => 'X'])->assertForbidden();
        $this->post('/tenues/articles', ['libelle' => 'X', 'prix' => 1])->assertForbidden();
    }
}
