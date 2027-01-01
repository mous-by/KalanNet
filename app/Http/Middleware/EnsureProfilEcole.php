<?php

namespace App\Http\Middleware;

use App\Support\ProfilEcole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verrou des routes selon le profil de l'école (voir ProfilEcole) : cacher un menu ne suffit pas, une adresse
 * tapée à la main ou un appel de l'application est refusé de la même façon.
 */
class EnsureProfilEcole
{
    public function handle(Request $request, Closure $next, string $fonction): Response
    {
        if (!ProfilEcole::exclut($fonction, $request->user())) {
            return $next($request);
        }

        $motif = $fonction === ProfilEcole::TENUES ? 'elle est réservée aux établissements privés' : ProfilEcole::motif($request->user());
        $message = (ProfilEcole::LIBELLES[$fonction] ?? 'Cette fonction').' : non disponible, '.$motif.'.';
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message, 'code' => 'fonction_sans_objet'], 403);
        }

        return redirect()->route('dashboard')->withErrors(['profil' => $message]);
    }
}
