<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Adresse IP du client qu'un attaquant ne peut pas choisir, pour les limites anti-force brute.
 *
 * L'application fait confiance aux en-têtes X-Forwarded-* (nécessaire derrière le proxy de l'hébergeur pour le HTTPS),
 * donc $request->ip() reprend la première adresse de X-Forwarded-For, que le client écrit lui-même. Ici : en
 * connexion directe, l'adresse réelle de la connexion ; derrière un proxy interne (adresse privée), la dernière adresse
 * de X-Forwarded-For, ajoutée par ce proxy.
 */
final class IpFiable
{
    public static function de(Request $request): string
    {
        $distante = (string) $request->server('REMOTE_ADDR', '');
        if ($distante === '' || filter_var($distante, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
            return $distante;
        }

        $chaine = array_values(array_filter(array_map('trim', explode(',', (string) $request->server('HTTP_X_FORWARDED_FOR', '')))));
        $derniere = end($chaine);

        return $derniere !== false && filter_var($derniere, FILTER_VALIDATE_IP) !== false ? $derniere : $distante;
    }
}
