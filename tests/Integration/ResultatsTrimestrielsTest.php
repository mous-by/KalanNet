<?php

namespace Tests\Integration;

use App\Http\Controllers\ResultatsTrimestrielsController;
use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\Classe;
use App\Models\User;
use App\Services\Rapports\MoyenneTrimestrielle;
use App\Services\Rapports\ResultatsCompositions;
use Illuminate\Support\Facades\DB;

/** Moyenne trimestrielle (Fondamental I) et résultats des compositions : calculs et PDF. */
class ResultatsTrimestrielsTest extends IntegrationTestCase
{
    private int $ecole;

    private User $admin;

    private int $annee;

    private int $evaluation;

    private int $enseignant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $this->ecole = (int) User::withoutGlobalScopes()->where('droit', 'Admin')->where('statut', 1)->whereNotNull('idEcole')->value('idEcole');
        if (!$this->ecole) {
            $this->markTestSkipped('Aucun Admin dans la base locale.');
        }
        $this->admin = $this->adminComplet($this->ecole);
        $this->annee = (int) \App\Support\AnneeAffichee::id($this->ecole);
        $this->evaluation = (int) DB::table('evaluation')->insertGetId(['libeller' => 'ZT compositions', 'date_evaluation' => '2026-11-20', 'heure_debut' => '08:00', 'heure_fin' => '10:00']);
        $this->enseignant = (int) DB::table('enseignants')->where('id_ecole', $this->ecole)->value('id_enseignant');
        $this->actingAs($this->admin)->withSession(['idEcole' => $this->ecole]);
    }

    /** @param array<int, array{0: string, 1: string, 2: string}> $eleves prénom, genre → id */
    private function classe(string $nom, string $ordre, array $matieres, array $eleves): array
    {
        $classe = (int) DB::table('classe')->insertGetId(['nom_classe' => $nom, 'ordreEnseignement' => $ordre, 'idEcole' => $this->ecole]);
        $ids = [];
        foreach ($matieres as $libelle => [$coef, $lv2]) {
            $ids[$libelle] = (int) DB::table('matiere')->insertGetId(['nom_matiere' => $libelle, 'est_lv2' => $lv2, 'id_ecole' => $this->ecole]);
            DB::table('ligneclasse')->insert(['id_matiere' => $ids[$libelle], 'id_classe' => $classe, 'coefficient' => $coef]);
        }
        $idsEleves = [];
        foreach ($eleves as [$prenom, $genre, $lv2]) {
            $idsEleves[$prenom] = (int) DB::table('eleve')->insertGetId([
                'prenom_eleve' => $prenom, 'nom_eleve' => 'ZTRES', 'genre_eleve' => $genre, 'date_naissance' => '2012-01-01', 'lieu_naiss' => 'Bamako',
                'id_classe' => $classe, 'id_annee' => $this->annee, 'id_ecole' => $this->ecole, 'date_inscription' => now()->toDateString(),
                'image' => '', 'cas_social' => 'Normal', 'etat_dossier' => 0, 'matricule' => 'ZTRES'.$prenom, 'id_matiere_lv2' => $lv2 ? $ids[$lv2] : null,
            ]);
        }

        return [$classe, $ids, $idsEleves];
    }

    private function note(int $classe, int $matiere, int $eleve, float $valeur, string $type, ?int $mois = null): void
    {
        $idNote = (int) DB::table('note')->whereRaw('LOWER(typeNote) = ?', [$type])->value('id_note');
        DB::table('ligne_evaluation')->insert(['id_evaluation' => $this->evaluation, 'id_classe' => $classe, 'id_matiere' => $matiere, 'id_annee_scolaire' => $this->annee,
            'id_trimestre' => 1, 'id_note' => $idNote, 'id_eleve' => $eleve, 'note' => $valeur, 'validation_status' => 'valide', 'id_enseignant' => $this->enseignant, 'mois' => $mois]);
    }

    public function test_resultats_des_compositions(): void
    {
        [$classe, $m, $e] = $this->classe('ZT 8e A', 'fondamentale2', ['ZT Maths' => [3, 0], 'ZT Français' => [2, 0], 'ZT Allemand' => [1, 1]],
            [['Awa', 'Féminin', 'ZT Allemand'], ['Moussa', 'Masculin', null], ['Ali', 'Masculin', null]]);
        $this->note($classe, $m['ZT Maths'], $e['Awa'], 14, 'composition');
        $this->note($classe, $m['ZT Français'], $e['Awa'], 10, 'composition');
        $this->note($classe, $m['ZT Allemand'], $e['Awa'], 12, 'composition');
        $this->note($classe, $m['ZT Maths'], $e['Awa'], 2, 'devoir');          // un devoir ne compte pas
        $this->note($classe, $m['ZT Maths'], $e['Moussa'], 6, 'composition');
        $this->note($classe, $m['ZT Français'], $e['Moussa'], 8, 'composition');
        // Ali n'a pas composé.

        $r = ResultatsCompositions::calculer(Classe::find($classe), $this->annee, 1);
        $this->assertEquals([20, 10], [$r['sur'], $r['seuil']]);
        $this->assertSame(['ZT Maths', 'ZT Français', 'ZT Allemand'], array_map(fn ($x) => $x->nom, $r['matieres']));
        $this->assertEqualsWithDelta((14 * 3 + 10 * 2 + 12) / 6, $r['eleves'][$e['Awa']]->moyenne, 0.001);
        $this->assertEqualsWithDelta((6 * 3 + 8 * 2) / 5, $r['eleves'][$e['Moussa']]->moyenne, 0.001);
        $this->assertFalse($r['eleves'][$e['Moussa']]->notes[$m['ZT Allemand']]); // LV2 non choisie
        $this->assertNull($r['eleves'][$e['Ali']]->moyenne);

        $total = $r['groupes']['Total'];
        $this->assertSame([3, 2, 1], [$total['effectif'], $total['ont_compose'], $total['moyenne_obtenue']]);
        $this->assertSame([2, 1, 0], [$r['groupes']['Garçons']['effectif'], $r['groupes']['Garçons']['ont_compose'], $r['groupes']['Garçons']['moyenne_obtenue']]);
        $this->assertEqualsWithDelta(10.0, $total['matieres'][$m['ZT Maths']], 0.001);

        $maths = $r['statistiques']['ZT Maths'];
        $this->assertSame(['effectif' => 3, 'ont_compose' => 2, 'moyenne_obtenue' => 1, 'taux' => 50.0], $maths['T']);
        $this->assertSame(['effectif' => 1, 'ont_compose' => 1, 'moyenne_obtenue' => 1, 'taux' => 100.0], $r['statistiques']['ZT Allemand']['T']);
        $this->assertSame(1, $r['statistiques']['Moyenne générale']['F']['moyenne_obtenue']);

        $pdf = $this->get(route('pedagogie.resultats-trimestriels.pdf', ['document' => 'compositions', 'id_annee' => $this->annee, 'periode_compo' => 'T1', 'classes' => [$classe]]))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_resultats_des_compositions_d_un_mois(): void
    {
        // Fondamental II : composition du mois de novembre ; celle d'octobre ne compte pas.
        [$classe, $m, $e] = $this->classe('ZT 9e B', 'fondamentale2', ['ZT Maths' => [2, 0]], [['Awa', 'Féminin', null], ['Ali', 'Masculin', null]]);
        $this->note($classe, $m['ZT Maths'], $e['Awa'], 15, 'composition', 11);
        $this->note($classe, $m['ZT Maths'], $e['Awa'], 4, 'composition', 10);
        $this->note($classe, $m['ZT Maths'], $e['Ali'], 7, 'composition', 11);
        $r = ResultatsCompositions::calculer(Classe::find($classe), $this->annee, 1, 11);
        $this->assertEqualsWithDelta(15.0, $r['eleves'][$e['Awa']]->moyenne, 0.001);
        $this->assertSame(1, $r['groupes']['Total']['moyenne_obtenue']);

        // Fondamental I : moyenne des notes du mois (NT10), sur 10.
        [$classe1, $m1, $e1] = $this->classe('ZT 2e A', 'fondamentale1', ['ZT Lecture' => [1, 0]], [['Fanta', 'Féminin', null]]);
        $this->note($classe1, $m1['ZT Lecture'], $e1['Fanta'], 6, 'nt10', 11);
        $this->note($classe1, $m1['ZT Lecture'], $e1['Fanta'], 8, 'nt10', 11);
        $r1 = ResultatsCompositions::calculer(Classe::find($classe1), $this->annee, 1, 11);
        $this->assertSame(10, $r1['sur']);
        $this->assertEqualsWithDelta(7.0, $r1['eleves'][$e1['Fanta']]->moyenne, 0.001);

        $this->get(route('pedagogie.resultats-trimestriels'))->assertOk()->assertSee('Composition du mois')->assertSee('value="M11"', false);
        // Composition du mois : Fondamental I seulement ; le Fondamental II seul est refusé, au trimestre il passe.
        $this->get(route('pedagogie.resultats-trimestriels.pdf', ['document' => 'compositions', 'id_annee' => $this->annee, 'periode_compo' => 'M11', 'classes' => [$classe]]))->assertSessionHasErrors('classes');
        $this->get(route('pedagogie.resultats-trimestriels'))->assertSee('(trimestre seulement)');
        $pdf = $this->get(route('pedagogie.resultats-trimestriels.pdf', ['document' => 'compositions', 'id_annee' => $this->annee, 'periode_compo' => 'M11', 'classes' => [$classe, $classe1]]))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_moyenne_trimestrielle(): void
    {
        // 6e année : compositions mensuelles et trimestre, sur 10.
        [$classe, $m, $e] = $this->classe('ZT 6e A', 'fondamentale1', ['ZT Calcul' => [1, 0]],
            [['Fanta', 'Féminin', null], ['Issa', 'Masculin', null], ['Oumar', 'Masculin', null]]);
        foreach (['Fanta' => 8, 'Issa' => 5, 'Oumar' => 8] as $prenom => $n) {
            $this->note($classe, $m['ZT Calcul'], $e[$prenom], $n, 'nt10', 10); // note du mois (NT10)
        }

        $r = MoyenneTrimestrielle::calculer(Classe::find($classe), $this->annee, 1, 10, 11);
        $this->assertSame(10, $r['sur']);
        $this->assertCount(3, $r['lignes']);
        $fanta = $r['lignes'][$e['Fanta']];
        $this->assertNotNull($fanta->mois1);
        $this->assertNull($fanta->mois2);
        // Fanta et Oumar ex æquo premiers, Issa troisième.
        $this->assertSame([1, 1, 3], [$fanta->rang, $r['lignes'][$e['Oumar']]->rang, $r['lignes'][$e['Issa']]->rang]);

        // Fondamental II : sur 20 ; une autre classe du Fondamental I n'a pas de moyenne trimestrielle.
        [$f2, $mf2, $ef2] = $this->classe('ZT 8e C', 'fondamentale2', ['ZT Maths' => [2, 0]], [['Kadia', 'Féminin', null]]);
        $this->note($f2, $mf2['ZT Maths'], $ef2['Kadia'], 14, 'composition', 10);
        $rf2 = MoyenneTrimestrielle::calculer(Classe::find($f2), $this->annee, 1, 10, 11);
        $this->assertSame(20, $rf2['sur']);
        $this->assertEqualsWithDelta(14.0, $rf2['lignes'][$ef2['Kadia']]->mois1, 0.001);
        // Moy. test = moyenne des deux mois ; moyenne générale = (Moy. test + trimestre) ÷ 2.
        $kadia = $rf2['lignes'][$ef2['Kadia']];
        $this->assertEqualsWithDelta(14.0, $kadia->test, 0.001);
        $this->assertEqualsWithDelta($kadia->trimestre === null ? 14.0 : (14.0 + $kadia->trimestre) / 2, $kadia->generale, 0.001);
        [$f1] = $this->classe('ZT 3e A', 'fondamentale1', [], []);
        $this->get(route('pedagogie.resultats-trimestriels.pdf', ['document' => 'moyenne', 'id_annee' => $this->annee, 'id_trimestre' => 1, 'classes' => [$f1]]))->assertNotFound();

        $this->get(route('pedagogie.resultats-trimestriels'))->assertOk()->assertSee('ZT 6e A')->assertSee('ZT 8e C')->assertSee('Moyenne trimestrielle');
        $pdf = $this->get(route('pedagogie.resultats-trimestriels.pdf', ['document' => 'moyenne', 'id_annee' => $this->annee, 'id_trimestre' => 1, 'mois1' => 10, 'mois2' => 11, 'classes' => [$classe, $f2]]))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_libelle_et_acces(): void
    {
        $this->assertSame('1er trimestre', ResultatsTrimestrielsController::libelleTrimestre('1 trimestre'));
        $this->assertSame('2e trimestre', ResultatsTrimestrielsController::libelleTrimestre('2 trimestre'));
        // Une classe d'une autre école n'est pas servie ; le secondaire n'a pas ces documents du fondamental.
        $autre = (int) DB::table('classe')->insertGetId(['nom_classe' => 'ZT 9e X', 'ordreEnseignement' => 'fondamentale2', 'idEcole' => $this->ecole + 100000]);
        $this->get(route('pedagogie.resultats-trimestriels.pdf', ['document' => 'compositions', 'id_annee' => $this->annee, 'id_trimestre' => 1, 'classes' => [$autre]]))->assertNotFound();
        [$lycee] = $this->classe('ZT 10e L', 'secondairegenerale', [], []);
        $this->get(route('pedagogie.resultats-trimestriels.pdf', ['document' => 'compositions', 'id_annee' => $this->annee, 'id_trimestre' => 1, 'classes' => [$lycee]]))->assertNotFound();
        $enseignant = User::withoutGlobalScopes()->where('droit', 'enseignant')->where('idEcole', $this->ecole)->where('statut', 1)->first();
        if ($enseignant) {
            $this->actingAs($enseignant)->get(route('pedagogie.resultats-trimestriels'))->assertForbidden();
        }
    }
}
