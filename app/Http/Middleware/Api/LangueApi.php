<?php

namespace App\Http\Middleware\Api;

use App\Support\SchemaExiste;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Langue des réponses de l'API (messages de validation compris) : celle choisie par l'utilisateur,
 * sinon le français, quel que soit APP_LOCALE du serveur. Le groupe api n'a pas de session, donc
 * SetLocale (web) ne s'y applique pas.
 */
class LangueApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $langues = config('app.supported_locales', []);
        $langue = 'fr';

        $user = $request->user('sanctum');
        if ($user && SchemaExiste::colonne($user->getTable(), 'locale_preference')
            && $user->locale_preference && array_key_exists($user->locale_preference, $langues)) {
            $langue = $user->locale_preference;
        }

        App::setLocale($langue);

        return $next($request);
    }
}
