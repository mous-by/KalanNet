<?php

namespace Tests\Integration;

use App\Models\Planification;
use Illuminate\Support\Facades\DB;

/**
 * Élève sans formule de sa classe (aucune, ou celle d'une autre classe après un changement de classe) :
 * il apparaît dans l'onglet de la seule formule possible, qui est enregistrée dans sa fiche au paiement ;
 * avec plusieurs formules possibles, il est signalé au lieu d'être caché.
 */
class PaiementFormuleManquanteTest extends IntegrationTestCase
{
    private object $eleve;

    private Planification $annuelle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\EnsureActiveSubscription::class]);
        $eleve = DB::table('eleve as e')->join('ecole as ecole', 'ecole.idEcole', '=', 'e.id_ecole')
            ->join('ligne_inscription as li', fn ($j) => $j->on('li.id_eleve', '=', 'e.id_eleve')->on('li.id_annee', '=', 'e.id_annee')->on('li.id_classe', '=', 'e.id_classe'))
            ->where('ecole.statut', '!=', 'public')->where('e.etat_dossier', 0)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('subvention_etat_eleve as s')->whereColumn('s.id_eleve', 'e.id_eleve'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('caisse')->whereColumn('caisse.id_ecole', 'e.id_ecole')->where('caisse.status', 1))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('utilisateurs as u')->whereColumn('u.idEcole', 'e.id_ecole')->where('u.droit', 'Admin')->where('u.statut', 1))
            ->whereRaw("(select count(*) from planification p where p.id_classe = e.id_classe and p.id_annee = e.id_annee and lower(p.motif) like '%annuel%') <= 1")
            ->select('e.id_ecole', 'e.id_eleve', 'e.id_classe', 'e.id_annee', 'e.prenom_eleve', 'e.nom_eleve')->first();
        if (!$eleve) {
            $this->markTestSkipped('Aucun élève d’école privée inscrit avec une caisse ouverte.');
        }
        $this->eleve = $eleve;
        $this->annuelle = Planification::where('id_classe', $eleve->id_classe)->where('id_annee', $eleve->id_annee)->whereRaw("lower(motif) like '%annuel%'")->first()
            ?? Planification::create(['motif' => 'annuelle', 'id_classe' => $eleve->id_classe, 'id_annee' => $eleve->id_annee,
                'date_debut' => now()->subMonth()->toDateString(), 'date_fin' => now()->addMonths(8)->toDateString(), 'montant_planification' => 90000]);
        $this->actingAs($this->adminComplet((int) $eleve->id_ecole));
    }

    private function page(string $type)
    {
        return $this->withSession(['idEcole' => $this->eleve->id_ecole, 'finances_paiements_filters' => [
            'id_classe' => $this->eleve->id_classe, 'id_annee' => $this->eleve->id_annee, 'type_planification' => $type,
        ]])->get('/finances/paiements')->assertOk();
    }

    private function ligne(): object
    {
        return DB::table('ligne_inscription')->where('id_eleve', $this->eleve->id_eleve)->where('id_annee', $this->eleve->id_annee)->first();
    }

    public function test_formule_d_une_autre_classe_puis_enregistree_au_paiement(): void
    {
        // Changement de classe : la fiche garde la formule (et la classe) d'avant.
        $autre = DB::table('planification as p')->join('classe as c', 'c.id_classe', '=', 'p.id_classe')
            ->where('p.id_classe', '!=', $this->eleve->id_classe)->value('p.id_planification');
        DB::table('ligne_inscription')->where('id_eleve', $this->eleve->id_eleve)->where('id_annee', $this->eleve->id_annee)
            ->update(['id_planification' => $autre, 'id_classe' => DB::table('planification')->where('id_planification', $autre)->value('id_classe')]);

        $this->page('annuel')->assertSee('name="alert[]" value="'.$this->eleve->id_eleve.'"', false)
            ->assertSee('name="id_planification[]" value="'.$this->annuelle->id_planification.'"', false)
            ->assertSee(e(__('finances.formule_deduite')), false);

        $this->withSession(['idEcole' => $this->eleve->id_ecole])->post('/finances/paiements/groupes', [
            'id_classe' => $this->eleve->id_classe, 'id_annee' => $this->eleve->id_annee, 'id_trimestre' => DB::table('trimestre')->value('id_trimestre'),
            'date_paiement' => now()->toDateString(), 'alert' => [$this->eleve->id_eleve], 'id_eleve' => [$this->eleve->id_eleve],
            'id_planification' => [$this->annuelle->id_planification], 'motif' => ['annuelle'], 'montant_recu' => [1000],
            'autre_personne_nom' => ['Payeur Test'], 'autre_personne_telephone' => ['70000000'], 'parent_id' => ['autre'],
        ])->assertSessionHas('success');

        $ligne = $this->ligne();
        $this->assertSame((int) $this->annuelle->id_planification, (int) $ligne->id_planification);
        $this->assertSame((int) $this->eleve->id_classe, (int) $ligne->id_classe);
        // Désormais sa vraie formule : plus de mention « formule de la classe ».
        $this->page('annuel')->assertDontSee(e(__('finances.formule_deduite')), false);
    }

    public function test_plusieurs_formules_possibles_eleve_signale(): void
    {
        if (!Planification::where('id_classe', $this->eleve->id_classe)->where('id_annee', $this->eleve->id_annee)->whereRaw("lower(motif) like '%mensuel%'")->exists()) {
            Planification::create(['motif' => 'mensuelle', 'id_classe' => $this->eleve->id_classe, 'id_annee' => $this->eleve->id_annee,
                'date_debut' => now()->subMonth()->toDateString(), 'date_fin' => now()->addMonths(8)->toDateString(), 'montant_planification' => 9000]);
        }
        DB::table('ligne_inscription')->where('id_eleve', $this->eleve->id_eleve)->where('id_annee', $this->eleve->id_annee)->update(['id_planification' => null]);

        $nom = trim($this->eleve->prenom_eleve.' '.$this->eleve->nom_eleve);
        $this->page('')->assertDontSee('name="alert[]" value="'.$this->eleve->id_eleve.'"', false)->assertSee(e($nom), false)
            ->assertSee('Élèves → Modifier', false);
        // Onglet Annuel : une seule formule annuelle, l'élève est proposé avec elle.
        $this->page('annuel')->assertSee('name="alert[]" value="'.$this->eleve->id_eleve.'"', false);
    }
}
