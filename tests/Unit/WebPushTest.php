<?php

namespace Tests\Unit;

use App\Services\Notifications\WebPush;
use PHPUnit\Framework\TestCase;

/**
 * Le message chiffré par KalanNet se déchiffre comme le ferait un navigateur (RFC 8291),
 * et la signature VAPID se vérifie avec la clé publique annoncée (RFC 8292).
 */
class WebPushTest extends TestCase
{
    public function test_un_navigateur_dechiffre_le_message(): void
    {
        [$publique, $privee] = WebPush::nouvellesCles();
        $webPush = new WebPush($publique, $privee, 'https://kalannet.com');

        // Le « navigateur » : sa paire de clés et son secret d'authentification.
        $ua = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $d = openssl_pkey_get_details($ua)['ec'];
        $uaPublique = "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
        $auth = random_bytes(16);

        $message = json_encode(['titre' => 'Absence', 'message' => 'Élève absent ce matin', 'lien' => 'https://kalannet.com/x']);
        $chiffrer = new \ReflectionMethod($webPush, 'chiffrer');
        $corps = $chiffrer->invoke($webPush, $message, $uaPublique, $auth);

        // Côté navigateur (RFC 8291, section 3.4).
        $sel = substr($corps, 0, 16);
        $this->assertSame(4096, unpack('N', substr($corps, 16, 4))[1]);
        $longueur = ord($corps[20]);
        $asPublique = substr($corps, 21, $longueur);
        $chiffre = substr($corps, 21 + $longueur);

        $asCle = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $asPublique), 64, "\n") . "-----END PUBLIC KEY-----\n");
        $secret = openssl_pkey_derive($asCle, $ua);
        $prkCle = hash_hmac('sha256', $secret, $auth, true);
        $ikm = hash_hmac('sha256', "WebPush: info\0" . $uaPublique . $asPublique . "\x01", $prkCle, true);
        $prk = hash_hmac('sha256', $ikm, $sel, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);
        $clair = openssl_decrypt(substr($chiffre, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($chiffre, -16));

        $this->assertNotFalse($clair, 'déchiffrement refusé');
        $this->assertSame($message . "\x02", $clair);
    }

    public function test_la_signature_vapid_se_verifie_avec_la_cle_publique(): void
    {
        [$publique, $privee] = WebPush::nouvellesCles();
        $webPush = new WebPush($publique, $privee, 'https://kalannet.com');
        $jwt = (new \ReflectionMethod($webPush, 'jeton'))->invoke($webPush, 'https://fcm.googleapis.com');
        [$entete, $charge, $signature] = explode('.', $jwt);

        $this->assertSame('https://fcm.googleapis.com', json_decode(WebPush::b64d($charge), true)['aud']);
        $brut = WebPush::b64d($signature);
        $this->assertSame(64, strlen($brut));

        // r||s → DER pour openssl_verify.
        $entier = function (string $v) {
            $v = ltrim($v, "\0");
            if ($v === '' || ord($v[0]) > 0x7f) {
                $v = "\0" . $v;
            }

            return "\x02" . chr(strlen($v)) . $v;
        };
        $sequence = $entier(substr($brut, 0, 32)) . $entier(substr($brut, 32));
        $der = "\x30" . chr(strlen($sequence)) . $sequence;
        $cle = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . WebPush::b64d($publique)), 64, "\n") . "-----END PUBLIC KEY-----\n");

        $this->assertSame(1, openssl_verify("$entete.$charge", $der, $cle, OPENSSL_ALGO_SHA256));
    }
}
