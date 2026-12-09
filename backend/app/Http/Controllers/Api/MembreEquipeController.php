<?php

namespace App\Http\Controllers\Api;

use App\Enums\FonctionMembre;
use App\Http\Controllers\Controller;
use App\Http\Requests\MembreEquipeRequest;
use App\Http\Resources\MembreEquipeResource;
use App\Models\EquipeAccueil;
use App\Models\MembreEquipe;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Membres d'équipe (administration) : répertoire réutilisé pour les fiches des équipes, les modérateurs et les jurys.
 */
class MembreEquipeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', MembreEquipe::class);
        $request->validate([
            'fonction' => ['nullable', Rule::enum(FonctionMembre::class)],
            'par_page' => ['nullable', 'integer', 'in:20,50,100'],
        ]);

        $membres = self::requeteFiltree($request)
            ->with('equipeAccueil')
            ->withCount('passages')
            ->paginate($request->integer('par_page', 20))
            ->withQueryString();

        return MembreEquipeResource::collection($membres);
    }

    /**
     * Liste filtrée, partagée avec l'export : recherche, équipe (`sans` pour les personnes extérieures), fonction.
     *
     * @return Builder<MembreEquipe>
     */
    public static function requeteFiltree(Request $request): Builder
    {
        return MembreEquipe::query()
            ->when($request->string('recherche')->trim()->toString(), fn (Builder $q, string $terme) => $q->recherche($terme))
            ->when($request->input('equipe') === 'sans', fn (Builder $q) => $q->whereNull('equipe_accueil_id'))
            ->when($request->integer('equipe'), fn (Builder $q, int $equipe) => $q->where('equipe_accueil_id', $equipe))
            ->when($request->input('fonction'), fn (Builder $q, string $fonction) => $q->where('fonction', $fonction))
            ->orderBy('nom');
    }

    /**
     * Depuis la page des membres d'équipe (équipe au choix ou aucune), ou depuis la fiche d'une équipe.
     */
    public function store(MembreEquipeRequest $request, ?EquipeAccueil $equipe = null): JsonResponse
    {
        $membre = MembreEquipe::query()->create($request->validated());

        return (new MembreEquipeResource($membre->load('equipeAccueil')))->response()->setStatusCode(201);
    }

    public function update(MembreEquipeRequest $request, MembreEquipe $membre): MembreEquipeResource
    {
        $membre->update($request->validated());

        return new MembreEquipeResource($membre->load('equipeAccueil'));
    }

    /**
     * Refusé si la personne est programmée dans une séance : la retirer des passages d'abord.
     */
    public function destroy(MembreEquipe $membre): Response|JsonResponse
    {
        $this->authorize('delete', $membre);

        if ($membre->passages()->exists()) {
            return response()->json(['message' => $membre->nomAvecTitre().' est modérateur ou membre du jury dans une séance : retirez cette personne des passages avant de la supprimer.'], 409);
        }

        if ($membre->commissionsLecture()->exists()) {
            return response()->json(['message' => $membre->nomAvecTitre().' est membre d\'une commission de lecture : retirez cette personne de la commission avant de la supprimer.'], 409);
        }

        $membre->delete();

        return response()->noContent();
    }
}
