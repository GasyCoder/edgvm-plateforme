<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\JournaliserRefus;
use App\Http\Requests\LotRequest;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Plusieurs lectures de l'interface en un seul appel : Laravel ne démarre qu'une fois, et la liaison ne fait qu'un aller-retour.
 * Chaque adresse passe par sa propre route (connexion, limite de débit, maintenance, policy) : un lot n'ouvre aucun droit.
 */
class LotController extends Controller
{
    public function __construct(private readonly Application $application, private readonly Router $router) {}

    /**
     * Réponses dans l'ordre demandé : `{ data: [{ statut, corps }] }`, `corps` vide quand la lecture est refusée.
     */
    public function __invoke(LotRequest $request): JsonResponse
    {
        $origine = $this->application->make('request');

        try {
            $reponses = array_map(fn (string $adresse): string => $this->lire($adresse, $origine), $request->adresses());
        } finally {
            $this->installer($origine);
        }

        return JsonResponse::fromJsonString('{"data":['.implode(',', $reponses).']}');
    }

    private function lire(string $adresse, Request $origine): string
    {
        $lecture = Request::create($origine->getSchemeAndHttpHost().$adresse, 'GET', server: [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_USER_AGENT' => (string) $origine->userAgent(),
            'REMOTE_ADDR' => (string) $origine->ip(),
        ]);
        if ($origine->hasSession()) {
            $lecture->setLaravelSession($origine->session());
        }
        $this->installer($lecture);

        /* Refus noté dans le journal de sécurité comme pour un appel seul */
        $reponse = (new JournaliserRefus)->handle($lecture, $this->repondre(...));
        $corps = $reponse->getStatusCode() === 200 && $reponse instanceof JsonResponse ? (string) $reponse->getContent() : 'null';

        return '{"statut":'.$reponse->getStatusCode().',"corps":'.$corps.'}';
    }

    private function repondre(Request $lecture): Response
    {
        try {
            return $this->router->dispatch($lecture);
        } catch (HttpExceptionInterface $exception) {
            return new JsonResponse(null, $exception->getStatusCode());
        }
    }

    /** La requête en cours, pour tout ce qui la lit (formulaires, adresses, pagination, compte connecté) */
    private function installer(Request $requete): void
    {
        $this->application->instance('request', $requete);
        Facade::clearResolvedInstance('request');
    }
}
