<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\Classe;
use App\Models\User;
use App\Services\Rapports\ExcelCandidatsBac;
use App\Support\CandidatsBacDonnees;
use Illuminate\Support\Facades\DB;

/** Liste des candidats au BAC : séries reconnues, proposition de KalanNet, saisie de l'école, Excel de la maquette et PDF. */
class CandidatsBacTest extends IntegrationTestCase
{
    private int $ecole;

    private User $admin;

    private int $annee;

    private int $classe;

    /** @var array<string, int> */
    private array $eleves = [];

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
        $this->classe = (int) DB::table('classe')->insertGetId(['nom_classe' => 'ZT TLL2', 'ordreEnseignement' => 'secondairegenerale', 'idEcole' => $this->ecole]);
        $lv2 = (int) (DB::table('matiere')->where('nom_matiere', 'Allemand LV2')->value('id_matiere')
            ?: DB::table('matiere')->insertGetId(['nom_matiere' => 'Allemand LV2', 'id_ecole' => $this->ecole]));
        foreach ([['Awa', 'ZTBAC', 'Féminin', '2008-03-24', $lv2, 2024], ['Moussa', 'ZTBAC', 'Masculin', 'vers 2007', null, null]] as [$prenom, $nom, $genre, $naissance, $idLv2, $def]) {
            $this->eleves[$prenom] = (int) DB::table('eleve')->insertGetId([
                'prenom_eleve' => $prenom, 'nom_eleve' => $nom, 'genre_eleve' => $genre, 'date_naissance' => $naissance, 'lieu_naiss' => 'Bamako',
                'id_classe' => $this->classe, 'id_annee' => $this->annee, 'id_ecole' => $this->ecole, 'date_inscription' => now()->toDateString(),
                'image' => '', 'cas_social' => 'Normal', 'etat_dossier' => 0, 'matricule' => 'RC16ZT21R'.$prenom, 'id_matiere_lv2' => $idLv2, 'annee_def' => $def,
                'statut_paiement' => $prenom === 'Awa' ? 'subventionne' : 'normal',
            ]);
        }
        $pere = (int) DB::table('parents')->insertGetId(['nom_prenom_parent' => 'Drissa ZTBAC', 'telephone_parent' => '70000000', 'idEcole' => $this->ecole, 'pwd' => bcrypt('x')]);
        DB::table('ligneparents_eleves')->insert(['id_eleve' => $this->eleves['Awa'], 'id_parent' => $pere, 'lien_parent' => 'Père', 'informer' => 'Non']);
        $this->actingAs($this->admin)->withSession(['idEcole' => $this->ecole]);
    }

    public function test_series_reconnues(): void
    {
        $serie = fn (string $nom, ?int $officielle = null) => CandidatsBacDonnees::serie(new Classe(['nom_classe' => $nom, 'id_classe_officielle' => $officielle]));
        $this->assertSame('TSS', $serie('TSS1'));
        $this->assertSame('TSECO', $serie('TSECO'));
        $this->assertSame('TSEXP', $serie('12ème année TSEXP'));
        $this->assertSame('TSE', $serie('T SE 2'));
        $this->assertSame('TLL', $serie('Terminale TLL'));
        $this->assertNull($serie('SES1'));
        $this->assertNull($serie('CG3'));
        $this->assertNull($serie('SCIENCES'));
        $officielle = DB::table('classes_officielles')->where('nom_classe_officielle', 'like', '12%Experimental%')->value('id_classe_officielle');
        if ($officielle) {
            $this->assertSame('TSEXP', $serie('12e A', (int) $officielle));
        }
    }

    public function test_liste_proposee_completee_puis_exportee(): void
    {
        $q = ['classe' => $this->classe, 'annee' => $this->annee];
        $this->get(route('candidats-bac.index', $q))->assertOk()->assertSee('2 candidat(s)')->assertSee('ZT TLL2 (TLL)');

        $lignes = CandidatsBacDonnees::lignes(Classe::find($this->classe), $this->annee, 'TLL');
        $awa = $lignes[$this->eleves['Awa']];
        $this->assertSame(['F', 24, 'MARS', '2008'], [$awa['sexe'], $awa['jour'], $awa['mois'], $awa['annee']]);
        $this->assertSame(['Drissa', 'ZTBAC'], [$awa['prenom_pere'], $awa['nom_pere']]);
        $this->assertSame(['ALLEMAND', 2024, 'REG', 'RC16ZT21RAwa'], [$awa['lv2'], $awa['annee_def'], $awa['statut_eleve'], $awa['matricule']]);
        $moussa = $lignes[$this->eleves['Moussa']];
        $this->assertSame(['VERS', 'VERS', '2007', null], [$moussa['jour'], $moussa['mois'], $moussa['annee'], $moussa['lv2']]);
        // Régulier par défaut, pour tous.
        $this->assertSame('REG', $moussa['statut_eleve']);

        // Une LV2 qui ne correspond pas à la série est refusée.
        $this->post(route('candidats-bac.store', $q), ['serie' => 'TLL', 'statut_etab' => 'PR', 'mois_session' => 'JUIN',
            'lignes_json' => json_encode([$this->eleves['Moussa'] => ['lv2' => 'MUSIQUE']])])->assertSessionHasErrors();
        // Jour de naissance : 1 à 31 ou VERS.
        $this->post(route('candidats-bac.store', $q), ['serie' => 'TLL', 'statut_etab' => 'PR', 'mois_session' => 'JUIN',
            'lignes_json' => json_encode([$this->eleves['Awa'] => ['jour' => '45']])])->assertSessionHasErrors('lignes.'.$this->eleves['Awa'].'.jour');

        $this->post(route('candidats-bac.store', $q), ['serie' => 'TLL', 'sigle' => 'lpzt', 'statut_etab' => 'PR', 'mois_session' => 'JUIN',
            'lignes_json' => json_encode([
                $this->eleves['Moussa'] => ['lv2' => 'RUSSE', 'lv1' => 'FRANCAIS', 'nom_mere' => 'Traoré', 'prenom_mere' => 'Kadia', 'statut_eleve' => 'CL'],
                // Identité et naissance pré-remplies, corrigées par l'école pour la liste.
                $this->eleves['Awa'] => ['prenom' => 'Awa', 'nom' => 'ZTBAC', 'sexe' => 'F', 'jour' => '5', 'mois' => 'AVRIL', 'annee' => '2008', 'lieu' => 'Ségou', 'lv2' => 'ALLEMAND'],
                999999999 => ['lv2' => 'ARABE'],
            ])])->assertRedirect()->assertSessionHas('success');
        $fiche = DB::table('candidats_bac')->where('id_classe', $this->classe)->first();
        $this->assertSame(['TLL', 'LPZT'], [$fiche->serie, $fiche->sigle]);
        $this->assertArrayNotHasKey('999999999', json_decode($fiche->lignes, true));
        $awaEnregistree = json_decode($fiche->lignes, true)[$this->eleves['Awa']];
        $this->assertSame(['5', 'AVRIL', 'Ségou'], [$awaEnregistree['jour'], $awaEnregistree['mois'], $awaEnregistree['lieu']]);
        $this->assertArrayNotHasKey('prenom', $awaEnregistree, 'identité inchangée : elle suit la fiche de l\'élève');

        // Excel au format de la maquette : en-têtes A à X, valeurs, listes de choix.
        $entete = CandidatsBacDonnees::entete(Classe::find($this->classe), DB::table('anneescolaire')->where('id_anneeScolaire', $this->annee)->first(), $fiche);
        $lignes = array_values(CandidatsBacDonnees::lignes(Classe::find($this->classe), $this->annee, 'TLL', json_decode($fiche->lignes, true)));
        $feuille = ExcelCandidatsBac::classeur($entete, $lignes)->getSheet(0);
        $this->assertSame(ExcelCandidatsBac::COLONNES, $feuille->rangeToArray('A1:X1')[0]);
        $this->assertStringStartsWith('NOUVEAUX CANDIDATS ', $feuille->getTitle());
        $this->assertSame(['Awa', 'ZTBAC', 'F', 5, 'AVRIL', 2008, 'Ségou'], array_slice($feuille->rangeToArray('A2:X2', null, false, false)[0], 1, 7));
        $moussa = $feuille->rangeToArray('A3:X3', null, false, false)[0];
        $this->assertSame(['Moussa', 'ZTBAC', 'M', 'VERS', 'VERS', 2007], array_slice($moussa, 1, 6));
        $this->assertSame(['LPZT', 'PR', 'TRAORÉ', 'MALIENNE', 0, 0, 'TLL', 'FRANCAIS', 'RUSSE', 'CL'], [$moussa[9], $moussa[10], $moussa[14], $moussa[15], $moussa[17], $moussa[18], $moussa[19], $moussa[20], $moussa[21], $moussa[22]]);
        $this->assertSame('INDIRECT(T2)', $feuille->getCell('V2')->getDataValidation()->getFormula1());
        $this->assertSame('"M,F"', $feuille->getCell('D2')->getDataValidation()->getFormula1());

        $this->get(route('candidats-bac.fichier', $q + ['format' => 'excel']))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $pdf = $this->get(route('candidats-bac.fichier', $q + ['voir' => 1]))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_reserve(): void
    {
        $enseignant = User::withoutGlobalScopes()->where('droit', 'enseignant')->where('idEcole', $this->ecole)->where('statut', 1)->first();
        if ($enseignant) {
            $this->actingAs($enseignant)->get(route('candidats-bac.index'))->assertForbidden();
        }
        // Une classe d'une autre école n'est pas servie.
        $autre = (int) DB::table('classe')->insertGetId(['nom_classe' => 'ZT TSS9', 'ordreEnseignement' => 'secondairegenerale', 'idEcole' => $this->ecole + 100000]);
        $this->actingAs($this->admin)->get(route('candidats-bac.fichier', ['classe' => $autre, 'annee' => $this->annee]))->assertNotFound();
        $this->assertTrue(true);
    }
}
