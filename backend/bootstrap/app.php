<?php

use App\Http\Middleware\AncienneAdresse;
use App\Http\Middleware\AutoriserLienTelechargement;
use App\Http\Middleware\CompresserReponse;
use App\Http\Middleware\EnTetesSecurite;
use App\Http\Middleware\IpVisiteurCloudflare;
use App\Http\Middleware\JournaliserRefus;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // L'interface Nuxt s'authentifie par cookie de session (Sanctum SPA).
        $middleware->statefulApi();
        // Ancien domaine : les pages renvoient vers la nouvelle adresse.
        $middleware->prepend(AncienneAdresse::class);
        // Réponses de l'API compressées, une fois tout le reste terminé.
        $middleware->prepend(CompresserReponse::class);
        // Avant tout le reste : limites de débit et journaux doivent voir l'adresse du visiteur, et non celle de Cloudflare.
        $middleware->prepend(IpVisiteurCloudflare::class);
        // En-têtes de sécurité sur toutes les réponses ; accès refusés et limites atteintes notés dans le journal de sécurité.
        $middleware->append([EnTetesSecurite::class, JournaliserRefus::class]);
        // Un lien de téléchargement ouvert sans session renvoie vers la page de connexion de l'interface.
        $middleware->redirectGuestsTo(fn () => '/connexion');
        // Lien signé de l'application mobile : lu avant la vérification de connexion.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: AutoriserLienTelechargement::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            $minutes = (int) ceil((int) ($exception->getHeaders()['Retry-After'] ?? 60) / 60);

            return $request->is('api/*') || $request->expectsJson() ? response()->json([
                'message' => $minutes > 1 ? "Trop de tentatives. Réessayez dans {$minutes} minutes." : 'Trop de tentatives. Patientez une minute.',
            ], 429, $exception->getHeaders()) : null;
        });
    })->create();
