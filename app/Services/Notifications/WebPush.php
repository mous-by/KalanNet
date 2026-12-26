<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Http;

/**
 * Notification Web (Web Push) sans bibliothèque externe :
 * - message chiffré pour le navigateur (RFC 8291, « aes128gcm ») ;
 * - expéditeur prouvé par une clé VAPID (RFC 8292).
 * Les clés se créent avec « php artisan kalannet:push-cles ».
 */
class WebPush
{
    private const SPKI_P256 = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public function __construct(
        private readonly string $clePublique,
        private readonly string $clePrivee,
        private readonly string $contact,
    ) {
    }

    public static function depuisConfig(): ?self
    {
        $publique = (string) config('services.webpush.public_key');
        $privee = (string) config('services.webpush.private_key');
        if ($publique === '' || $privee === '') {
            return null;
        }

        return new self($publique, $privee, (string) config('services.webpush.subject', config('app.url')));
    }

    /** Envoie le message ; rend le code HTTP du service du navigateur (201 = reçu, 404/410 = abonnement mort). */
    public function envoyer(string $adresse, string $p256dh, string $auth, array $contenu): int
    {
        $corps = $this->chiffrer(json_encode($contenu, JSON_UNESCAPED_UNICODE), self::b64d($p256dh), self::b64d($auth));
        $origine = parse_url($adresse, PHP_URL_SCHEME) . '://' . parse_url($adresse, PHP_URL_HOST);

        $reponse = Http::timeout(10)
            ->withHeaders([
                'Authorization' => 'vapid t=' . $this->jeton($origine) . ', k=' . $this->clePublique,
                'Content-Encoding' => 'aes128gcm',
                'TTL' => '86400',
                'Urgency' => 'normal',
            ])
            ->withBody($corps, 'application/octet-stream')
            ->post($adresse);

        return $reponse->status();
    }

    /** Paire de clés VAPID : [publique, privée] en base64url. */
    public static function nouvellesCles(): array
    {
        $cle = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $d = openssl_pkey_get_details($cle)['ec'];

        return [
            self::b64e("\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT)),
            self::b64e(str_pad($d['d'], 32, "\0", STR_PAD_LEFT)),
        ];
    }

    private function jeton(string $origine): string
    {
        $entete = self::b64e(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $charge = self::b64e(json_encode(['aud' => $origine, 'exp' => time() + 12 * 3600, 'sub' => $this->contact]));
        $signature = '';
        openssl_sign("$entete.$charge", $signature, $this->clePriveePem(), OPENSSL_ALGO_SHA256);

        return "$entete.$charge." . self::b64e(self::derVersBrut($signature));
    }

    private function chiffrer(string $message, string $uaPublique, string $secretAuth): string
    {
        $ephemere = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $e = openssl_pkey_get_details($ephemere)['ec'];
        $asPublique = "\x04" . str_pad($e['x'], 32, "\0", STR_PAD_LEFT) . str_pad($e['y'], 32, "\0", STR_PAD_LEFT);

        $uaCle = openssl_pkey_get_public(self::pem(hex2bin(self::SPKI_P256) . $uaPublique, 'PUBLIC KEY'));
        $secretEcdh = openssl_pkey_derive($uaCle, $ephemere);

        $prkCle = hash_hmac('sha256', $secretEcdh, $secretAuth, true);
        $ikm = hash_hmac('sha256', "WebPush: info\0" . $uaPublique . $asPublique . "\x01", $prkCle, true);
        $sel = random_bytes(16);
        $prk = hash_hmac('sha256', $ikm, $sel, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);

        $tag = '';
        $chiffre = openssl_encrypt($message . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);

        return $sel . pack('N', 4096) . chr(65) . $asPublique . $chiffre . $tag;
    }

    private function clePriveePem(): string
    {
        $d = self::b64d($this->clePrivee);
        $publique = self::b64d($this->clePublique);
        $der = hex2bin('30770201010420') . $d . hex2bin('a00a06082a8648ce3d030107a144034200') . $publique;

        return self::pem($der, 'EC PRIVATE KEY');
    }

    /** Signature ECDSA DER → r||s (64 octets), forme attendue par JWT. */
    private static function derVersBrut(string $der): string
    {
        $pos = 2;
        $lire = function () use ($der, &$pos) {
            $longueur = ord($der[$pos + 1]);
            $valeur = substr($der, $pos + 2, $longueur);
            $pos += 2 + $longueur;

            return str_pad(ltrim($valeur, "\0"), 32, "\0", STR_PAD_LEFT);
        };

        return $lire() . $lire();
    }

    private static function pem(string $der, string $type): string
    {
        return "-----BEGIN $type-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END $type-----\n";
    }

    public static function b64e(string $brut): string
    {
        return rtrim(strtr(base64_encode($brut), '+/', '-_'), '=');
    }

    public static function b64d(string $texte): string
    {
        return (string) base64_decode(strtr($texte, '-_', '+/') . str_repeat('=', (4 - strlen($texte) % 4) % 4));
    }
}
