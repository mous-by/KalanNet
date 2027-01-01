<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use Illuminate\Support\Facades\DB;

/** Reçus d'un paiement global : un seul PDF (A4 ou thermique), impression lancée d'office après l'enregistrement. */
class RecusGroupesTest extends IntegrationTestCase
{
    private int $ecole;

    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $this->ecole = (int) DB::table('paiement')->whereNotNull('id_eleve')->groupBy('idEcole')
            ->havingRaw('count(*) >= 3')->value('idEcole');
        if (!$this->ecole) {
            $this->markTestSkipped('Aucune école avec des paiements.');
        }
        $this->ids = DB::table('paiement')->where('idEcole', $this->ecole)->whereNotNull('id_eleve')
            ->orderByDesc('id_paiement')->limit(3)->pluck('id_paiement')->map(fn ($id) => (int) $id)->all();
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
    }

    public function test_un_seul_pdf_pour_plusieurs_recus(): void
    {
        $ids = implode(',', $this->ids);
        $a4 = $this->get("/finances/paiements/recus?ids={$ids}")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame(3, preg_match_all('#/Type\s*/Page[^s]#', $a4->getContent()));
        $this->get("/finances/paiements/recus?ids={$ids}&format=thermique")->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_recu_d_une_autre_ecole_refuse(): void
    {
        $etranger = (int) DB::table('paiement')->where('idEcole', '!=', $this->ecole)->value('id_paiement');
        $this->get('/finances/paiements/recus?ids=' . $this->ids[0] . ',' . $etranger)->assertNotFound();
        $this->get('/finances/paiements/recus?ids=')->assertNotFound();
    }

    public function test_impression_lancee_apres_le_paiement(): void
    {
        $page = $this->withSession(['idEcole' => $this->ecole, 'success' => '3 paiement(s) enregistré(s).', 'created_payment_ids' => $this->ids])
            ->get('/finances/paiements')->assertOk();
        $page->assertSee('id="recusCrees"', false)->assertSee('Imprimer les 3 reçus (A4)')
            ->assertSee(route('finances.paiements.recus', ['ids' => implode(',', $this->ids), 'format' => 'thermique']));

        $seul = $this->withSession(['idEcole' => $this->ecole, 'success' => 'ok', 'created_payment_ids' => [$this->ids[0]]])
            ->get('/finances/paiements')->assertOk();
        $seul->assertSee('Imprimer le reçu (A4)')->assertDontSee('Imprimer un reçu à la fois');
    }
}
