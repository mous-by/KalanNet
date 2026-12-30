<?php

use Illuminate\Http\Request;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX
        );

        // En-têtes de sécurité sur toutes les réponses (site, API, erreurs).
        $middleware->append(\App\Http\Middleware\EnTetesSecurite::class);

        $middleware->web(append: [
            // Doit passer avant SetLocale/EnsureSchoolSelected/EnsureActiveSubscription
            // (aucun intérêt à les évaluer si l'app est en maintenance), mais après
            // StartSession — sinon Auth::check() ne voit jamais l'utilisateur connecté
            // et le SupAdmin serait lui aussi bloqué, empêchant toute désactivation.
            \App\Http\Middleware\CheckMaintenanceMode::class,
            \App\Http\Middleware\SetLocale::class,
            // Accès d'assistance d'un SupAdmin : durée limitée, actions sensibles interdites.
            \App\Http\Middleware\ControleAssistance::class,
            // Mot de passe donné par un Admin : à remplacer avant tout le reste.
            \App\Http\Middleware\EnsurePasswordChanged::class,
            // DAE / DCAP : uniquement leur espace de supervision (lecture).
            \App\Http\Middleware\RestreindreSuperviseurs::class,
            \App\Http\Middleware\EnsureSchoolSelected::class,
            \App\Http\Middleware\EnsureActiveSubscription::class,
            \App\Http\Middleware\UpdateLastActivity::class,
            // Enseignement supérieur : « étudiant » et « année universitaire » au lieu d'« élève » et d'« année scolaire ».
            \App\Http\Middleware\VocabulaireSuperieur::class,
        ]);
        // API : messages en français (ou la langue choisie par l'utilisateur), pas la langue du serveur.
        $middleware->api(append: [
            \App\Http\Middleware\Api\LangueApi::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'abonnements/webhook/*',
        ]);
        $middleware->alias([
            'permission' => \App\Http\Middleware\EnsurePermission::class,
            'profil' => \App\Http\Middleware\EnsureProfilEcole::class,
        ]);
        // Sans ça, la priorité par défaut de Laravel fait passer 'auth' avant
        // CheckMaintenanceMode (peu importe l'ordre dans web()) : un visiteur
        // non connecté sur une route protégée était redirigé vers /login au
        // lieu de voir la page de maintenance.
        $middleware->prependToPriorityList(
            before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            prepend: \App\Http\Middleware\CheckMaintenanceMode::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
