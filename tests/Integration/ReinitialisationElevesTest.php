<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use Illuminate\Support\Facades\DB;

/**
 * Réinitialisation des élèves d'une école (après une formation) : SupAdmin seulement, nom de l'école à retaper ;
 * élèves, parents, comptes parents, notes, paiements et tenues effacés, la caisse corrigée ; classes, matières,
 * enseignants et leurs comptes gardés.
 */
class ReinitialisationElevesTest extends IntegrationTestCase
{
    private int $ecole;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        // Une petite école avec élèves et paiements, dont aucune photo n'est sur le disque
        // (les fichiers effacés ne reviendraient pas avec l'annulation de la transaction).
        $candidates = DB::table('eleve')->groupBy('id_ecole')->havingRaw('count(*) between 5 and 400')
            ->havingRaw("sum(image like 'image_eleves/%') = 0")->pluck('id_ecole');
        $this->ecole = (int) DB::table('paiement')->whereIn('idEcole', $candidates)->value('idEcole');
        if (!$this->ecole) {
            $this->markTestSkipped('Aucune petite école avec élèves et paiements.');
        }
    }

    private function url(): string
    {
        return route('configuration.ecoles.reinitialiser', $this->ecole);
    }

    public function test_reserve_au_supadmin_et_nom_a_retaper(): void
    {
        $nom = DB::table('ecole')->where('idEcole', $this->ecole)->value('nomEcole');
        $eleves = DB::table('eleve')->where('id_ecole', $this->ecole)->count();

        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
        $this->post($this->url(), ['confirmation' => $nom])->assertForbidden();
        $this->get(route('configuration.ecoles.reinitialisation', $this->ecole))->assertForbidden();

        $this->actingAs($this->compte('SupAdmin'))->withSession(['idEcole' => $this->ecole]);
        $this->get(route('configuration.ecoles'))->assertOk()->assertSee('data-textes="reinit"', false);
        $this->post($this->url(), ['confirmation' => 'autre nom'])->assertSessionHas('error');
        $this->assertSame($eleves, DB::table('eleve')->where('id_ecole', $this->ecole)->count());
    }

    public function test_efface_les_eleves_et_garde_classes_et_enseignants(): void
    {
        $e = $this->ecole;
        $nom = DB::table('ecole')->where('idEcole', $e)->value('nomEcole');
        $eleves = DB::table('eleve')->where('id_ecole', $e)->pluck('id_eleve');
        $paiements = DB::table('paiement')->where('idEcole', $e)->whereIn('id_eleve', $eleves)->pluck('id_paiement');
        $parents = DB::table('parents')->where('idEcole', $e)->pluck('id_parent');
        $avant = [
            'classes' => DB::table('classe')->where('idEcole', $e)->count(),
            'matieres' => DB::table('ligneclasse')->whereIn('id_classe', DB::table('classe')->where('idEcole', $e)->pluck('id_classe'))->count(),
            'enseignants' => DB::table('enseignants')->where('id_ecole', $e)->count(),
            'comptes_enseignants' => DB::table('utilisateurs')->where('idEcole', $e)->whereNotNull('id_enseignant')->count(),
            'admins' => DB::table('utilisateurs')->where('idEcole', $e)->whereIn('droit', ['Admin', 'Gestionnaire'])->count(),
            'autres_eleves' => DB::table('eleve')->where('id_ecole', '!=', $e)->count(),
        ];
        $encaissements = DB::table('encaissement')->whereIn('paiement_id', $paiements)
            ->orWhereIn('id_encaissement', DB::table('paiement')->whereIn('id_paiement', $paiements)->whereNotNull('encaissement_id')->pluck('encaissement_id'))
            ->orWhereIn('id_encaissement', DB::table('garanties_fournitures')->whereIn('id_eleve', $eleves)->whereNotNull('id_encaissement')->pluck('id_encaissement'))
            ->orWhereIn('id_encaissement', DB::table('tenues_versements')->where('id_ecole', $e)->whereNotNull('id_encaissement')->pluck('id_encaissement'))
            ->get(['id_caisse', 'montant_encaissement']);
        $caisses = DB::table('caisse')->where('id_ecole', $e)->pluck('montant_net', 'id_caisse');

        $this->actingAs($this->compte('SupAdmin'))->withSession(['idEcole' => $e]);
        $inventaire = $this->getJson(route('configuration.ecoles.reinitialisation', $e))->assertOk()->json('inventaire');
        $this->assertSame($eleves->count(), $inventaire['Élèves']);

        $this->post($this->url(), ['confirmation' => '  '.mb_strtoupper($nom).' '])->assertRedirect(route('configuration.ecoles'))->assertSessionHas('success');

        $this->assertSame(0, DB::table('eleve')->where('id_ecole', $e)->count());
        $this->assertSame(0, DB::table('paiement')->whereIn('id_paiement', $paiements)->count());
        $this->assertSame(0, DB::table('ligne_inscription')->whereIn('id_eleve', $eleves)->count());
        $this->assertSame(0, DB::table('ligne_evaluation')->whereIn('id_eleve', $eleves)->count());
        $this->assertSame(0, DB::table('ligneparents_eleves')->whereIn('id_eleve', $eleves)->count());
        $this->assertSame(0, DB::table('parents')->whereIn('id_parent', $parents)->count());
        $this->assertSame(0, DB::table('utilisateurs')->whereIn('id_parent', $parents)->count());
        $this->assertSame(0, DB::table('tenues_ventes')->where('id_ecole', $e)->count());

        $this->assertSame($avant, [
            'classes' => DB::table('classe')->where('idEcole', $e)->count(),
            'matieres' => DB::table('ligneclasse')->whereIn('id_classe', DB::table('classe')->where('idEcole', $e)->pluck('id_classe'))->count(),
            'enseignants' => DB::table('enseignants')->where('id_ecole', $e)->count(),
            'comptes_enseignants' => DB::table('utilisateurs')->where('idEcole', $e)->whereNotNull('id_enseignant')->count(),
            'admins' => DB::table('utilisateurs')->where('idEcole', $e)->whereIn('droit', ['Admin', 'Gestionnaire'])->count(),
            'autres_eleves' => DB::table('eleve')->where('id_ecole', '!=', $e)->count(),
        ]);

        // Caisse : moins exactement ce que les encaissements effacés y avaient mis.
        foreach ($caisses as $idCaisse => $montant) {
            $attendu = (float) $montant - (float) $encaissements->where('id_caisse', $idCaisse)->sum('montant_encaissement');
            $this->assertEqualsWithDelta($attendu, (float) DB::table('caisse')->where('id_caisse', $idCaisse)->value('montant_net'), 0.01);
        }

        // Réimport possible : la page des classes s'ouvre toujours.
        $this->actingAs($this->adminComplet($e))->withSession(['idEcole' => $e]);
        $this->get(route('classes.index'))->assertOk();
    }
}
