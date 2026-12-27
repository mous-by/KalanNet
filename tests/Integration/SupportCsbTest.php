<?php

namespace Tests\Integration;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Support CSB : un utilisateur ouvre et suit ses tickets auprès de CSB (API du site CSB simulée). */
class SupportCsbTest extends IntegrationTestCase
{
    private function ticket(array $extra = []): array
    {
        return $extra + [
            'number' => 'TCK-2026-0042', 'subject' => 'Bulletins vides', 'category' => 'logiciel', 'category_label' => 'Assistance sur un logiciel',
            'priority' => 'haute', 'priority_label' => 'Haute', 'status' => 'attente_client', 'status_label' => 'En attente de votre réponse',
            'is_open' => true, 'awaiting_reporter' => true, 'device' => null, 'created_at' => now()->toIso8601String(), 'last_activity_at' => now()->toIso8601String(), 'closed_at' => null,
            'messages' => [
                ['id' => 1, 'from' => 'reporter', 'author' => 'Moi', 'body' => 'Page blanche à l\'impression.', 'created_at' => now()->toIso8601String(), 'attachment' => null],
                ['id' => 2, 'from' => 'csb', 'author' => 'Awa', 'body' => 'Videz le cache du navigateur.', 'created_at' => now()->toIso8601String(), 'attachment' => ['name' => 'guide.pdf', 'size' => 1200]],
            ],
        ];
    }

    public function test_un_utilisateur_ouvre_et_suit_un_ticket_csb(): void
    {
        config(['services.csb_support.url' => 'https://csb.test', 'services.csb_support.token' => 'csb_test']);
        Cache::forget('csb_support.options');
        Http::fake([
            'csb.test/api/v1/tickets/options' => Http::response(['categories' => ['logiciel' => 'Assistance sur un logiciel'], 'priorities' => ['normale' => 'Normale', 'haute' => 'Haute']]),
            'csb.test/api/v1/tickets/TCK-2026-0042/messages' => Http::response(['data' => $this->ticket()], 201),
            'csb.test/api/v1/tickets/TCK-2026-0042*' => Http::response(['data' => $this->ticket()]),
            'csb.test/api/v1/tickets*' => fn (Request $r) => $r->method() === 'POST' ? Http::response(['data' => $this->ticket()], 201) : Http::response(['data' => [$this->ticket()]]),
        ]);
        $enseignant = $this->compte('enseignant', 1);

        $this->actingAs($enseignant)->withSession(['idEcole' => 1])->get('/dashboard')->assertSee(__('support_csb.menu'));
        $this->get('/support-csb')->assertOk()->assertSee('Bulletins vides')->assertSee(__('support_csb.a_vous'));
        $this->get('/support-csb/nouveau')->assertOk()->assertSee('Assistance sur un logiciel');

        $this->post('/support-csb', ['subject' => 'Bulletins vides', 'category' => 'logiciel', 'priority' => 'haute', 'message' => 'Page blanche à l\'impression.'])
            ->assertRedirect('/support-csb/TCK-2026-0042')->assertSessionHas('success');
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://csb.test/api/v1/tickets'
            && $r->hasHeader('Authorization', 'Bearer csb_test') && $r['reporter']['ref'] === (string) $enseignant->idUtilisateur
            && $r['reporter']['name'] === $enseignant->nomPrenom
            && $r['reporter']['organization'] === \Illuminate\Support\Facades\DB::table('ecole')->where('idEcole', 1)->value('nomEcole'));

