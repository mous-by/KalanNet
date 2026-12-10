<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Envoi d'un message WhatsApp à un parent (élève absent à un appel d'épreuve), par le fournisseur choisi dans
 * config/services.php ('whatsapp.driver') : « meta » (API WhatsApp Business, modèle approuvé) ou « ultramsg ».
 * Sans fournisseur configuré, rien n'est envoyé. Une erreur d'envoi est journalisée, jamais remontée.
 */
class WhatsApp
{
    public function actif(): bool
    {
        return match (config('services.whatsapp.driver')) {
            'meta' => filled(config('services.whatsapp.meta.token')) && filled(config('services.whatsapp.meta.phone_number_id')),
            'ultramsg' => filled(config('services.whatsapp.ultramsg.instance')) && filled(config('services.whatsapp.ultramsg.token')),
            default => false,
        };
    }

    /**
     * Numéro international sans « + » (ex. 22370112233) : indicatif du pays de l'école + numéro local (le numéro
     * saisi avec ou sans indicatif). Null si le numéro n'a pas la longueur attendue dans ce pays.
     */
    public static function numeroInternational(string $telephone, ?int $ecoleId): ?string
    {
        $pays = \App\Support\Devise::resolvePays($ecoleId);
        $local = preg_replace('/\D/', '', \App\Support\Telephone::normalize($telephone, $pays)) ?? '';
        if ($local === '' || ($pays->telephone_longueur && strlen($local) !== (int) $pays->telephone_longueur)) {
            return null;
        }

        return ltrim((string) $pays->indicatif_telephone, '+').$local;
    }

    /** Texte du message (UltraMsg ; avec Meta, le modèle approuvé reprend les mêmes informations). */
    public static function texteAbsence(array $d): string
    {
        return "*{$d['ecole']}*\nBonjour, votre enfant *{$d['eleve']}* a été marqué « {$d['statut']} » à l'appel « {$d['appel']} » du {$d['date']}.\n"
            .'Pour toute question, contactez l’école.';
    }

    /**
     * @param  array{eleve: string, statut: string, appel: string, date: string, ecole: string}  $d
     */
    public function envoyerAbsence(string $numero, array $d): bool
    {
        if (!$this->actif()) {
            return false;
        }

        try {
            $reponse = match (config('services.whatsapp.driver')) {
                'meta' => Http::withToken((string) config('services.whatsapp.meta.token'))->timeout(10)
                    ->post('https://graph.facebook.com/'.config('services.whatsapp.meta.version', 'v21.0').'/'.config('services.whatsapp.meta.phone_number_id').'/messages', [
                        'messaging_product' => 'whatsapp',
                        'to' => $numero,
                        'type' => 'template',
                        'template' => [
                            'name' => config('services.whatsapp.meta.template', 'absence_eleve'),
                            'language' => ['code' => config('services.whatsapp.meta.langue', 'fr')],
                            'components' => [[
                                'type' => 'body',
                                'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => (string) $v],
                                    [$d['eleve'], $d['statut'], $d['appel'], $d['date'], $d['ecole']]),
                            ]],
                        ],
                    ]),
                'ultramsg' => Http::asForm()->timeout(10)
                    ->post('https://api.ultramsg.com/'.config('services.whatsapp.ultramsg.instance').'/messages/chat', [
                        'token' => config('services.whatsapp.ultramsg.token'),
                        'to' => '+'.$numero,
                        'body' => self::texteAbsence($d),
                    ]),
            };

            if ($reponse->failed()) {
                Log::warning('WhatsApp non envoyé ('.config('services.whatsapp.driver').', '.$reponse->status().') : '.mb_substr($reponse->body(), 0, 300));

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('WhatsApp non envoyé : '.$e->getMessage());

            return false;
        }
    }
}
