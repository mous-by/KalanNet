<?php

namespace App\Services\Notifications;

use App\Models\AppNotification;
use App\Support\SchemaExiste;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Notifications sur les appareils, même quand KalanNet est fermé.
 *
 * Chaque notification de la cloche (AppNotification) est aussi envoyée aux
 * appareils abonnés de son destinataire : application mobile (Expo) et site
 * installé ou navigateur (Web Push). L'envoi se fait après la réponse à
 * l'utilisateur (fin de la requête ou de la commande) : une page n'attend
 * jamais, et une panne d'envoi ne casse jamais l'action qui a créé la notification.
 */
class PushNotifications
{
    /** @var int[] */
    private static array $enAttente = [];

    private static bool $planifie = false;

    public static function planifier(AppNotification $notification): void
    {
        if (!config('services.push.actif', true) || !SchemaExiste::table('push_abonnements')) {
            return;
        }

        self::$enAttente[] = (int) $notification->getKey();
        if (!self::$planifie) {
            self::$planifie = true;
            app()->terminating(function () {
                $ids = self::$enAttente;
                self::$enAttente = [];
                self::$planifie = false;
                try {
                    app(self::class)->envoyer($ids);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });
        }
    }

    /** @param int[] $ids */
    public function envoyer(array $ids): void
    {
        if (!$ids) {
            return;
        }

        $notifications = AppNotification::whereIn('id', $ids)->get();
        $abonnements = DB::table('push_abonnements')
            ->whereIn('user_id', $notifications->pluck('user_id')->unique()->all())
            ->get()
            ->groupBy('user_id');

        $expo = [];
        $webPush = null;

        foreach ($notifications as $notification) {
            $contenu = $this->contenu($notification);
            foreach ($abonnements->get($notification->user_id, collect()) as $abonnement) {
                if ($abonnement->type === 'expo') {
                    $expo[] = ['abonnement' => $abonnement->id, 'message' => [
                        'to' => $abonnement->jeton,
                        'title' => $contenu['titre'],
                        'body' => $contenu['message'],
                        'data' => ['lien' => $contenu['lien'], 'id' => $contenu['id']],
                        'sound' => 'default',
                        'channelId' => 'default',
                        'priority' => 'high',
                    ]];
                } elseif ($abonnement->type === 'web') {
                    $webPush ??= WebPush::depuisConfig();
                    if (!$webPush) {
                        continue;
                    }
                    try {
                        $code = $webPush->envoyer($abonnement->jeton, (string) $abonnement->cle_p256dh, (string) $abonnement->cle_auth, $contenu);
                        if (in_array($code, [404, 410], true)) {
                            // Le navigateur a retiré l'abonnement (désinstallé, permission retirée).
                            DB::table('push_abonnements')->where('id', $abonnement->id)->delete();
                        }
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                }
            }
        }

        $this->envoyerExpo($expo);
    }

    /** Titre, texte court et lien d'une notification (rien de plus ne quitte le serveur). */
    private function contenu(AppNotification $notification): array
    {
        $lien = (string) ($notification->link ?: '/dashboard');

        return [
            'id' => (int) $notification->id,
            'titre' => Str::limit(trim((string) $notification->title) ?: 'KalanNet', 80),
            'message' => Str::limit(trim(strip_tags((string) $notification->message)), 180),
            'lien' => Str::startsWith($lien, ['http://', 'https://']) ? $lien : url($lien),
        ];
    }

    /** Service d'Expo : 100 messages par envoi ; les téléphones désinscrits sont oubliés. */
    private function envoyerExpo(array $messages): void
    {
        foreach (array_chunk($messages, 100) as $lot) {
            try {
                $requete = Http::timeout(15)->acceptJson();
                if ($jeton = config('services.push.expo_access_token')) {
                    $requete = $requete->withToken($jeton);
                }
                $reponse = $requete->post('https://exp.host/--/api/v2/push/send', array_column($lot, 'message'));
                foreach ((array) $reponse->json('data', []) as $i => $ticket) {
                    if (($ticket['status'] ?? '') === 'error' && ($ticket['details']['error'] ?? '') === 'DeviceNotRegistered') {
                        DB::table('push_abonnements')->where('id', $lot[$i]['abonnement'] ?? 0)->delete();
                    }
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }

    /** Ajoute ou rattache un appareil au compte (un appareil = un seul compte : le dernier connecté). */
    public static function abonner(int $userId, string $type, string $jeton, ?string $p256dh = null, ?string $auth = null, ?string $appareil = null): string
    {
        $empreinte = hash('sha256', $type . '|' . $jeton);
        $valeurs = [
            'user_id' => $userId,
            'type' => $type,
            'jeton' => $jeton,
            'cle_p256dh' => $p256dh,
            'cle_auth' => $auth,
            'appareil' => $appareil ? Str::limit($appareil, 115) : null,
            'vu_le' => now(),
            'updated_at' => now(),
        ];
        if (DB::table('push_abonnements')->where('empreinte', $empreinte)->exists()) {
            DB::table('push_abonnements')->where('empreinte', $empreinte)->update($valeurs);
        } else {
            DB::table('push_abonnements')->insert($valeurs + ['empreinte' => $empreinte, 'created_at' => now()]);
        }

        return $empreinte;
    }

    public static function desabonner(int $userId, string $type, string $jeton): void
    {
        DB::table('push_abonnements')->where('user_id', $userId)
            ->where('empreinte', hash('sha256', $type . '|' . $jeton))->delete();
    }
}
