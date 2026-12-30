<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Once;

/**
 * Mesure de vitesse : l'Admin d'écoles réelles ouvre chaque page web sans paramètre. Pour chaque page : temps,
 * nombre de requêtes SQL, requête la plus répétée (signe d'un N+1) et requête la plus lente. Rapport JSON dans
 * KALANNET_VITESSE_RAPPORT ; écoles dans KALANNET_VITESSE_ECOLES (ex. « 1228,45 »). Aucune donnée personnelle.
 */
class AuditVitesseTest extends IntegrationTestCase
{
    private const IGNOREES = ['#^(api|_|sanctum|storage|territoire|revendeur|support-csb|logout|login|up$|version$)#', '#(export|excel|pdf|telecharger|download|csv|zip)#i'];

    public function test_mesure_de_vitesse(): void
    {
        $rapport = getenv('KALANNET_VITESSE_RAPPORT');
        if (!$rapport) {
            $this->markTestSkipped('Mesure à la demande : définir KALANNET_VITESSE_RAPPORT=chemin du rapport JSON.');
        }
        Http::fake();
        Mail::fake();
        Notification::fake();
        Queue::fake();
        set_time_limit(0);

        $routes = collect(app('router')->getRoutes())->filter(fn ($r) => in_array('GET', $r->methods(), true) && !str_contains($r->uri(), '{'))
            ->reject(fn ($r) => collect(self::IGNOREES)->contains(fn ($m) => preg_match($m, $r->uri())))->values();

        $resultats = [];
        foreach (array_filter(array_map('intval', explode(',', (string) getenv('KALANNET_VITESSE_ECOLES')))) as $ecole) {
            // Abonnement en cours le temps de la mesure (annulé avec la transaction du test).
            DB::table('abonnements')->where('ecole_id', $ecole)->update(['fin_at' => now()->addDay()]);
            $admin = $this->adminComplet($ecole);
            foreach ($routes as $route) {
                Once::flush();
                app('auth')->forgetGuards();
                $this->actingAs($admin->fresh())->withSession(['idEcole' => $ecole]);
                $requetes = [];
                DB::listen(function ($q) use (&$requetes) {
                    $requetes[] = ['sql' => $q->sql, 'ms' => $q->time];
                });
                $debut = microtime(true);
                try {
                    $statut = $this->get('/'.$route->uri())->getStatusCode();
                } catch (\Throwable) {
                    $statut = 'exception';
                }
                $ms = (microtime(true) - $debut) * 1000;
                DB::getEventDispatcher()->forget(\Illuminate\Database\Events\QueryExecuted::class);

                $formes = collect($requetes)->countBy(fn ($r) => preg_replace('/\b\d+\b/', '?', $r['sql']));
                $lente = collect($requetes)->sortByDesc('ms')->first();
                $resultats[] = [
                    'ecole' => $ecole, 'uri' => $route->uri(), 'statut' => $statut, 'ms' => (int) round($ms),
                    'requetes' => count($requetes), 'sql_ms' => (int) round(collect($requetes)->sum('ms')),
                    'repetee' => $formes->sortDesc()->keys()->first() ? mb_substr($formes->sortDesc()->keys()->first(), 0, 160) : null,
                    'repetitions' => (int) ($formes->max() ?? 0),
                    'plus_lente' => $lente ? mb_substr($lente['sql'], 0, 160) : null, 'plus_lente_ms' => (int) round($lente['ms'] ?? 0),
                ];
            }
        }

        file_put_contents($rapport, json_encode($resultats, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->assertNotEmpty($resultats);
    }
}
