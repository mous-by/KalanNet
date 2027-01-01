<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use Illuminate\Support\Facades\DB;

/**
 * Modification d'une classe : on propose d'appliquer les mêmes matières aux autres classes du même type
 * (même ordre, même niveau). Chaque classe garde ses enseignants ; une classe d'un autre niveau n'est jamais touchée.
 */
class MatieresClassesSoeursTest extends IntegrationTestCase
{
    private int $ecole;

    private array $matieres;

    private array $classes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $this->ecole = (int) DB::table('classe')->join('ligneclasse', 'ligneclasse.id_classe', '=', 'classe.id_classe')
            ->join('ecole', 'ecole.idEcole', '=', 'classe.idEcole')->where('ecole.typeEcole', '!=', 'Complexe Scolaire')
            ->where('classe.ordreEnseignement', 'fondamentale2')->groupBy('classe.idEcole')
            ->havingRaw('count(distinct ligneclasse.id_matiere) >= 3')->value('classe.idEcole');
        if (!$this->ecole) {
            $this->markTestSkipped('Aucune école avec des classes du Fondamental II.');
        }
        $this->matieres = DB::table('ligneclasse')->join('classe', 'classe.id_classe', '=', 'ligneclasse.id_classe')
            ->where('classe.idEcole', $this->ecole)->where('classe.ordreEnseignement', 'fondamentale2')
            ->distinct()->limit(3)->pluck('ligneclasse.id_matiere')->map(fn ($v) => (int) $v)->all();
        foreach (['8ème ZTEST A', '8ème ZTEST B', '7ème ZTEST A'] as $nom) {
            $this->classes[$nom] = (int) DB::table('classe')->insertGetId(['nom_classe' => $nom, 'ordreEnseignement' => 'fondamentale2', 'idEcole' => $this->ecole]);
        }
        $this->enseignant = (int) DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => 'ZTEST Soeur', 'telephone_enseignant' => '70009911',
            'matricule' => 'ZT-SOEUR', 'id_ecole' => $this->ecole, 'is_deleted' => 0]);
        // 8e B : la 1re matière avec son enseignant, la 3e (qui sera retirée).
        DB::table('ligneclasse')->insert([
            ['id_classe' => $this->classes['8ème ZTEST B'], 'id_matiere' => $this->matieres[0], 'id_enseignants' => $this->enseignant, 'coefficient' => 1],
            ['id_classe' => $this->classes['8ème ZTEST B'], 'id_matiere' => $this->matieres[2], 'id_enseignants' => null, 'coefficient' => 1],
        ]);
        DB::table('ligneclasse')->insert(['id_classe' => $this->classes['7ème ZTEST A'], 'id_matiere' => $this->matieres[2], 'id_enseignants' => null, 'coefficient' => 1]);
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
    }

    private int $enseignant;

    private function modifier(bool $propager): void
    {
        $a = $this->classes['8ème ZTEST A'];
        $this->from("/classes/{$a}/edit")->put("/classes/{$a}", [
            'nom_classe' => '8ème ZTEST A', 'ordre_enseignement' => 'fondamentale2',
            'id_matiere' => [$this->matieres[0], $this->matieres[1]], 'coefficient' => [3, 2], 'id_enseignants' => [null, null],
            'propager' => $propager ? 1 : 0,
            'classes_soeurs' => [$this->classes['8ème ZTEST B'], $this->classes['7ème ZTEST A']],
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function lignes(string $nom): array
    {
        return DB::table('ligneclasse')->where('id_classe', $this->classes[$nom])->orderBy('id_matiere')->get()
            ->mapWithKeys(fn ($l) => [(int) $l->id_matiere => [(float) $l->coefficient, $l->id_enseignants ? (int) $l->id_enseignants : null]])->all();
    }

    public function test_la_fenetre_propose_les_classes_du_meme_niveau(): void
    {
        $this->get('/classes/'.$this->classes['8ème ZTEST A'].'/edit')->assertOk()
            ->assertSee('id="propagerModal"', false)->assertSee('8ème ZTEST B')->assertDontSee('7ème ZTEST A');
    }

    public function test_memes_matieres_appliquees_aux_classes_cochees(): void
    {
        $avant7 = $this->lignes('7ème ZTEST A');
        $this->modifier(true);

        $attendu = [$this->matieres[0] => [3.0, $this->enseignant], $this->matieres[1] => [2.0, null]];
        ksort($attendu);
        $this->assertSame($attendu, $this->lignes('8ème ZTEST B'));
        $this->assertSame($avant7, $this->lignes('7ème ZTEST A'));
    }

    public function test_seulement_cette_classe(): void
    {
        $avant = $this->lignes('8ème ZTEST B');
        $this->modifier(false);
        $this->assertSame($avant, $this->lignes('8ème ZTEST B'));
        $this->assertCount(2, $this->lignes('8ème ZTEST A'));
    }
}
