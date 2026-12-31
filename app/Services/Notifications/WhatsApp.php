<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Envoi d'un message WhatsApp (parent : absence, résultat de module ; enseignant : son compte), par le fournisseur choisi dans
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
        return $this->envoyer($numero, self::texteAbsence($d), (string) config('services.whatsapp.meta.template', 'absence_eleve'),
            [$d['eleve'], $d['statut'], $d['appel'], $d['date'], $d['ecole']]);
    }

    /** Formation modulaire : résultat d'un module à l'arrêt d'une session (« Validé », « Session » = reprise). */
    public static function texteResultatModule(array $d): string
    {
        return "*{$d['ecole']}*\nBonjour, résultat de *{$d['eleve']}* au module {$d['module']} (session {$d['session']}) : *{$d['resultat']}*.\n"
            .'Pour toute question, contactez l’école.';
    }

    /**
     * @param  array{eleve: string, module: string, session: int|string, resultat: string, ecole: string}  $d
     */
    public function envoyerResultatModule(string $numero, array $d): bool
    {
        return $this->envoyer($numero, self::texteResultatModule($d), (string) config('services.whatsapp.meta.template_module', 'resultat_module'),
            [$d['eleve'], $d['module'], $d['session'], $d['resultat'], $d['ecole']]);
    }

    /** Compte créé pour un enseignant : identifiant et mot de passe temporaire, à changer à la 1re connexion. */
    public static function texteCompte(array $d): string
    {
        return "*{$d['ecole']}*\nBonjour {$d['nom']}, votre compte KalanNet a été créé.\n"
            ."Identifiant : {$d['identifiant']}\n"
            ."Mot de passe temporaire : *{$d['mot_de_passe']}*\n"
            ."Connectez-vous sur {$d['lien']} : ce mot de passe est valable {$d['heures']} heures et vous serez invité à le changer.\n"
            .'Ne le communiquez à personne.';
    }

    /**
     * @param  array{nom: string, ecole: string, identifiant: string, mot_de_passe: string, lien: string, heures: int|string}  $d
     */
    public function envoyerCompte(string $numero, array $d): bool
    {
        return $this->envoyer($numero, self::texteCompte($d), (string) config('services.whatsapp.meta.template_compte', 'compte_kalannet'),
            [$d['nom'], $d['ecole'], $d['identifiant'], $d['mot_de_passe'], $d['lien'], $d['heures']]);
    }

    /** Meta : modèle approuvé et ses paramètres ; UltraMsg : le texte. */
    private function envoyer(string $numero, string $texte, string $modele, array $parametres): bool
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
                            'name' => $modele,
                            'language' => ['code' => config('services.whatsapp.meta.langue', 'fr')],
                            'components' => [[
                                'type' => 'body',
                                'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => (string) $v], $parametres),
                            ]],
                        ],
                    ]),
                'ultramsg' => Http::asForm()->timeout(10)
                    ->post('https://api.ultramsg.com/'.config('services.whatsapp.ultramsg.instance').'/messages/chat', [
                        'token' => config('services.whatsapp.ultramsg.token'),
                        'to' => '+'.$numero,
                        'body' => $texte,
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
