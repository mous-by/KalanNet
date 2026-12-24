<?php

namespace Tests\Integration;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Services\Bulletins\CalculBulletin;
use App\Services\Bulletins\MoyennesAnnuelles;
use Illuminate\Support\Facades\DB;

/**
 * Fondamental I, 6e année : compositions mensuelles (sur 10) et, en plus, des trimestres (sur 10) limités aux
 * matières cochées pour la classe ; moyenne annuelle = moyenne des trimestres. Données fictives, transaction annulée.
 */
class TrimestreSixiemeFondamental1Test extends IntegrationTestCase
{
    private int $ecole;
    private int $annee;
    private Classe $sixieme;
    private Classe $cinquieme;
    /** @var array<int> */
    private array $matieres = [];
    /** @var array<string, int> */
    private array $types = [];
    /** @var array<int> */
    private array $eleves = [];
    private array $trimestres = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->orderBy('idEcole')->limit(300)->pluck('idEcole') as $id) {
            if (!\App\Support\SubscriptionGate::isBlocked((int) $id) && !DB::table('ecole')->where('idEcole', $id)->value('formation_modulaire')
                && DB::table('enseignants')->where('id_ecole', $id)->exists()) {
                $this->ecole = (int) $id;
                break;
            }
        }
        $annee = isset($this->ecole) ? AnneeScolaire::enCours($this->ecole) : null;
        $this->trimestres = DB::table('trimestre')->orderBy('id_trimestre')->limit(3)->pluck('id_trimestre')->map(fn ($v) => (int) $v)->all();
        if (!$annee || count($this->trimestres) < 2) {
            $this->markTestSkipped('Aucune école classique avec Admin et abonnement en cours, ou trimestres absents.');
        }
        $this->annee = (int) $annee->id_anneeScolaire;
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['statut' => 'public']);

        foreach ([['devoir', 'DV', 20], ['composition', 'CP', 20], ['NT10', 'NT10', 10]] as [$type, $code, $valeur]) {
            $this->types[$type] = DB::table('note')->insertGetId(['typeNote' => $type, 'codeNote' => $code, 'valeur' => $valeur, 'id_ecole' => $this->ecole]);
        }
        foreach (['ZT Calcul', 'ZT Français', 'ZT Dessin'] as $nom) {
            $this->matieres[] = DB::table('matiere')->insertGetId(['nom_matiere' => $nom, 'est_lv2' => 0, 'id_ecole' => $this->ecole, 'est_franco_arabe' => 0]);
        }
        $maitre = (int) DB::table('enseignants')->where('id_ecole', $this->ecole)->value('id_enseignant');
        $cree = function (string $nom) use ($maitre) {
            $c = Classe::withoutGlobalScopes()->create(['nom_classe' => $nom, 'ordreEnseignement' => 'fondamentale1', 'idEcole' => $this->ecole]);
            foreach ($this->matieres as $m) {
                DB::table('ligneclasse')->insert(['id_matiere' => $m, 'id_classe' => $c->id_classe, 'coefficient' => 1, 'id_enseignants' => $maitre]);
            }

            return $c;
        };
        $this->sixieme = $cree('6ème année ZT');
        $this->cinquieme = $cree('5ème année ZT');
        foreach (['Awa', 'Bakary'] as $prenom) {
            $this->eleves[] = DB::table('eleve')->insertGetId([
                'nom_eleve' => 'ZTEST', 'prenom_eleve' => $prenom, 'genre_eleve' => 'F', 'lieu_naiss' => 'Ségou', 'image' => '', 'cas_social' => 0,
                'date_inscription' => now()->toDateString(), 'id_classe' => $this->sixieme->id_classe, 'id_annee' => $this->annee, 'id_ecole' => $this->ecole, 'etat_dossier' => 0,
            ]);
        }
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
    }

    private function programmer(Classe $classe, int $matiere, string $type, array $periode, string $libelle)
    {
        return $this->post('/evaluations/store', $periode + [
            'libeller' => $libelle, 'date_evaluation' => '2026-11-05', 'heure_debut' => '08:00', 'heure_fin' => '10:00',
            'id_classe' => $classe->id_classe, 'id_matiere' => $matiere, 'id_annee_scolaire' => $this->annee, 'id_note' => $this->types[$type],
        ]);
    }

    /** Programme et note (même note pour les deux élèves). */
    private function evaluer(int $matiere, string $type, array $periode, float $note): void
    {
        $libelle = 'ZT '.$type.' '.$matiere.' '.json_encode($periode);
        $this->programmer($this->sixieme, $matiere, $type, $periode, $libelle)->assertSessionHasNoErrors();
        $id = (int) DB::table('evaluation')->where('libeller', $libelle)->value('id_evaluation');
        DB::table('ligne_evaluation')->where('id_evaluation', $id)->update(['note' => $note, 'validation_status' => 'valide']);
    }

    private function bulletin(?int $trimestre, ?int $mois): array
    {
        CalculBulletin::oublier();

        return CalculBulletin::pour($this->sixieme->fresh(), $this->annee, $trimestre, $mois, 'standard')->pourEleve($this->eleves[0]);
    }

    public function test_trimestre_reserve_a_la_sixieme_et_aux_matieres_cochees(): void
    {
        [$calcul, $francais, $dessin] = $this->matieres;
        $t1 = $this->trimestres[0];

        $this->assertTrue(\App\Support\TrimestreFondamental1::concerne($this->sixieme));
        $this->assertFalse(\App\Support\TrimestreFondamental1::concerne($this->cinquieme));
        // 5e année : pas de trimestre, le mois reste obligatoire.
        $this->programmer($this->cinquieme, $calcul, 'composition', ['id_trimestre' => $t1], 'ZT cinquieme')->assertSessionHasErrors('mois');

        // Page de la classe : choix des matières composées au trimestre (Calcul et Français).
        $this->get("/classes/{$this->sixieme->id_classe}")->assertOk()->assertSee('Matières composées au trimestre');
        $this->get("/classes/{$this->cinquieme->id_classe}")->assertOk()->assertDontSee('Matières composées au trimestre');
        $this->put("/classes/{$this->sixieme->id_classe}/matieres-trimestre", ['matieres' => [$calcul, $francais, 999999999]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$calcul, $francais], \App\Support\TrimestreFondamental1::matieres($this->sixieme->id_classe));
        $this->put("/classes/{$this->cinquieme->id_classe}/matieres-trimestre", ['matieres' => [$calcul]])->assertStatus(422);

        // Dessin n'est pas composé au trimestre ; il l'est au mois.
        $this->programmer($this->sixieme, $dessin, 'composition', ['id_trimestre' => $t1], 'ZT dessin T1')->assertSessionHasErrors('id_matiere');
        $this->programmer($this->sixieme, $dessin, 'NT10', ['mois' => 11], 'ZT dessin novembre')->assertSessionHasNoErrors();
        $this->programmer($this->sixieme, $calcul, 'composition', ['id_trimestre' => $t1], 'ZT calcul T1')->assertSessionHasNoErrors();

        // Notes du trimestre sur 10, même pour un type de note sur 20.
        $id = (int) DB::table('evaluation')->where('libeller', 'ZT calcul T1')->value('id_evaluation');
        $lignes = DB::table('ligne_evaluation')->where('id_evaluation', $id)->pluck('id_ligneEvaluation')->all();
        $this->put("/evaluations/{$id}", ['id_ligneEvaluation' => $lignes, 'note' => array_fill(0, count($lignes), 15)])->assertSessionHasErrors('note.0');
        $this->put("/evaluations/{$id}", ['id_ligneEvaluation' => $lignes, 'note' => array_fill(0, count($lignes), 8)])->assertSessionHasNoErrors();
    }

    public function test_bulletins_du_trimestre_du_mois_et_de_l_annee(): void
    {
        [$calcul, $francais, $dessin] = $this->matieres;
        [$t1, $t2] = $this->trimestres;
        \App\Support\TrimestreFondamental1::enregistrer($this->sixieme, [$calcul, $francais]);

        // Mois de novembre : notes sur 10 de toutes les matières.
        $this->evaluer($calcul, 'NT10', ['mois' => 11], 6);
        $this->evaluer($francais, 'NT10', ['mois' => 11], 7);
        $this->evaluer($dessin, 'NT10', ['mois' => 11], 8);
        // Trimestre 1 : Calcul (devoir 6, composition 9) et Français (composition 6) ; Dessin non composé.
        $this->evaluer($calcul, 'devoir', ['id_trimestre' => $t1], 6);
        $this->evaluer($calcul, 'composition', ['id_trimestre' => $t1], 9);
        $this->evaluer($francais, 'composition', ['id_trimestre' => $t1], 6);
        // Trimestre 2 : Calcul 9 et Français 9 (compositions).
        $this->evaluer($calcul, 'composition', ['id_trimestre' => $t2], 9);
        $this->evaluer($francais, 'composition', ['id_trimestre' => $t2], 9);

        $mois = $this->bulletin(null, 11);
        $this->assertCount(3, $mois['matieres']);
        $this->assertEqualsWithDelta(7.0, $mois['moyenne_periode'], 0.001, 'mois : (6 + 7 + 8) / 3');

        $trim = $this->bulletin($t1, null);
        $this->assertEqualsCanonicalizing([$calcul, $francais], collect($trim['matieres'])->pluck('id_matiere')->map(fn ($v) => (int) $v)->all(), 'Dessin absent du trimestre');
        $parMatiere = collect($trim['matieres'])->keyBy('id_matiere');
        $this->assertEqualsWithDelta(8.0, $parMatiere[$calcul]->M_Gle, 0.001, 'Calcul : (6 + 2×9) / 3');
        $this->assertEqualsWithDelta(4.0, $parMatiere[$francais]->M_Gle, 0.001, 'Français : (0 + 2×6) / 3');
        $this->assertEqualsWithDelta(6.0, $trim['moyenne_periode'], 0.001, 'trimestre : (8 + 4) / 2, sans coefficients');

        // Moyenne annuelle : celle des trimestres (6 et 6), pas des mois.
        $annuel = new MoyennesAnnuelles($this->sixieme->fresh(), $this->annee);
        $this->assertFalse($annuel->mensuel());
        $this->assertSame([$t1, $t2], $annuel->periodes()->pluck('id_trimestre')->all());
        $this->assertEqualsWithDelta(6.0, $annuel->resultats()[$this->eleves[0]]['moyenne'], 0.001);
    }

    public function test_coefficients_des_matieres_du_trimestre(): void
    {
        [$calcul, $francais, $dessin] = $this->matieres;
        [$t1, $t2] = $this->trimestres;
        // Calcul coefficient 3, Français coefficient 1 (valeur hors limites refusée).
        $this->put("/classes/{$this->sixieme->id_classe}/matieres-trimestre", ['matieres' => [$calcul, $francais], 'coefficients' => [$calcul => 50]])
            ->assertSessionHasErrors('coefficients.'.$calcul);
        $this->put("/classes/{$this->sixieme->id_classe}/matieres-trimestre", ['matieres' => [$calcul, $francais], 'coefficients' => [$calcul => 3, $francais => 1, $dessin => 2]])
            ->assertSessionHasNoErrors();
        $this->assertEquals([$calcul => 3.0, $francais => 1.0], \App\Support\TrimestreFondamental1::coefficients($this->sixieme->id_classe));
        $this->get("/classes/{$this->sixieme->id_classe}")->assertOk()->assertSee('name="coefficients['.$calcul.']"', false)->assertSee('value="3"', false);

        $this->evaluer($calcul, 'NT10', ['mois' => 11], 6);
        $this->evaluer($francais, 'NT10', ['mois' => 11], 7);
        $this->evaluer($dessin, 'NT10', ['mois' => 11], 8);
        $this->evaluer($calcul, 'devoir', ['id_trimestre' => $t1], 6);
        $this->evaluer($calcul, 'composition', ['id_trimestre' => $t1], 9);
        $this->evaluer($francais, 'composition', ['id_trimestre' => $t1], 6);
        $this->evaluer($calcul, 'composition', ['id_trimestre' => $t2], 9);
        $this->evaluer($francais, 'composition', ['id_trimestre' => $t2], 9);

        // Saisie d'une composition du trimestre (type de note sur 20) : affichée sur 10, coefficient transmis à la fenêtre d'aide.
        $idCompo = (int) DB::table('evaluation')->where('libeller', 'like', 'ZT composition '.$calcul.' %"id_trimestre":'.$t1.'%')->value('id_evaluation');
        $this->get("/evaluations/{$idCompo}/edit")->assertOk()->assertSee('Note / 10')->assertSee('KalanAideSurDix', false)->assertSee('"coef":3', false);
        $idMois = (int) DB::table('evaluation')->where('libeller', 'like', 'ZT NT10 '.$calcul.' %')->value('id_evaluation');
        $this->get("/evaluations/{$idMois}/edit")->assertOk()->assertSee('const aideSurDix = null', false);
        $json = $this->getJson('/evaluations/saisie-rapide/charger?'.http_build_query(['id_classe' => $this->sixieme->id_classe, 'id_annee_scolaire' => $this->annee, 'id_note' => $this->types['composition'], 'periode' => 't'.$t1]))->assertOk()->json();
        $this->assertSame(10, (int) $json['sur']);
        $this->assertEquals([$calcul => 3.0, $francais => 1.0], collect($json['matieres'])->mapWithKeys(fn ($m) => [$m['id_matiere'] => $m['coef_trimestre']])->all());

        // Mois : toujours sans coefficient.
        $this->assertEqualsWithDelta(7.0, $this->bulletin(null, 11)['moyenne_periode'], 0.001, 'mois : (6 + 7 + 8) / 3');
        // Trimestre 1 : (8 × 3 + 4 × 1) / 4 = 7.
        $trim = $this->bulletin($t1, null);
        $this->assertTrue($trim['coef_trimestre']);
        $parMatiere = collect($trim['matieres'])->keyBy('id_matiere');
        $this->assertEqualsWithDelta(3.0, $parMatiere[$calcul]->coef, 0.001);
        $this->assertEqualsWithDelta(24.0, $parMatiere[$calcul]->M_Coef, 0.001);
        $this->assertEqualsWithDelta(7.0, $trim['moyenne_periode'], 0.001, 'trimestre : (8×3 + 4×1) / (3 + 1)');
        // Trimestre 2 : (6 × 3 + 6 × 1) / 4 = 6 ; année : (7 + 6) / 2.
        $annuel = new MoyennesAnnuelles($this->sixieme->fresh(), $this->annee);
        $this->assertEqualsWithDelta(6.5, $annuel->resultats()[$this->eleves[0]]['moyenne'], 0.001);

        // Bulletins PDF du trimestre dans chaque modèle, et tableau des notes : ils se génèrent.
        foreach (['standard', 'classique', 'essentiel', 'principales'] as $modele) {
            CalculBulletin::oublier();
            $r = $this->get("/pedagogie/bulletins/{$this->eleves[0]}/download?id_annee={$this->annee}&id_trimestre={$t1}&modele={$modele}");
            $r->assertOk();
            $this->assertStringStartsWith('%PDF', $r->getContent(), $modele);
        }
        // Générateur des bulletins (commun avec les relevés modulaires) : textes et fichiers des bulletins.
        $this->get("/pedagogie/classes/{$this->sixieme->id_classe}/bulletin-generator?id_annee={$this->annee}&id_trimestre={$t1}")->assertOk()
            ->assertSee('Génération des bulletins')->assertSee('"Bulletins"', false)->assertSee('EN_PARALLELE', false);
        CalculBulletin::oublier();
        $r = $this->get("/pedagogie/classes/{$this->sixieme->id_classe}/bulletins/tableau?id_annee={$this->annee}&id_trimestre={$t1}");
        $r->assertOk();
        $this->assertStringStartsWith('%PDF', $r->getContent());
    }

    public function test_correction_des_notes_de_trimestre_au_dessus_de_10(): void
    {
        [$calcul] = $this->matieres;
        $t1 = $this->trimestres[0];
        // Notes saisies sur 20 avant la limite à 10 (composition, type de note sur 20).
        $this->evaluer($calcul, 'composition', ['id_trimestre' => $t1], 8);
        $id = (int) DB::table('evaluation')->where('libeller', 'like', 'ZT composition '.$calcul.' %')->value('id_evaluation');
        $lignes = DB::table('ligne_evaluation')->where('id_evaluation', $id)->orderBy('id_ligneEvaluation')->pluck('id_ligneEvaluation')->all();
        DB::table('ligne_evaluation')->where('id_ligneEvaluation', $lignes[0])->update(['note' => 16]);
        DB::table('ligne_evaluation')->where('id_ligneEvaluation', $lignes[1])->update(['note' => 9]);

        $this->artisan('kalannet:notes-trimestre-6e', ['--ecole' => $this->ecole])->expectsOutputToContain('Simulation')->assertSuccessful();
        $this->assertEquals(16.0, (float) DB::table('ligne_evaluation')->where('id_ligneEvaluation', $lignes[0])->value('note'));

        $avant = \Illuminate\Support\Facades\Storage::disk('local')->files('sauvegardes');
        $this->artisan('kalannet:notes-trimestre-6e', ['--ecole' => $this->ecole, '--appliquer' => true])->expectsOutputToContain('ramenées sur 10')->assertSuccessful();
        $this->assertEquals(8.0, (float) DB::table('ligne_evaluation')->where('id_ligneEvaluation', $lignes[0])->value('note'), '16/20 -> 8/10');
        $this->assertEquals(4.5, (float) DB::table('ligne_evaluation')->where('id_ligneEvaluation', $lignes[1])->value('note'), '9/20 -> 4,5/10');
        $nouveaux = array_diff(\Illuminate\Support\Facades\Storage::disk('local')->files('sauvegardes'), $avant);
        $this->assertCount(1, $nouveaux);
        $sauvegarde = json_decode(\Illuminate\Support\Facades\Storage::disk('local')->get(reset($nouveaux)), true);
        $this->assertEquals(16, (float) $sauvegarde[$id]['notes'][$lignes[0]]);
        \Illuminate\Support\Facades\Storage::disk('local')->delete($nouveaux);

        // Plus rien à corriger.
        $this->artisan('kalannet:notes-trimestre-6e', ['--ecole' => $this->ecole])->expectsOutputToContain('Aucune note')->assertSuccessful();
    }
}
