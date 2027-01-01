<?php

namespace Tests\Integration;

use App\Models\AffectationModule;
use App\Models\SessionModule;
use App\Models\User;
use App\Support\Modulaire\FraisCorrection;
use Illuminate\Support\Facades\DB;

/** Formation modulaire, lot 4 : formateurs des modules et frais de correction. */
class FraisCorrectionTest extends IntegrationTestCase
{
    use PreparationModulaire { setUp as setUpModulaire; }

    private User $enseignant;
    private int $autre;

    protected function setUp(): void
    {
        $this->setUpModulaire();
        $this->enseignant = User::withoutGlobalScopes()->where('idEcole', $this->ecole)->where('droit', 'Enseignant')
            ->where('statut', 1)->whereNotNull('id_enseignant')->first();
        // Un second enseignant, propre au test (l'école peut n'en avoir qu'un).
        $this->autre = (int) DB::table('enseignants')->insertGetId([
            'nom_prenom_enseignant' => 'ZTEST Second Formateur', 'telephone_enseignant' => '70000000', 'matricule' => 'ZTEST-2',
            'id_ecole' => $this->ecole, 'is_deleted' => 0,
        ]);
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['statut' => 'public', 'modulaire_frais_mode' => null, 'modulaire_frais_montant' => null]);
    }

    private function permettre(User $user, array $permissions): User
    {
        DB::table('user_permission')->where('user_id', $user->idUtilisateur)->delete();
        DB::table('user_permission')->insert(DB::table('permissions')->whereIn('name', $permissions)->pluck('id')
            ->map(fn ($id) => ['user_id' => $user->idUtilisateur, 'permission_id' => $id])->all());

        return $user->fresh();
    }

    private function sessionDuModule(int $numero = 1): SessionModule
    {
        return SessionModule::withoutGlobalScopes()->where('id_classe', $this->classe->id_classe)
            ->where('id_module', $this->m1->id_module)->where('numero', $numero)->firstOrFail();
    }

    private function affecter(?int $idEnseignant): void
    {
        $this->post("/modulaire/classes/{$this->classe->id_classe}/formateurs", ['formateurs' => [$this->m1->id_module => $idEnseignant]])
            ->assertRedirect();
    }

    public function test_formateur_affecte_devient_correcteur_et_bloque_les_autres(): void
    {
        $this->get("/modulaire/classes/{$this->classe->id_classe}/formateurs")->assertOk()->assertSee('Module test 1');
        $this->affecter($this->autre);
        $this->assertSame($this->autre, AffectationModule::formateur($this->classe->id_classe, $this->m1->id_module));

        // L'Admin saisit : le correcteur par défaut est le formateur affecté.
        $this->saisir($this->m1, 1, ['Awa' => 70])->assertRedirect();
        $this->assertSame($this->autre, (int) $this->sessionDuModule()->id_enseignant);
        $this->get("/modulaire/classes/{$this->classe->id_classe}")->assertOk()->assertSee('Formateurs des modules');

        // Un autre enseignant ne saisit pas ce module.
        $this->actingAs($this->permettre($this->enseignant, ['modulaire_notes_saisie']));
        $this->saisir($this->m1, 1, ['Awa' => 20])->assertForbidden();
        // Il saisit un module sans formateur, et le retrouve dans « Mes modules » une fois affecté.
        $this->saisir($this->m2, 1, ['Awa' => 50])->assertRedirect();

        $this->actingAs($this->adminComplet($this->ecole));
        $this->affecter(null); // « — aucun — » dans la liste
        $this->assertNull(AffectationModule::formateur($this->classe->id_classe, $this->m1->id_module));
        $this->post("/modulaire/classes/{$this->classe->id_classe}/formateurs", ['formateurs' => [$this->m2->id_module => $this->enseignant->id_enseignant]]);
        $this->actingAs($this->enseignant->fresh());
        $this->get('/modulaire/classes')->assertOk()->assertSee('Mes modules')->assertSee('Module test 2');
    }

    public function test_frais_figes_a_l_arret_absents_exclus(): void
    {
        $this->affecter($this->enseignant->id_enseignant);
        $this->saisir($this->m1, 1, ['Awa' => 70, 'Bakary' => 40], ['Coumba'])->assertRedirect();
        $this->post($this->url($this->m1, 'arreter'))->assertRedirect();

        $s = $this->sessionDuModule();
        $this->assertSame(2, (int) $s->copies);
        $this->assertSame('copie', $s->mode_correction);
        $this->assertSame(950, (int) $s->frais_correction);

        // Nouveau tarif : la session arrêtée garde le sien.
        $this->put('/configuration/modulaire/frais-correction', ['mode' => 'copie', 'montant' => 600])->assertRedirect();
        $this->assertSame(950, (int) $this->sessionDuModule()->fresh()->frais_correction);

        // Une note ajoutée après l'arrêt : une copie de plus, au tarif figé.
        $this->saisir($this->m1, 1, ['Awa' => 70, 'Bakary' => 40, 'Coumba' => 55], [], ['motif' => 'Copie retrouvée'])->assertSessionHasNoErrors();
        $s = $this->sessionDuModule()->fresh();
        $this->assertSame(3, (int) $s->copies);
        $this->assertSame(1425, (int) $s->frais_correction);

        // Session suivante (rattrapage de Bakary) au nouveau tarif, même correcteur.
        $this->post($this->url($this->m1, 'session-suivante'))->assertRedirect();
        $this->saisir($this->m1, 2, ['Bakary' => 65])->assertRedirect();
        $this->post($this->url($this->m1, 'arreter'))->assertRedirect();
        $s2 = $this->sessionDuModule(2);
        $this->assertSame((int) $this->enseignant->id_enseignant, (int) $s2->id_enseignant);
        $this->assertSame(600, (int) $s2->frais_correction);

        $etat = FraisCorrection::etat($this->ecole, (int) now()->year, (int) now()->month, (int) $this->enseignant->id_enseignant);
        $this->assertSame(2025, $etat['enseignants']->first()['du']);
    }

    public function test_reglages(): void
    {
        $ecole = fn () => \App\Models\Ecole::withoutGlobalScopes()->find($this->ecole);
        $this->assertSame(['mode' => 'copie', 'montant' => 475, 'par_defaut' => true], FraisCorrection::reglage($ecole()));

        DB::table('ecole')->where('idEcole', $this->ecole)->update(['statut' => 'Privé']);
        $this->assertSame('aucun', FraisCorrection::reglage($ecole())['mode']);

        $this->put('/configuration/modulaire/frais-correction', ['mode' => 'module'])->assertSessionHasErrors('montant');
        $this->put('/configuration/modulaire/frais-correction', ['mode' => 'module', 'montant' => 5000])->assertRedirect();
        $this->assertSame(['mode' => 'module', 'montant' => 5000, 'par_defaut' => false], FraisCorrection::reglage($ecole()));
        $this->assertSame(5000, FraisCorrection::montant('module', 5000, 12));
        $this->assertSame(0, FraisCorrection::montant('module', 5000, 0));

        $this->put('/configuration/modulaire/frais-correction', ['mode' => 'defaut'])->assertRedirect();
        $this->assertTrue(FraisCorrection::reglage($ecole())['par_defaut']);
        $this->get('/configuration/modulaire')->assertOk()->assertSee('Frais de correction');
    }

    public function test_paiement_et_droits_de_consultation(): void
    {
        $this->affecter($this->enseignant->id_enseignant);
        $this->saisir($this->m1, 1, ['Awa' => 70, 'Bakary' => 40, 'Coumba' => 80])->assertRedirect();
        $this->post($this->url($this->m1, 'arreter'))->assertRedirect();
        // Une session d'un autre correcteur, qui ne doit pas apparaître chez l'enseignant.
        $this->saisir($this->m2, 1, ['Awa' => 70], [], ['id_enseignant' => $this->autre])->assertRedirect();
        $this->post($this->url($this->m2, 'arreter'))->assertRedirect();

        [$annee, $mois] = [(int) now()->year, (int) now()->month];
        $nom = DB::table('enseignants')->where('id_enseignant', $this->enseignant->id_enseignant)->value('nom_prenom_enseignant');
        $nomAutre = DB::table('enseignants')->where('id_enseignant', $this->autre)->value('nom_prenom_enseignant');
        $this->get("/modulaire/frais-correction?annee={$annee}&mois={$mois}")->assertOk()->assertSee($nom)->assertSee($nomAutre)->assertSee('1 425');

        $caisse = DB::table('caisse')->where('id_ecole', $this->ecole)->where('status', 1)->first();
        if (!$caisse) {
            $idCaisse = DB::table('caisse')->insertGetId(['libelle' => 'Caisse test', 'reference' => 'ZTEST-CAISSE', 'montant_initial' => 0, 'montant_net' => 0, 'id_ecole' => $this->ecole, 'status' => 1, 'created_at' => now()]);
            $caisse = DB::table('caisse')->where('id_caisse', $idCaisse)->first();
        }
        DB::table('caisse')->where('id_caisse', $caisse->id_caisse)->update(['montant_net' => 1000]);
        $payer = fn ($montant) => $this->post('/modulaire/frais-correction/paiements', [
            'id_enseignant' => $this->enseignant->id_enseignant, 'annee' => $annee, 'mois' => $mois, 'montant' => $montant, 'date_paiement' => now()->toDateString(),
        ]);

        $payer(1500)->assertSessionHasErrors('montant');      // plus que le reste
        $payer(1200)->assertSessionHasErrors('montant');      // plus que la caisse
        $this->assertSame(0, DB::table('salaire')->where('reference', FraisCorrection::reference((int) $this->enseignant->id_enseignant, $annee, $mois))->count());

        $payer(1000)->assertRedirect()->assertSessionHasNoErrors();
        $salaire = DB::table('salaire')->where('reference', FraisCorrection::reference((int) $this->enseignant->id_enseignant, $annee, $mois))->first();
        $this->assertSame('correction', $salaire->type_paiement);
        $this->assertSame(1425, (int) $salaire->montant_a_payer);
        $this->assertSame(1000, (int) DB::table('ligne_salaire')->where('id_salaire', $salaire->id_salaire)->sum('montant_verse'));
        $this->assertSame(0, (int) DB::table('caisse')->where('id_caisse', $caisse->id_caisse)->value('montant_net'));
        $this->assertTrue(DB::table('decaissement')->where('id_caisse', $caisse->id_caisse)->where('montant_decaissement', 1000)->where('motif_decaissement', 'like', 'Frais de correction%')->exists());
        $this->assertSame(425, FraisCorrection::etat($this->ecole, $annee, $mois, (int) $this->enseignant->id_enseignant)['enseignants']->first()['reste']);

        $this->get("/modulaire/frais-correction/pdf?annee={$annee}&mois={$mois}")->assertOk()->assertHeader('content-type', 'application/pdf');
        // Fiche d'un seul enseignant : un bouton par enseignant, un PDF à son nom.
        $id = $this->enseignant->id_enseignant;
        $this->get("/modulaire/frais-correction?annee={$annee}&mois={$mois}")->assertSee('Fiche PDF')
            ->assertSee(e(route('modulaire.frais.pdf', ['annee' => $annee, 'mois' => $mois, 'enseignant' => $id])), false);
        $filtree = $this->get("/modulaire/frais-correction?annee={$annee}&mois={$mois}&enseignant={$id}")->assertOk()
            ->assertSee('Tous les enseignants')->assertSee('Fiche en PDF')->assertSee('Total du mois : 1 425', false)->getContent();
        $this->assertSame(1, substr_count($filtree, 'bloc-frais-enseignant"'));      // l'autre correcteur n'a plus de bloc
        $this->get("/modulaire/frais-correction/pdf?annee={$annee}&mois={$mois}&enseignant={$id}")->assertOk()
            ->assertHeader('content-type', 'application/pdf')->assertHeader('content-disposition', "inline; filename=frais-correction-{$annee}-".sprintf('%02d', $mois)."-{$id}.pdf");

        // L'enseignant ne voit que ses frais et ne paie pas.
        $this->actingAs($this->permettre($this->enseignant, ['modulaire_notes_saisie']));
        $this->get("/modulaire/frais-correction?annee={$annee}&mois={$mois}")->assertOk()->assertSee($nom)->assertDontSee($nomAutre);
        $payer(100)->assertForbidden();
        $this->get('/modulaire/classes')->assertOk()->assertSee('Frais de correction');

        // Sans aucune permission modulaire : refusé.
        $this->actingAs($this->permettre($this->enseignant, []));
        $this->get('/modulaire/frais-correction')->assertForbidden();
    }

    /** État sur une période (année scolaire, du … au …) : somme des mois, détail par mois, paiement du plus ancien. */
    public function test_etat_sur_une_periode_et_paiement_sur_plusieurs_mois(): void
    {
        $this->affecter($this->enseignant->id_enseignant);
        $this->saisir($this->m1, 1, ['Awa' => 70, 'Bakary' => 40])->assertRedirect();
        $this->post($this->url($this->m1, 'arreter'))->assertRedirect();
        $this->saisir($this->m2, 1, ['Awa' => 70], [], ['id_enseignant' => $this->enseignant->id_enseignant])->assertRedirect();
        $this->post($this->url($this->m2, 'arreter'))->assertRedirect();
        $avant = now()->subMonthNoOverflow()->startOfMonth()->addDays(9);
        $this->sessionDuModule()->update(['date_session' => $avant->toDateString()]);
        SessionModule::withoutGlobalScopes()->where('id_classe', $this->classe->id_classe)->where('id_module', $this->m2->id_module)
            ->update(['date_session' => now()->toDateString()]);
        $id = (int) $this->enseignant->id_enseignant;

        $du = $avant->copy()->startOfMonth()->toDateString();
        $au = now()->endOfMonth()->toDateString();
        $ligne = FraisCorrection::etatPeriode($this->ecole, $du, $au, $id)['enseignants']->first();
        $this->assertSame(950 + 475, $ligne['du']);
        $this->assertCount(2, $ligne['mois']);
        $this->assertSame([950, 475], $ligne['mois']->pluck('du')->all());
        // Le mois seul ne voit que sa session.
        $this->assertSame(475, FraisCorrection::etat($this->ecole, (int) now()->year, (int) now()->month, $id)['enseignants']->first()['du']);

        $this->get("/modulaire/frais-correction?periode=libre&du={$du}&au={$au}")->assertOk()
            ->assertSee('Par mois')->assertSee('Total de la période : 1 425', false);
        $this->get('/modulaire/frais-correction?periode=annee')->assertOk()->assertSee('Année scolaire');
        $this->get("/modulaire/frais-correction/pdf?periode=libre&du={$du}&au={$au}")->assertOk()->assertHeader('content-type', 'application/pdf');

        $idCaisse = DB::table('caisse')->where('id_ecole', $this->ecole)->where('status', 1)->value('id_caisse')
            ?? DB::table('caisse')->insertGetId(['libelle' => 'Caisse test', 'reference' => 'ZTEST-CAISSE', 'montant_initial' => 0, 'montant_net' => 0, 'id_ecole' => $this->ecole, 'status' => 1, 'created_at' => now()]);
        DB::table('caisse')->where('id_caisse', $idCaisse)->update(['montant_net' => 5000]);
        // 1 100 sur la période : 950 soldent le mois le plus ancien, 150 vont au mois en cours.
        $this->post('/modulaire/frais-correction/paiements', ['id_enseignant' => $id, 'periode' => 'libre', 'du' => $du, 'au' => $au,
            'montant' => 1100, 'date_paiement' => now()->toDateString()])->assertSessionHasNoErrors()->assertRedirect();
        $paye = fn ($date) => (int) DB::table('ligne_salaire')->join('salaire', 'salaire.id_salaire', '=', 'ligne_salaire.id_salaire')
            ->where('salaire.reference', FraisCorrection::reference($id, (int) $date->year, (int) $date->month))->sum('montant_verse');
        $this->assertSame(950, $paye($avant));
        $this->assertSame(150, $paye(now()));
        $this->assertSame(325, FraisCorrection::etatPeriode($this->ecole, $du, $au, $id)['enseignants']->first()['reste']);
        $this->assertSame(3900, (int) DB::table('caisse')->where('id_caisse', $idCaisse)->value('montant_net'));
    }

    public function test_sans_correcteur_ignore_l_historique_repris_sans_date(): void
    {
        [$annee, $mois] = [(int) now()->year, (int) now()->month];
        // Session arrêtée dans KalanNet, sans correcteur : signalée, avec un lien vers sa saisie.
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['modulaire_frais_mode' => FraisCorrection::COPIE, 'modulaire_frais_montant' => 500]);
        $this->saisir($this->m1, 1, ['Awa' => 70])->assertRedirect();
        SessionModule::withoutGlobalScopes()->where('id_classe', $this->classe->id_classe)->update(['id_enseignant' => null]);
        $this->post($this->url($this->m1, 'arreter'))->assertRedirect();
        $this->sessionDuModule()->update(['id_enseignant' => null]);

        // Historique repris : arrêté le jour de la reprise, sans date de session, sans correcteur ni tarif figé.
        $reprise = SessionModule::withoutGlobalScopes()->create([
            'id_ecole' => $this->ecole, 'id_classe' => $this->classe->id_classe, 'id_module' => $this->m2->id_module, 'numero' => 1,
        ]);
        $reprise->forceFill(['arretee_le' => now(), 'date_session' => null, 'id_enseignant' => null])->save();

        $etat = FraisCorrection::etat($this->ecole, $annee, $mois);
        $this->assertSame([$this->m1->id_module], $etat['sans_correcteur']->map(fn ($l) => $l['module']->id_module)->all());
        $this->get("/modulaire/frais-correction?annee={$annee}&mois={$mois}")->assertOk()
            ->assertSee('1 session(s) arrêtée(s) ce mois-ci sans correcteur', false)
            ->assertSee(route('modulaire.saisie', [$this->classe->id_classe, $this->m1->id_module, 'session' => 1]), false);
    }
}
