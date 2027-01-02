<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Audit de sécurité : fichiers privés du disque local (URL signée exigée, pas de remontée de dossiers, pas de dépôt
 * anonyme) et connexion (blocage après des échecs, par compte puis par adresse IP).
 */
class AttaqueFichiersConnexionTest extends IntegrationTestCase
{
    public function test_fichiers_prives_inaccessibles_sans_signature(): void
    {
        file_put_contents(storage_path('app/private/zaudit.txt'), 'secret');
        try {
            foreach (['/storage/zaudit.txt', '/storage/..%2F..%2F.env', '/storage/../../.env', '/storage/%2e%2e/%2e%2e/.env', '/storage/zaudit.txt?signature=x&expires=9999999999'] as $url) {
                $r = $this->get($url);
                $this->assertContains($r->status(), [403, 404], "Lecture permise : {$url}");
                $this->assertStringNotContainsString('secret', (string) $r->getContent());
                $this->assertStringNotContainsString('APP_KEY', (string) $r->getContent());
            }
            $this->assertContains($this->call('PUT', '/storage/zaudit-depot.php?upload=1', [], [], [], [], '<?php echo 1;')->status(), [403, 404]);
            $this->assertFileDoesNotExist(storage_path('app/private/zaudit-depot.php'));
        } finally {
            @unlink(storage_path('app/private/zaudit.txt'));
        }
    }

    public function test_connexion_bloquee_apres_des_echecs(): void
    {
        $ip = '203.0.113.'.random_int(1, 254);
        $tenter = fn (string $id) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/login', ['identifier' => $id, 'pwd' => 'mauvais']);

        // Un même compte : bloqué à la 6e tentative.
        for ($i = 0; $i < 5; $i++) {
            $tenter('zaudit.cible@example.test')->assertStatus(401);
        }
        $tenter('zaudit.cible@example.test')->assertStatus(429);

        // Un même mot de passe essayé sur de nombreux comptes depuis une IP : bloqué après ECHECS_PAR_IP échecs.
        for ($i = 0; $i < \App\Http\Controllers\Api\V1\AuthController::ECHECS_PAR_IP - 5; $i++) {
            $tenter("zaudit{$i}@example.test")->assertStatus(401);
        }
        $tenter('zaudit.autre@example.test')->assertStatus(429);

        // Une autre adresse IP n'est pas concernée.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->postJson('/api/v1/auth/login', ['identifier' => 'zaudit.autre@example.test', 'pwd' => 'mauvais'])->assertStatus(401);

        // Web : même règle.
        $ipWeb = '192.0.2.'.random_int(1, 254);
        for ($i = 0; $i < \App\Http\Controllers\AuthController::ECHECS_PAR_IP; $i++) {
            RateLimiter::hit('login-ip:'.$ipWeb, 900);
        }
        $this->withServerVariables(['REMOTE_ADDR' => $ipWeb])->post('/login', ['identifier' => 'zaudit@example.test', 'pwd' => 'x'])
            ->assertSessionHas('login_retry_after');
    }

    public function test_un_faux_en_tete_x_forwarded_for_ne_contourne_pas_le_blocage(): void
    {
        // Connexion directe : l'en-tête est écrit par l'attaquant, qui le change à chaque essai.
        $direct = fn (int $i) => $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->withHeader('X-Forwarded-For', '10.9.0.'.$i)
            ->postJson('/api/v1/auth/login', ['identifier' => "zaudit.xff{$i}@example.test", 'pwd' => 'mauvais'])->status();
        $this->assertContains(429, array_map($direct, range(1, \App\Http\Controllers\Api\V1\AuthController::ECHECS_PAR_IP + 10)), 'Direct : un faux X-Forwarded-For contourne la limite par IP.');

        // Derrière un proxy interne : seule la dernière adresse (ajoutée par le proxy) compte.
        $proxy = fn (int $i) => $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->withHeader('X-Forwarded-For', '10.9.1.'.$i.', 198.51.100.50')
            ->postJson('/api/v1/auth/login', ['identifier' => "zaudit.proxy{$i}@example.test", 'pwd' => 'mauvais'])->status();
        $this->assertContains(429, array_map($proxy, range(1, \App\Http\Controllers\Api\V1\AuthController::ECHECS_PAR_IP + 10)), 'Proxy : un faux X-Forwarded-For contourne la limite par IP.');
    }

    public function test_un_compte_est_protege_meme_depuis_de_nombreuses_adresses(): void
    {
        $essai = fn (int $i) => $this->withServerVariables(['REMOTE_ADDR' => '198.18.0.'.$i])
            ->postJson('/api/v1/auth/login', ['identifier' => 'zaudit.reparti@example.test', 'pwd' => 'mauvais'.$i])->status();
        $statuts = array_map($essai, range(1, 12));
        $this->assertSame(array_fill(0, 10, 401), array_slice($statuts, 0, 10));
        $this->assertSame([429, 429], array_slice($statuts, 10));
    }
}
