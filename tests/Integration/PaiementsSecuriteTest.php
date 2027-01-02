<?php

namespace Tests\Integration;

use App\Models\Planification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Paiements des frais scolaires : sécurité et simplicité.
 * - un même envoi (double clic, renvoi de l'application) n'est enregistré qu'une fois ;
 * - jamais de date future, jamais plus que le reste à payer ;
 * - un seul parent connu : il est le payeur sans rien choisir ;
 * - une autre école ne voit pas la fiche de paiement d'un élève ;
 * - une modification garde la trace, ne touche ni la classe ni un paiement annulé.
 */
class PaiementsSecuriteTest extends IntegrationTestCase
{
    private object $eleve;
    private Planification $frais;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $eleve = DB::table('eleve as e')
            ->join('ecole as ecole', 'ecole.idEcole', '=', 'e.id_ecole')
            ->where('ecole.statut', '!=', 'public')
            ->where('e.etat_dossier', 0)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('caisse')->whereColumn('caisse.id_ecole', 'e.id_ecole')->where('caisse.status', 1))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('utilisateurs as u')->whereColumn('u.idEcole', 'e.id_ecole')->where('u.droit', 'Admin')->where('u.statut', 1))
            ->whereRaw('(SELECT COUNT(*) FROM ligneparents_eleves r WHERE r.id_eleve = e.id_eleve) = 1')
            ->select('e.id_ecole', 'e.id_eleve', 'e.id_classe', 'e.id_annee', 'e.prenom_eleve', 'e.nom_eleve')
            ->first();
        if (!$eleve) {
            $this->markTestSkipped('Aucun élève d’école privée avec un seul parent et une caisse ouverte.');
        }

        // L'abonnement de l'école n'est pas l'objet de ce test.
        $this->withoutMiddleware([\App\Http\Middleware\EnsureActiveSubscription::class, \App\Http\Middleware\Api\EnsureActiveSubscriptionApi::class]);
        $this->eleve = $eleve;
        $this->admin = $this->adminComplet((int) $eleve->id_ecole);
        $this->frais = Planification::create([
            'motif' => 'Scolarité test sécurité',
            'id_classe' => $eleve->id_classe,
            'id_annee' => $eleve->id_annee,
            'date_debut' => now()->subMonth()->toDateString(),
            'date_fin' => now()->addMonths(6)->toDateString(),
            'montant_planification' => 50000,
        ]);
    }

    private function envoi(array $modif = []): array
    {
        return array_merge([
            'id_classe' => $this->eleve->id_classe,
            'id_annee' => $this->eleve->id_annee,
            'id_trimestre' => DB::table('trimestre')->value('id_trimestre'),
            'date_paiement' => now()->toDateString(),
            'mode_reglement' => 'mobile_money',
            'alert' => [$this->eleve->id_eleve],
            'id_eleve' => [$this->eleve->id_eleve],
            'id_planification' => [$this->frais->id_planification],
            'motif' => ['Scolarité'],
            'montant_recu' => [20000],
            // Aucun parent choisi : le seul parent connu paie.
            'parent_id' => [''],
        ], $modif);
    }

    private function payes(): int
    {
        return DB::table('paiement')->where('id_eleve', $this->eleve->id_eleve)
            ->where('id_planification', $this->frais->id_planification)->where('statut', 'valide')->count();
    }

    public function test_le_meme_envoi_n_est_enregistre_qu_une_fois(): void
    {
        $caisseAvant = (float) DB::table('caisse')->where('id_ecole', $this->eleve->id_ecole)->where('status', 1)->value('montant_net');
        $envoi = $this->envoi(['cle_operation' => (string) Str::uuid()]);
        $session = ['idEcole' => $this->eleve->id_ecole];

        $this->actingAs($this->admin)->withSession($session)->post('/finances/paiements/groupes', $envoi)
            ->assertRedirect('/finances/paiements')->assertSessionHas('success');
        // Double clic / page renvoyée : rien de plus.
        $this->actingAs($this->admin)->withSession($session)->post('/finances/paiements/groupes', $envoi)
            ->assertRedirect('/finances/paiements')->assertSessionHas('success', fn ($m) => str_contains($m, 'déjà enregistrés'));

        $this->assertSame(1, $this->payes());
        $paiement = DB::table('paiement')->where('id_eleve', $this->eleve->id_eleve)->where('id_planification', $this->frais->id_planification)->first();
        $this->assertSame('mobile_money', $paiement->mode_reglement);
        $parent = DB::table('ligneparents_eleves')->where('id_eleve', $this->eleve->id_eleve)->value('id_parent');
        $this->assertSame((string) $parent, (string) $paiement->parent, 'le seul parent est le payeur');
        $this->assertEqualsWithDelta($caisseAvant + 20000,
            (float) DB::table('caisse')->where('id_ecole', $this->eleve->id_ecole)->where('status', 1)->value('montant_net'), 0.01);

        // Même règle pour l'application mobile (file hors ligne rejouée).
        $api = ['rows' => [[
            'id_eleve' => $this->eleve->id_eleve, 'id_planification' => $this->frais->id_planification,
            'montant_recu' => 5000, 'parent_id' => null,
        ]], 'cle_operation' => 'mobile-' . Str::random(20)] + $this->envoi();
        unset($api['alert'], $api['id_eleve'], $api['id_planification'], $api['motif'], $api['montant_recu'], $api['parent_id']);
        $jeton = $this->admin->createToken('test')->plainTextToken;
        $this->withToken($jeton)->postJson('/api/v1/finances/paiements/groupes', $api)->assertCreated()->assertJsonPath('deja_traite', false);
        app('auth')->forgetGuards();
        $this->withToken($jeton)->postJson('/api/v1/finances/paiements/groupes', $api)->assertCreated()->assertJsonPath('deja_traite', true);
        $this->assertSame(2, $this->payes());
    }

    public function test_mois_payes_choisis_par_le_caissier_sur_le_recu(): void
    {
        $session = ['idEcole' => $this->eleve->id_ecole];
        $options = \App\Support\MoisPayes::options(\App\Models\AnneeScolaire::find($this->eleve->id_annee));
        [$premier, $deuxieme] = array_slice(array_keys($options), 0, 2);

        // La page de paiement propose les mois de l'année scolaire.
        $this->actingAs($this->admin)->withSession($session + ['finances_paiements_filters' => [
            'id_classe' => $this->eleve->id_classe, 'id_annee' => $this->eleve->id_annee,
        ]])->get('/finances/paiements')->assertOk()->assertSee('"moisOptions"', false)->assertSee('"'.$premier.'"', false)->assertSee('recapMoisTous', false);

        // Mois inconnu ignoré ; les mois choisis sont gardés dans l'ordre.
        $this->actingAs($this->admin)->withSession($session)->post('/finances/paiements/groupes', $this->envoi([
            'mois_payes' => [$this->eleve->id_eleve => [$deuxieme, '1999-01', $premier]],
        ]))->assertSessionHas('success');
        $paiement = \App\Models\Paiement::where('id_eleve', $this->eleve->id_eleve)->where('id_planification', $this->frais->id_planification)->latest('id_paiement')->first();
        $this->assertSame($premier.','.$deuxieme, $paiement->mois_payes);

        $libelle = \App\Support\MoisPayes::libelle($paiement->mois_payes);
        $service = app(\App\Services\Paiements\PaiementEleveReportService::class);
        foreach (['vueRecuThermique', 'vueRecu'] as $vue) {
            $html = view(...(fn ($p) => $this->{$vue}($p))->call($service, $paiement))->render();
            $this->assertStringContainsString('Mois payé', $html);
            $this->assertStringContainsString(e($libelle), $html);
        }

        // Application mobile : mêmes mois, facultatifs.
        $api = ['rows' => [[
            'id_eleve' => $this->eleve->id_eleve, 'id_planification' => $this->frais->id_planification,
            'montant_recu' => 1000, 'parent_id' => null, 'mois_payes' => [$deuxieme],
        ]]] + $this->envoi();
        unset($api['alert'], $api['id_eleve'], $api['id_planification'], $api['motif'], $api['montant_recu'], $api['parent_id']);
        $this->withToken($this->admin->createToken('test')->plainTextToken)->postJson('/api/v1/finances/paiements/groupes', $api)->assertCreated();
        $this->assertSame($deuxieme, \App\Models\Paiement::where('id_eleve', $this->eleve->id_eleve)->latest('id_paiement')->value('mois_payes'));
    }

    public function test_date_future_et_depassement_refuses_avec_le_nom_de_l_eleve(): void
    {
        $session = ['idEcole' => $this->eleve->id_ecole];
        $this->actingAs($this->admin)->withSession($session)
            ->post('/finances/paiements/groupes', $this->envoi(['date_paiement' => now()->addDays(3)->toDateString()]))
            ->assertSessionHasErrors('date_paiement');

        $this->actingAs($this->admin)->withSession($session)
            ->post('/finances/paiements/groupes', $this->envoi(['montant_recu' => [999999]]))
            ->assertSessionHas('payment_errors', fn ($erreurs) => str_contains($erreurs[0], $this->eleve->prenom_eleve)
                && str_contains($erreurs[0], 'dépasse le reste à payer'));

        $this->actingAs($this->admin)->withSession($session)
            ->post('/finances/paiements/groupes', $this->envoi(['mode_reglement' => 'bitcoin']))
            ->assertSessionHasErrors('mode_reglement');
        $this->assertSame(0, $this->payes());
    }

    public function test_une_autre_ecole_ne_voit_pas_la_fiche_de_paiement(): void
    {
        $autre = $this->autreEcole((int) $this->eleve->id_ecole);
        $adminAutre = User::withoutGlobalScopes()->where('droit', 'Admin')->where('statut', 1)->where('idEcole', $autre)->first();
        if (!$adminAutre) {
            $this->markTestSkipped('Pas d’administrateur dans une autre école.');
        }
        $adminAutre = $this->adminComplet($autre);

        $this->actingAs($adminAutre)->withSession(['idEcole' => $autre])
            ->getJson("/finances/paiements/eleves/{$this->eleve->id_eleve}/contexte")->assertNotFound();
        $this->actingAs($adminAutre)->withSession(['idEcole' => $autre])
            ->post('/finances/paiements/plans', [
                'eleve_id' => $this->eleve->id_eleve, 'annee_scolaire_id' => $this->eleve->id_annee, 'mode_paiement' => 'annuel',
            ])->assertNotFound();
    }

    public function test_modification_tracee_sans_changer_de_classe_ni_toucher_un_paiement_annule(): void
    {
        $session = ['idEcole' => $this->eleve->id_ecole];
        $this->actingAs($this->admin)->withSession($session)->post('/finances/paiements/groupes', $this->envoi());
        $paiement = DB::table('paiement')->where('id_eleve', $this->eleve->id_eleve)->where('id_planification', $this->frais->id_planification)->first();
        $champs = [
            'reference' => $paiement->reference, 'date_paiement' => now()->toDateString(),
            'motif' => 'Scolarité corrigée', 'id_classe' => $paiement->id_classe, 'id_annee' => $paiement->id_annee,
        ];

        $this->actingAs($this->admin)->withSession($session)->put("/finances/paiements/{$paiement->id_paiement}", $champs)
            ->assertSessionHas('success');
        $journal = DB::table('paiement_journal')->where('id_paiement', $paiement->id_paiement)->where('action', 'modification')->first();
        $this->assertNotNull($journal);
        $this->assertSame('Scolarité', json_decode($journal->avant, true)['motif']);
        $this->assertSame((int) $this->admin->idUtilisateur, (int) $journal->id_utilisateur);

        $autreClasse = DB::table('classe')->where('idEcole', $this->eleve->id_ecole)->where('id_classe', '!=', $paiement->id_classe)->value('id_classe');
        if ($autreClasse) {
            $this->actingAs($this->admin)->withSession($session)
                ->put("/finances/paiements/{$paiement->id_paiement}", ['id_classe' => $autreClasse] + $champs)
                ->assertSessionHasErrors('id_classe');
        }
        $this->actingAs($this->admin)->withSession($session)
            ->put("/finances/paiements/{$paiement->id_paiement}", ['date_paiement' => now()->addDays(3)->toDateString()] + $champs)
            ->assertSessionHasErrors('date_paiement');

        DB::table('caisse')->where('id_caisse', $paiement->id_caisse)->update(['montant_net' => DB::raw('GREATEST(montant_net, 1000000000)')]);
        $this->actingAs($this->admin)->withSession($session)
            ->delete("/finances/paiements/{$paiement->id_paiement}", ['motif_annulation' => 'Saisi deux fois'])->assertSessionHas('success');
        $this->assertTrue(DB::table('paiement_journal')->where('id_paiement', $paiement->id_paiement)->where('action', 'annulation')->exists());
        $this->actingAs($this->admin)->withSession($session)->put("/finances/paiements/{$paiement->id_paiement}", $champs)
            ->assertSessionHasErrors('paiement');
    }
}
