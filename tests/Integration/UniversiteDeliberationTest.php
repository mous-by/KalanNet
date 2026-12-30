<?php

namespace Tests\Integration;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\LmdEcue;
use App\Models\LmdNote;
use App\Models\LmdParcours;
use App\Models\LmdResultatUe;
use App\Models\LmdUe;
use App\Support\Universite\ReglesLmd;
use App\Support\Universite\ResultatsLmd;
use Illuminate\Support\Facades\DB;

/** Enseignement supérieur (LMD), lot 3 : délibération, points de jury, arrêt, capitalisation, dettes, PV et relevés. */
class UniversiteDeliberationTest extends IntegrationTestCase
{
    private int $ecole;
    private int $annee;
    private int $precedente;
    private Classe $l1;
    private Classe $l2;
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
            'lmd_regles' => json_encode(['credits_passage' => 10, 'compensation_semestres' => false, 'points_jury_max' => 1.0] + ReglesLmd::DEFAUT)]);
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);

        $p = LmdParcours::create(['id_ecole' => $this->ecole, 'code' => 'ZTD', 'nom' => 'ZTEST Délibération']);
        $ue = fn ($s, $code, $nc = false) => LmdUe::create(['id_ecole' => $this->ecole, 'id_parcours' => $p->id_parcours, 'semestre' => $s, 'code' => $code, 'intitule' => "UE {$code}", 'nature' => 'fondamentale', 'non_compensable' => $nc]);
        $ecue = fn ($ue, $nom, $cr) => $this->e[$nom] = LmdEcue::create(['id_ecole' => $this->ecole, 'id_ue' => $ue->id_ue, 'intitule' => $nom, 'credits' => $cr]);
        $a = $ue(1, 'A');
        $ecue($a, 'a1', 3);
        $ecue($a, 'a2', 3);
        $ecue($ue(1, 'PT', true), 'b1', 4);
        $ecue($ue(2, 'C'), 'c1', 5);
        $ecue($ue(3, 'D'), 'd1', 5);
        $ecue($ue(4, 'E'), 'e1', 5);

        $classe = fn ($n) => Classe::create(['idEcole' => $this->ecole, 'nom_classe' => "L{$n} ZTD", 'ordreEnseignement' => Classe::ORDRE_SUPERIEUR,
            'mode_evaluation' => Classe::MODE_LMD, 'id_lmd_parcours' => $p->id_parcours, 'niveau_lmd' => $n]);
        $this->l1 = $classe(1);
        $this->l2 = $classe(2);
        $this->annee = (int) (\App\Support\AnneeAffichee::id($this->ecole) ?? AnneeScolaire::enCours($this->ecole)?->id_anneeScolaire);
        $this->precedente = (int) AnneeScolaire::query()->where('date_debut', '<', AnneeScolaire::find($this->annee)->date_debut)
            ->orderByDesc('date_debut')->value('id_anneeScolaire') ?: $this->markTestSkipped('Il faut deux années universitaires.');
        foreach (['Awa', 'Bakary', 'Coumba'] as $prenom) {
            $this->etudiants[$prenom] = DB::table('eleve')->insertGetId([
                'nom_eleve' => 'ZTEST', 'prenom_eleve' => $prenom, 'genre_eleve' => 'F', 'lieu_naiss' => 'Bamako', 'image' => '',
                'cas_social' => 0, 'date_inscription' => now()->toDateString(), 'id_classe' => $this->l1->id_classe,
                'id_annee' => $this->annee, 'id_ecole' => $this->ecole, 'matricule' => 'ZTD-'.$prenom,
            ]);
        }
    }

    private function noter(Classe $classe, int $annee, string $prenom, string $ecue, float $note): void
    {
        LmdNote::create(['id_ecole' => $this->ecole, 'id_classe' => $classe->id_classe, 'id_annee' => $annee,
            'id_eleve' => $this->etudiants[$prenom], 'id_ecue' => $this->e[$ecue]->id_ecue, 'devoir' => $note, 'examen' => $note]);
    }

    private function url(string $nom, Classe $classe, int $annee, array $plus = []): string
    {
        return route($nom, ['id' => $classe->id_classe, 'annee' => $annee] + $plus);
    }

    public function test_points_de_jury_avec_motif_et_plafond(): void
    {
        // Awa : UE A à 9, projet tutoré à 10,5 : S1 à 9,6 ; 0,5 point de jury le porte à 10,1 et compense l'UE A.
        foreach (['a1' => 9, 'a2' => 9, 'b1' => 10.5, 'c1' => 12] as $ecue => $n) {
            $this->noter($this->l1, $this->annee, 'Awa', $ecue, $n);
        }
        DB::table('eleve')->whereIn('id_eleve', [$this->etudiants['Bakary'], $this->etudiants['Coumba']])->update(['id_annee' => $this->precedente]);
        $awa = $this->etudiants['Awa'];
        $url = $this->url('universite.deliberation.enregistrer', $this->l1, $this->annee);

        $this->post($url, ['points' => [$awa => [1 => ['points' => '0.5', 'motif' => '']]]])->assertSessionHas('error');
        $this->post($url, ['points' => [$awa => [1 => ['points' => '1.5', 'motif' => 'Assiduité']]]])->assertSessionHasErrors();
        $this->post($url, ['president' => 'Pr ZTEST', 'membres' => "M. Un\nMme Deux",
            'points' => [$awa => [1 => ['points' => '0.5', 'motif' => 'Assiduité'], 2 => ['points' => '', 'motif' => '']]]])->assertSessionHasNoErrors();

        $r = (new ResultatsLmd($this->l1, $this->annee))->etudiant($awa);
        $s1 = $r['semestres'][1];
        $this->assertSame(9.6, $s1['moyenne_brute']);
        $this->assertSame(0.5, $s1['points_jury']);
        $this->assertSame(10.1, $s1['moyenne']);
        $this->assertSame(ResultatsLmd::COMPENSEE, $s1['ues'][$this->e['a1']->id_ue]['statut']);
        $this->assertSame('admis', $r['annee']['decision']);

        $this->get($this->url('universite.deliberation', $this->l1, $this->annee))->assertOk()->assertSee('Pr ZTEST')->assertSee('Assiduité');
        $pv = $this->get($this->url('universite.pv', $this->l1, $this->annee))->assertOk();
        $this->assertSame('application/pdf', $pv->headers->get('Content-Type'));
        $this->get($this->url('universite.releves', $this->l1, $this->annee, ['type' => 'S1', 'eleve' => $awa]))->assertOk();
        $this->get($this->url('universite.releves', $this->l1, $this->annee, ['eleve' => 999999999]))->assertNotFound();
    }

    public function test_arret_capitalisation_et_dettes(): void
    {
        // Année précédente, en L1 : Bakary acquiert le S1 (10 crédits), pas l'UE C (8) ; Coumba n'acquiert que l'UE A (6 crédits).
        DB::table('eleve')->whereIn('id_eleve', $this->etudiants)->update(['id_annee' => $this->precedente]);
        foreach (['a1' => 12, 'a2' => 12, 'b1' => 12, 'c1' => 8] as $ecue => $n) {
            $this->noter($this->l1, $this->precedente, 'Bakary', $ecue, $n);
        }
        foreach (['a1' => 12, 'a2' => 12, 'b1' => 8, 'c1' => 8] as $ecue => $n) {
            $this->noter($this->l1, $this->precedente, 'Coumba', $ecue, $n);
        }
        DB::table('eleve')->where('id_eleve', $this->etudiants['Awa'])->update(['id_classe' => $this->l2->id_classe, 'id_annee' => $this->annee]);

        $arreter = $this->url('universite.deliberation.arreter', $this->l1, $this->precedente);
        $res = new ResultatsLmd($this->l1, $this->precedente);
        $this->assertSame('admis_dettes', $res->etudiant($this->etudiants['Bakary'])['annee']['decision']);
        $this->assertSame('ajourne', $res->etudiant($this->etudiants['Coumba'])['annee']['decision']);
        $this->post($arreter)->assertSessionHas('success');
        $this->assertSame(['A' => 2, 'NA' => 1], LmdResultatUe::where('id_eleve', $this->etudiants['Bakary'])->pluck('statut')->countBy()->sortKeys()->all());

        // Délibération arrêtée : plus de saisie.
        $this->post($this->url('universite.notes', $this->l1, $this->precedente, ['ecue' => $this->e['c1']->id_ecue]),
            ['notes' => [$this->etudiants['Bakary'] => ['examen' => 15]]])->assertSessionHas('error');
        $this->assertSame(8.0, LmdNote::where('id_eleve', $this->etudiants['Bakary'])->where('id_ecue', $this->e['c1']->id_ecue)->value('examen'));

        // Année en cours : Bakary passe en L2 avec l'UE C en dette ; Coumba redouble la L1.
        DB::table('eleve')->where('id_eleve', $this->etudiants['Bakary'])->update(['id_classe' => $this->l2->id_classe, 'id_annee' => $this->annee]);
        DB::table('eleve')->where('id_eleve', $this->etudiants['Coumba'])->update(['id_annee' => $this->annee]);
        foreach (['d1' => 12, 'e1' => 12] as $ecue => $n) {
            $this->noter($this->l2, $this->annee, 'Bakary', $ecue, $n);
        }
        $l2 = new ResultatsLmd($this->l2, $this->annee);
        $this->assertSame(['C'], $l2->dettes($this->etudiants['Bakary'])->pluck('code')->all());
        $this->assertSame('incomplet', $l2->etudiant($this->etudiants['Bakary'])['annee']['decision']);   // dette pas encore notée
        $this->get($this->url('universite.classe', $this->l2, $this->annee))->assertOk()->assertSee('Dettes des niveaux précédents');
        $saisie = $this->get($this->url('universite.saisie', $this->l2, $this->annee, ['ecue' => $this->e['c1']->id_ecue]))->assertOk();
        $saisie->assertSee('ZTEST Bakary')->assertDontSee('ZTEST Awa');

        // Dette notée à 7 : non soldée, ajourné ; à 11 : soldée, admis.
        $notes = $this->url('universite.notes', $this->l2, $this->annee, ['ecue' => $this->e['c1']->id_ecue]);
        $this->post($notes, ['notes' => [$this->etudiants['Bakary'] => ['devoir' => 7, 'examen' => 7], $this->etudiants['Awa'] => ['examen' => 20]]])->assertSessionHasNoErrors();
        $this->assertSame(0, LmdNote::where('id_eleve', $this->etudiants['Awa'])->where('id_ecue', $this->e['c1']->id_ecue)->count());   // sans dette : ignorée
        $this->assertSame('ajourne', (new ResultatsLmd($this->l2, $this->annee))->etudiant($this->etudiants['Bakary'])['annee']['decision']);
        $this->post($notes, ['notes' => [$this->etudiants['Bakary'] => ['devoir' => 11, 'examen' => 11]]])->assertSessionHasNoErrors();
        $this->assertSame('admis', (new ResultatsLmd($this->l2, $this->annee))->etudiant($this->etudiants['Bakary'])['annee']['decision']);

        // Coumba redouble : l'UE A est capitalisée, le projet tutoré et l'UE C se repassent.
        $this->noter($this->l1, $this->annee, 'Coumba', 'b1', 11);
        $this->noter($this->l1, $this->annee, 'Coumba', 'c1', 12);
        $coumba = (new ResultatsLmd($this->l1, $this->annee))->etudiant($this->etudiants['Coumba']);
        $ueA = $coumba['semestres'][1]['ues'][$this->e['a1']->id_ue];
        $this->assertTrue($ueA['capitalisee']);
        $this->assertSame(12.0, $ueA['moyenne']);
        $this->assertFalse($coumba['semestres'][2]['ues'][$this->e['c1']->id_ue]['capitalisee']);
        $this->assertSame('admis', $coumba['annee']['decision']);

        // Réouverture : les résultats arrêtés disparaissent, la dette et la capitalisation aussi.
        $this->post($this->url('universite.deliberation.rouvrir', $this->l1, $this->precedente))->assertSessionHas('success');
        $this->assertSame(0, LmdResultatUe::where('id_classe', $this->l1->id_classe)->count());
        $this->assertSame([], (new ResultatsLmd($this->l2, $this->annee))->dettes($this->etudiants['Bakary'])->all());
    }

    public function test_arret_refuse_si_notes_manquantes(): void
    {
        $this->noter($this->l1, $this->annee, 'Awa', 'a1', 12);
        $this->post($this->url('universite.deliberation.arreter', $this->l1, $this->annee))->assertSessionHas('error');
        $this->assertNull((new ResultatsLmd($this->l1, $this->annee))->deliberation?->arretee_at);
    }
}