        $this->get('/support-csb/TCK-2026-0042')->assertOk()->assertSee('Videz le cache du navigateur.')->assertSee('guide.pdf');
        $this->post('/support-csb/TCK-2026-0042/messages', ['body' => 'Toujours vide.'])->assertRedirect('/support-csb/TCK-2026-0042');
    }

    public function test_csb_injoignable_ou_non_configure(): void
    {
        $parent = $this->compte('parent', 1);

        config(['services.csb_support.url' => null, 'services.csb_support.token' => null]);
        $this->actingAs($parent)->withSession(['idEcole' => 1])->get('/dashboard')->assertDontSee(__('support_csb.menu'));
        $this->get('/support-csb')->assertOk()->assertSee(__('support_csb.non_configure'));

        config(['services.csb_support.url' => 'https://csb.test', 'services.csb_support.token' => 'csb_test']);
        Http::fake(['csb.test/*' => Http::response('', 503)]);
        $this->get('/support-csb')->assertOk()->assertSee(__('support_csb.injoignable'));
        $this->from('/support-csb/nouveau')->post('/support-csb', ['subject' => 'Panne', 'category' => 'logiciel', 'priority' => 'haute', 'message' => 'Plus rien ne marche depuis ce matin.'])
            ->assertRedirect('/support-csb/nouveau')->assertSessionHas('error')->assertSessionHasInput('subject', 'Panne');
    }

    public function test_dae_dcap_et_ecole_a_l_abonnement_expire_contactent_csb(): void
    {
        config(['services.csb_support.url' => 'https://csb.test', 'services.csb_support.token' => 'csb_test']);
        Cache::forget('csb_support.options');
        Http::fake([
            'csb.test/api/v1/tickets/options' => Http::response(['categories' => ['logiciel' => 'Assistance sur un logiciel'], 'priorities' => ['normale' => 'Normale']]),
            'csb.test/api/v1/tickets*' => Http::response(['data' => [$this->ticket()]]),
        ]);

        // DAE / DCAP : écrans d'école interdits, mais le support CSB est ouvert.
        foreach (['DAE', 'DCAP'] as $droit) {
            $this->actingAs($this->compte($droit))->get('/support-csb')->assertOk()->assertSee('Bulletins vides');
            $this->get('/support-csb/nouveau')->assertOk();
            $this->get('/eleves')->assertRedirect('/dashboard');
        }

        // Abonnement expiré : redirection vers l'abonnement, sauf pour le support CSB.
        DB::table('abonnements')->where('ecole_id', 1)->update(['fin_at' => now()->subMonth()]);
        $this->actingAs($this->compte('enseignant', 1))->withSession(['idEcole' => 1]);
        $this->get('/eleves')->assertRedirect(route('abonnements.index'));
        $this->get('/support-csb')->assertOk()->assertSee('Bulletins vides');
    }

    public function test_un_ticket_ou_une_reponse_previent_les_superadmins(): void
    {
        config(['services.csb_support.url' => 'https://csb.test', 'services.csb_support.token' => 'csb_test', 'services.push.actif' => false]);
        Http::fake([
            'csb.test/api/v1/tickets/TCK-2026-0042/messages' => Http::response(['data' => $this->ticket()], 201),
            'csb.test/api/v1/tickets' => Http::response(['data' => $this->ticket()], 201),
        ]);
        $admin = \App\Models\User::withoutGlobalScopes()->where('droit', 'Admin')->where('idEcole', 44)->where('statut', 1)->first()
            ?? $this->markTestSkipped('Aucun Admin pour l\'école 44.');
        $supAdmin = \App\Models\User::withoutGlobalScopes()->where('droit', 'SupAdmin')->where('statut', 1)->first();
        $alertes = fn () => \App\Models\AppNotification::where('user_id', $supAdmin->idUtilisateur)->where('data->event', 'SUPPORT_TICKET');
        $avant = $alertes()->count();

        $this->withoutMiddleware([\App\Http\Middleware\EnsureActiveSubscription::class]);
        $this->actingAs($admin)->withSession(['idEcole' => 44])->post('/support-csb', ['subject' => 'Bulletins vides', 'category' => 'logiciel', 'priority' => 'haute', 'message' => 'Page blanche à l\'impression.'])
            ->assertRedirect('/support-csb/TCK-2026-0042');
        $this->assertSame($avant + 1, $alertes()->count());
        $derniere = $alertes()->latest('id')->first();
        $this->assertSame('Nouveau ticket TCK-2026-0042', $derniere->title);
        $this->assertStringContainsString('Bulletins vides', $derniere->message);
        $this->assertSame('https://csb.test/tickets', $derniere->link);

        $this->post('/support-csb/TCK-2026-0042/messages', ['body' => 'Toujours vide.'])->assertRedirect('/support-csb/TCK-2026-0042');
        $this->assertSame($avant + 2, $alertes()->count());
        $this->assertSame('Nouvelle réponse au ticket TCK-2026-0042', $alertes()->latest('id')->value('title'));
    }
}
