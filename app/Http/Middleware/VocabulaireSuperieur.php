<?php

namespace App\Http\Middleware;

use App\Support\Universite\Vocabulaire;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Établissement de l'enseignement supérieur : « étudiant » et « année universitaire » sur les pages et réponses JSON. */
class VocabulaireSuperieur
{
    public function handle(Request $request, Closure $next): Response
    {
        Vocabulaire::appliquerDesignation();
        $response = $next($request);
        if (!Vocabulaire::actif()) {
            return $response;
        }

        if ($response instanceof JsonResponse) {
            $response->setData(Vocabulaire::remplacerDonnees($response->getData(true)));
        } elseif (str_contains((string) $response->headers->get('Content-Type'), 'text/html') && is_string($contenu = $response->getContent())) {
            $response->setContent(Vocabulaire::remplacer($contenu));
        }

        return $response;
    }
}
