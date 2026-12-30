<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Models\LmdEcue;
use App\Models\LmdNote;
use App\Models\LmdParcours;
use App\Models\LmdUe;
use App\Support\Universite\ReglesLmd;
use App\Support\Universite\ResultatsLmd;
use Illuminate\Support\Facades\DB;

/** Enseignement supérieur (LMD), lot 3 : saisie des notes, moyennes, compensation, crédits, décision et rang. */
class UniversiteNotesTest extends IntegrationTestCase
{
    private int $ecole;
    private int $annee;
    private Classe $classe;
    /** @var array<string, LmdEcue> */
    private array $e = [];
    /** @var array<string, int> */
    private array $etudiants = [];

    protected function setUp(): void
    {
        parent::setUp();
        $ids = DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->orderBy('idEcole')->limit(300)->pluck('idEcole');
        foreach ($ids as $id) {
            if (!\App\Support\SubscriptionGate::isBlocked((int) $id)) {
                $this->ecole = (int) $id;
                break;
            }
        }
        if (!isset($this->ecole)) {
            $this->markTestSkipped('Aucune école avec Admin et abonnement en cours.');
        }
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['enseignement_superieur' => true,
            'lmd_regles' => json_encode(['credits_passage' => 5] + ReglesLmd::DEFAUT)]);
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);

        $p = LmdParcours::create(['id_ecole' => $this->ecole, 'code' => 'ZTN', 'nom' => 'ZTEST Notes']);
        $ue = fn ($s, $code, $nc = false) => LmdUe::create(['id_ecole' => $this->ecole, 'id_parcours' => $p->id_parcours, 'semestre' => $s, 'code' => $code, 'intitule' => "UE {$code}", 'nature' => 'fondamentale', 'non_compensable' => $nc]);
        $ecue = fn ($ue, $nom, $cr) => $this->e[$nom] = LmdEcue::create(['id_ecole' => $this->ecole, 'id_ue' => $ue->id_ue, 'intitule' => $nom, 'credits' => $cr]);
        $a = $ue(1, 'A');
        $ecue($a, 'a1', 3);
        $ecue($a, 'a2', 3);
        $ecue($ue(1, 'PT', true), 'b1', 4);
        $ecue($ue(2, 'C'), 'c1', 5);
        $ue(3, 'L2')->id_ue;   // semestre de L2 : hors de la classe

        $this->classe = Classe::create(['idEcole' => $this->ecole, 'nom_classe' => 'L1 ZTN', 'ordreEnseignement' => Classe::ORDRE_SUPERIEUR,
            'mode_evaluation' => Classe::MODE_LMD, 'id_lmd_parcours' => $p->id_parcours, 'niveau_lmd' => 1]);
        $this->annee = (int) (\App\Support\AnneeAffichee::id($this->ecole) ?? \App\Models\AnneeScolaire::enCours($this->ecole)?->id_anneeScolaire);
        foreach (['Awa', 'Bakary', 'Coumba'] as $prenom) {
            $this->etudiants[$prenom] = DB::table('eleve')->insertGetId([
                'nom_eleve' => 'ZTEST', 'prenom_eleve' => $prenom, 'genre_eleve' => 'F', 'lieu_naiss' => 'Bamako', 'image' => '',
                'cas_social' => 0, 'date_inscription' => now()->toDateString(), 'id_classe' => $this->classe->id_classe,
                'id_annee' => $this->annee, 'id_ecole' => $this->ecole,
            ]);
        }
    }

    private function noter(string $prenom, string $ecue, ?float $devoir, ?float $examen, ?float $rattrapage = null): void
    {
        LmdNote::create(['id_ecole' => $this->ecole, 'id_classe' => $this->classe->id_classe, 'id_annee' => $this->annee,
            'id_eleve' => $this->etudiants[$prenom], 'id_ecue' => $this->e[$ecue]->id_ecue, 'devoir' => $devoir, 'examen' => $examen, 'rattrapage' => $rattrapage]);
    }

    public function test_note_d_un_element_et_rattrapage(): void
    {
        $r = ReglesLmd::DEFAUT;
        $this->assertNull(ResultatsLmd::noteEcue(null, null, null, $r));
        $this->assertSame(8.67, ResultatsLmd::noteEcue(10, 8, null, $r));      // (10 + 2 × 8) ÷ 3
        $this->assertSame(12.0, ResultatsLmd::noteEcue(10, 8, 12, $r));        // la meilleure note
        $this->assertSame(8.67, ResultatsLmd::noteEcue(10, 8, 5, $r));
        $this->assertSame(11.33, ResultatsLmd::noteEcue(10, 8, 12, ['rattrapage' => 'remplace'] + $r));   // (10 + 2 × 12) ÷ 3
        $this->assertSame(6.67, ResultatsLmd::noteEcue(null, 10, null, $r));   // devoir absent : 0
        $this->assertSame('Assez bien', ResultatsLmd::mention(12.5));
        $this->assertNull(ResultatsLmd::mention(9.99));
    }

    public function test_compensation_credits_decision_et_rang(): void
    {
        // Awa : UE A à 9 compensée au semestre 1 (11), semestre 2 à 8 compensé à l'année (10) : 15 crédits, admise.
        $this->noter('Awa', 'a1', 12, 12);
        $this->noter('Awa', 'a2', 6, 6);
        $this->noter('Awa', 'b1', 14, 14);
        $this->noter('Awa', 'c1', 8, 8);
        // Bakary : projet tutoré (non compensable) à 8 : aucune compensation ; 5 crédits du semestre 2 : admis avec dettes.
        $this->noter('Bakary', 'a1', 12, 12);
        $this->noter('Bakary', 'a2', 6, 6);
        $this->noter('Bakary', 'b1', 8, 8);
        $this->noter('Bakary', 'c1', 16, 16);
        // Coumba : un seul élément noté.
        $this->noter('Coumba', 'a1', 15, 15);

        $res = new ResultatsLmd($this->classe, $this->annee);
        $this->assertSame([1, 2], $res->semestres);
        $this->assertSame(15, $res->creditsAnnee());   // l'UE de L2 n'en fait pas partie
        $t = $res->tous();

        $awa = $t[$this->etudiants['Awa']];
        $ueA = $awa['semestres'][1]['ues'][$this->e['a1']->id_ue];
        $this->assertSame(9.0, $ueA['moyenne']);
        $this->assertSame(ResultatsLmd::COMPENSEE, $ueA['statut']);
        $this->assertSame(11.0, $awa['semestres'][1]['moyenne']);
        $this->assertTrue($awa['semestres'][1]['valide']);
        $this->assertSame(8.0, $awa['semestres'][2]['moyenne']);
        $this->assertSame(ResultatsLmd::COMPENSEE, $awa['semestres'][2]['ues'][$this->e['c1']->id_ue]['statut']);
        $this->assertSame(10.0, $awa['annee']['moyenne']);
        $this->assertSame(15, $awa['annee']['credits_acquis']);
        $this->assertSame('admis', $awa['annee']['decision']);
        $this->assertSame('Passable', $awa['annee']['mention']);

        $bakary = $t[$this->etudiants['Bakary']];
        $this->assertSame(ResultatsLmd::NON_ACQUISE, $bakary['semestres'][1]['ues'][$this->e['a1']->id_ue]['statut']);
        $this->assertSame(ResultatsLmd::NON_ACQUISE, $bakary['semestres'][1]['ues'][$this->e['b1']->id_ue]['statut']);
        $this->assertFalse($bakary['semestres'][1]['valide']);
        $this->assertSame(11.07, $bakary['annee']['moyenne']);
        $this->assertSame(5, $bakary['annee']['credits_acquis']);
        $this->assertSame('admis_dettes', $bakary['annee']['decision']);
        $this->assertSame(1, $bakary['annee']['rang']);
        $this->assertSame(2, $awa['annee']['rang']);

        $coumba = $t[$this->etudiants['Coumba']];
        $this->assertNull($coumba['semestres'][1]['moyenne']);
        $this->assertSame('incomplet', $coumba['annee']['decision']);
        $this->assertNull($coumba['annee']['rang']);

        // Sans compensation des semestres, Awa n'a que les 10 crédits du semestre 1.
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['lmd_regles' => json_encode(['credits_passage' => 12, 'compensation_semestres' => false] + ReglesLmd::DEFAUT)]);
        $awa = (new ResultatsLmd($this->classe, $this->annee))->etudiant($this->etudiants['Awa']);
        $this->assertSame(10, $awa['annee']['credits_acquis']);
        $this->assertSame('ajourne', $awa['annee']['decision']);

        $url = route('universite.resultats', ['id' => $this->classe->id_classe, 'annee' => $this->annee]);
        $this->get($url)->assertOk()->assertSee('Ajourné(e)')->assertSee('Résultats incomplets');
        $this->get($url.'&vue=1')->assertOk()->assertSee('Non validé');
    }

    public function test_saisie_des_notes(): void
    {
        $url = route('universite.notes', ['id' => $this->classe->id_classe, 'ecue' => $this->e['a1']->id_ecue, 'annee' => $this->annee]);
        $this->get(route('universite.index', ['annee' => $this->annee]))->assertOk()->assertSee('L1 ZTN');
        $this->get(route('universite.classe', ['id' => $this->classe->id_classe, 'annee' => $this->annee]))->assertOk()->assertSee('a1')->assertSee('0 / 3 noté(s)');
        $this->get(route('universite.saisie', ['id' => $this->classe->id_classe, 'ecue' => $this->e['a1']->id_ecue, 'annee' => $this->annee]))
            ->assertOk()->assertSee('ZTEST Awa')->assertSee('(devoir × 1 + examen × 2) ÷ 3', false);

        $this->post($url, ['notes' => [$this->etudiants['Awa'] => ['devoir' => 21]]])->assertSessionHasErrors();
        $this->post($url, ['notes' => [
            $this->etudiants['Awa'] => ['devoir' => '12', 'examen' => '14.5', 'rattrapage' => ''],
            $this->etudiants['Bakary'] => ['devoir' => '', 'examen' => '9', 'rattrapage' => '11'],
            999999999 => ['examen' => 10],   // pas dans la classe : ignoré
        ]])->assertSessionHasNoErrors();
        $note = LmdNote::where('id_eleve', $this->etudiants['Awa'])->where('id_ecue', $this->e['a1']->id_ecue)->firstOrFail();
        $this->assertSame([12.0, 14.5, null], [$note->devoir, $note->examen, $note->rattrapage]);
        $this->assertSame(2, LmdNote::where('id_ecue', $this->e['a1']->id_ecue)->count());

        // Trois cases vidées : la note est retirée.
        $this->post($url, ['notes' => [$this->etudiants['Bakary'] => ['devoir' => '', 'examen' => '', 'rattrapage' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(1, LmdNote::where('id_ecue', $this->e['a1']->id_ecue)->count());

        // Un élément d'un autre niveau ne se saisit pas dans cette classe.
        $autre = LmdEcue::create(['id_ecole' => $this->ecole, 'id_ue' => LmdUe::where('code', 'L2')->value('id_ue'), 'intitule' => 'L2', 'credits' => 2]);
        $this->get(route('universite.saisie', ['id' => $this->classe->id_classe, 'ecue' => $autre->id_ecue]))->assertNotFound();
    }

    public function test_reinscription_proposee_d_apres_les_credits(): void
    {
        $l2 = Classe::create(['idEcole' => $this->ecole, 'nom_classe' => 'L2 ZTN', 'ordreEnseignement' => Classe::ORDRE_SUPERIEUR,
            'mode_evaluation' => Classe::MODE_LMD, 'id_lmd_parcours' => $this->classe->id_lmd_parcours, 'niveau_lmd' => 2]);
        // Année source : celle d'avant l'année en cours (l'année suivante n'existe qu'à partir de juin).
        $cible = $this->annee;
        $this->annee = (int) \App\Models\AnneeScolaire::query()->where('date_debut', '<', \App\Models\AnneeScolaire::find($cible)->date_debut)
            ->orderByDesc('date_debut')->value('id_anneeScolaire') ?: $this->markTestSkipped('Il faut deux années scolaires.');
        DB::table('eleve')->whereIn('id_eleve', $this->etudiants)->update(['id_annee' => $this->annee]);
        foreach (['a1' => 12, 'a2' => 12, 'b1' => 12, 'c1' => 12] as $ecue => $n) {
            $this->noter('Awa', $ecue, $n, $n);
        }
        $this->noter('Bakary', 'a1', 2, 2);
        $this->noter('Bakary', 'a2', 2, 2);
        $this->noter('Bakary', 'b1', 2, 2);
        $this->noter('Bakary', 'c1', 2, 2);
        $page = $this->post(route('inscriptions.reinscription.preview'), [
            'source_classe_id' => $this->classe->id_classe, 'source_annee_id' => $this->annee, 'target_annee_id' => $cible,
        ])->assertOk()->getContent();
        $this->assertStringContainsString('L2 ZTN', $page);
        // Awa (60 crédits sur 15 ici, tous acquis) passe ; Bakary (aucun crédit) redouble.
        $decision = fn ($prenom, $cle) => '/'.$prenom.' ZTEST(?:(?!ZTEST).)*?<td>'.preg_quote(e(__('inscriptions.decision_'.$cle)), '/').'</s';
        $this->assertMatchesRegularExpression($decision('Awa', 'passant'), $page);
        $this->assertMatchesRegularExpression($decision('Bakary', 'redoublant'), $page);
        $this->assertSame($l2->id_classe, \App\Http\Controllers\InscriptionController::classeLmdSuivante($this->classe, Classe::where('idEcole', $this->ecole)->get())?->id_classe);
    }
}
