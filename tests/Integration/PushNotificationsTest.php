<?php

namespace Tests\Integration;

use App\Models\AppNotification;
use App\Services\Notifications\PushNotifications;
use App\Services\Notifications\WebPush;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Notifications sur les appareils : abonnement du site et du téléphone,
 * envoi à chaque notification de la cloche, retrait à la déconnexion.
 */
class PushNotificationsTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!\App\Support\SchemaExiste::table('push_abonnements')) {
            $this->markTestSkipped('Table push_abonnements absente : lancer les migrations.');
        }
        [$publique, $privee] = WebPush::nouvellesCles();
        config(['services.webpush.public_key' => $publique, 'services.webpush.private_key' => $privee]);
        $this->withoutMiddleware([\App\Http\Middleware\EnsureActiveSubscription::class, \App\Http\Middleware\Api\EnsureActiveSubscriptionApi::class]);
    }

    private function cleNavigateur(): array
    {
        $ua = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $d = openssl_pkey_get_details($ua)['ec'];

        return [
            WebPush::b64e("\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT)),
            WebPush::b64e(random_bytes(16)),
        ];
    }

    public function test_abonnement_envoi_et_deconnexion(): void
    {
        $admin = $this->compte('Admin');
        [$p256dh, $auth] = $this->cleNavigateur();
        $adresse = 'https://fcm.googleapis.com/fcm/send/test-' . uniqid();

        // Une adresse qui n'est pas un service officiel est refusée (le serveur n'y enverra jamais rien).
        $this->actingAs($admin)->withSession(['idEcole' => $admin->idEcole])
            ->postJson('/push/abonnement', ['endpoint' => 'https://exemple.com/piege', 'keys' => ['p256dh' => $p256dh, 'auth' => $auth]])
            ->assertStatus(422);

        $this->actingAs($admin)->withSession(['idEcole' => $admin->idEcole])
            ->postJson('/push/abonnement', ['endpoint' => $adresse, 'keys' => ['p256dh' => $p256dh, 'auth' => $auth]])
            ->assertOk();
        PushNotifications::abonner((int) $admin->idUtilisateur, 'expo', 'ExponentPushToken[test' . uniqid() . ']');
        $this->assertSame(2, DB::table('push_abonnements')->where('user_id', $admin->idUtilisateur)->count());

        Http::fake([
            // 1er envoi : reçu ; 2e envoi : abonnement mort (410).
            'fcm.googleapis.com/*' => Http::sequence()->push('', 201)->push('', 410),
            'exp.host/*' => Http::response(['data' => [['status' => 'ok']]]),
        ]);
        $notification = AppNotification::create([
            'user_id' => $admin->idUtilisateur, 'type' => 'test', 'title' => 'Absence signalée',
            'message' => 'Un élève est absent ce matin.', 'link' => '/dashboard',
        ]);
        app(PushNotifications::class)->envoyer([$notification->id]);

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), $adresse)
            && $r->hasHeader('Content-Encoding', 'aes128gcm')
            && str_starts_with($r->header('Authorization')[0] ?? '', 'vapid t='));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'exp.host')
            && ($r->data()[0]['title'] ?? '') === 'Absence signalée'
            && str_ends_with($r->data()[0]['data']['lien'] ?? '', '/dashboard'));

        // Abonnement mort côté navigateur (410) : oublié.
        app(PushNotifications::class)->envoyer([$notification->id]);
        $this->assertSame(0, DB::table('push_abonnements')->where('user_id', $admin->idUtilisateur)->where('type', 'web')->count());
    }

    public function test_apres_une_reconnexion_le_navigateur_renvoie_son_abonnement(): void
    {
        $admin = $this->compte('Admin');
        $page = fn (array $session) => $this->actingAs($admin)->withSession(['idEcole' => $admin->idEcole] + $session)->get('/profil');

        // Nouvelle session (après une déconnexion, qui a retiré l'appareil) : le navigateur doit renvoyer l'abonnement.
        $reponse = $page([]);
        if ($reponse->status() !== 200) {
            $this->markTestSkipped('Page du profil indisponible pour ce compte (abonnement de l\'école).');
        }
        $reponse->assertSee('data-deja="0"', false);
        // Déjà envoyé dans cette session : pas de nouvel envoi à chaque page.
        $page(['push_empreinte' => 'x'])->assertSee('data-deja="1"', false);
    }

    public function test_l_essai_rend_la_reponse_d_expo_pour_chaque_telephone(): void
    {
        $admin = $this->compte('Admin');
        PushNotifications::abonner((int) $admin->idUtilisateur, 'expo', 'ExponentPushToken[ok' . uniqid() . ']', null, null, 'iPhone de test');
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'error', 'message' => 'Could not find APNs credentials', 'details' => ['error' => 'InvalidCredentials']]]])]);
        config(['services.push.actif' => false]);
        $notification = AppNotification::create(['user_id' => $admin->idUtilisateur, 'type' => 'test', 'title' => 'Essai', 'message' => 'Essai', 'link' => '/dashboard']);

        $resultats = app(PushNotifications::class)->essayer($notification);
        $iphone = collect($resultats)->firstWhere('appareil', 'iPhone de test');
        $this->assertFalse($iphone['ok']);
        $this->assertStringContainsString('InvalidCredentials', $iphone['resultat']);
        $this->assertStringContainsString('APNs', $iphone['resultat']);
    }

    public function test_telephone_abonne_puis_retire_a_la_deconnexion(): void
    {
        $admin = $this->compte('Admin');
        $jeton = 'ExponentPushToken[tel' . uniqid() . ']';
        $token = $admin->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/push/jeton', ['jeton' => 'pas-un-jeton'])->assertStatus(422);
        $this->withToken($token)->postJson('/api/v1/push/jeton', ['jeton' => $jeton, 'appareil' => 'Android'])->assertOk();
        $this->assertTrue(DB::table('push_abonnements')->where('user_id', $admin->idUtilisateur)->where('jeton', $jeton)->exists());

        app('auth')->forgetGuards();
        $this->withToken($token)->postJson('/api/v1/auth/logout', ['jeton_push' => $jeton])->assertOk();
        $this->assertFalse(DB::table('push_abonnements')->where('jeton', $jeton)->exists());
    }
}
