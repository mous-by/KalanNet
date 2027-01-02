<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\Paiement;
use App\Models\Planification;
use App\Services\Paiements\PaiementEleveReportService;
use App\Services\Paiements\PaiementGroupeService;
use Illuminate\Support\Facades\DB;

/**
 * Reliquat (reste à payer après le paiement) sur les reçus des frais scolaires, A4 et thermique ;
 * listes de classes et d'enseignants dans l'ordre alphabétique par défaut.
 */
class ReliquatRecuTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
    }

    public function test_reliquat_sur_les_recus_des_frais(): void
    {
        // Un élève avec au moins deux paiements valides sur la même formule.
        $ligne = DB::table('paiement')->whereNotNull('id_planification')->whereNotNull('id_eleve')->whereNotNull('id_annee')
            ->where(fn ($q) => $q->whereNull('statut')->orWhere('statut', 'valide'))
            ->groupBy('idEcole', 'id_eleve', 'id_planification', 'id_annee')->havingRaw('count(*) >= 2')
            ->first(['idEcole', 'id_eleve', 'id_planification', 'id_annee']);
        if (!$ligne) {
            $this->markTestSkipped('Aucun élève avec deux paiements sur la même formule.');
        }
        $this->actingAs($this->adminComplet((int) $ligne->idEcole))->withSession(['idEcole' => (int) $ligne->idEcole]);
        $paiements = Paiement::where('id_eleve', $ligne->id_eleve)->where('id_planification', $ligne->id_planification)
            ->where('id_annee', $ligne->id_annee)->where(fn ($q) => $q->whereNull('statut')->orWhere('statut', 'valide'))
            ->orderBy('id_paiement')->get();
        $service = app(PaiementEleveReportService::class);
        $dernier = $paiements->last();
        $avant = $paiements[$paiements->count() - 2];

        // Dernier paiement : le reliquat est le reste à payer d'aujourd'hui.
        $reste = app(PaiementGroupeService::class)->reste((int) $ligne->id_eleve, Planification::find($ligne->id_planification), (int) $ligne->id_annee);
        $this->assertEqualsWithDelta($reste, $service->reliquatApres($dernier), 0.01);
        // Un reçu plus ancien garde le reliquat de son jour.
        $montant = (float) ($dernier->montant_paye ?? $dernier->montant);
        if ($reste > 0) {
            $this->assertEqualsWithDelta($reste + $montant, $service->reliquatApres($avant), 0.01);
        } else {
            $this->assertGreaterThanOrEqual(0, $service->reliquatApres($avant));
        }

        // Les deux reçus l'affichent.
        $this->get(route('finances.paiements.thermique', ['id' => $dernier->id_paiement, 'imprimer' => 1]))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('finances.paiements.download', ['id' => $dernier->id_paiement, 'imprimer' => 1]))->assertOk();
        $html = view(...(fn ($p) => $this->vueRecuThermique($p))->call($service, $dernier))->render();
        $this->assertStringContainsString('Reliquat', $html);
        $html = view(...(fn ($p) => $this->vueRecu($p))->call($service, $dernier))->render();
        $this->assertStringContainsString('Reliquat', $html);

        // Paiement annulé : pas de reliquat.
        $annule = $dernier->replicate();
        $annule->statut = 'annule';
        $annule->id_paiement = $dernier->id_paiement;
        $this->assertNull($service->reliquatApres($annule));
    }

    public function test_payeur_repris_de_la_fiche_du_parent_sur_le_ticket(): void
    {
        $paiement = Paiement::withoutGlobalScopes()->whereRaw("parent REGEXP '^[0-9]+$'")->whereNotNull('id_planification')->latest('id_paiement')->first();
        $parent = $paiement ? DB::table('parents')->where('id_parent', (int) $paiement->parent)->first() : null;
        if (!$parent || trim((string) $parent->telephone_parent) === '') {
            $this->markTestSkipped('Aucun paiement lié à un parent avec téléphone.');
        }
        $this->actingAs($this->adminComplet((int) $paiement->idEcole))->withSession(['idEcole' => (int) $paiement->idEcole]);
        // Paiement ancien : seul le lien au parent est gardé.
        $paiement->nom_payeur = null;
        $paiement->telephone = '';
        $service = app(PaiementEleveReportService::class);
        $this->assertSame(['nom' => trim($parent->nom_prenom_parent), 'telephone' => trim($parent->telephone_parent)], $service->payeur($paiement));

        $html = view(...(fn ($p) => $this->vueRecuThermique($p))->call($service, $paiement))->render();
        $this->assertStringContainsString(e(trim($parent->nom_prenom_parent)), $html);
        $this->assertStringContainsString(e(trim($parent->telephone_parent)), $html);
        $html = view(...(fn ($p) => $this->vueRecu($p))->call($service, $paiement))->render();
        $this->assertStringContainsString(e(trim($parent->telephone_parent)), $html);
    }

    public function test_listes_dans_l_ordre_alphabetique(): void
    {
        $ecole = (int) DB::table('classe')->groupBy('idEcole')->havingRaw('count(*) >= 3')->value('idEcole');
        if (!$ecole) {
            $this->markTestSkipped('Aucune école avec trois classes.');
        }
        $this->actingAs($this->adminComplet($ecole))->withSession(['idEcole' => $ecole]);

        $noms = Classe::where('idEcole', $ecole)->pluck('nom_classe')->all();
        $attendu = $noms;
        usort($attendu, function ($a, $b) {
            $na = (int) $a;
            $nb = (int) $b;
            if (($na === 0) !== ($nb === 0)) {
                return $na === 0 ? 1 : -1;
            }

            return [$na, mb_strtolower($a)] <=> [$nb, mb_strtolower($b)];
        });
        $this->assertSame(array_map('mb_strtolower', $attendu), array_map('mb_strtolower', $noms));
        $this->assertSame(count($noms), Classe::where('idEcole', $ecole)->count());
        // Un ordre demandé par l'écran reste le sien.
        $this->assertSame(
            DB::table('classe')->where('idEcole', $ecole)->max('id_classe'),
            Classe::where('idEcole', $ecole)->orderByDesc('id_classe')->first()->id_classe
        );

        $this->assertSame(
            DB::table('enseignants')->where('id_ecole', $ecole)->orderBy('nom_prenom_enseignant')->orderBy('id_enseignant')->pluck('id_enseignant')->all(),
            Enseignant::where('id_ecole', $ecole)->pluck('id_enseignant')->all()
        );
    }
}
