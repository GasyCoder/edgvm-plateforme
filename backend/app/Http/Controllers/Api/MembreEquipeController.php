<?php

namespace App\Http\Controllers\Api;

use App\Actions\ChangerEquipeMembres;
use App\Enums\FonctionMembre;
use App\Http\Controllers\Controller;
use App\Http\Requests\LotMembresEquipeRequest;
use App\Http\Requests\MembreEquipeRequest;
use App\Http\Resources\MembreEquipeResource;
use App\Models\EquipeAccueil;
use App\Models\MembreEquipe;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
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

        return MembreEquipeResource::collection($membres)->additional(['compteurs' => [...self::compteurs(), 'onglets' => self::onglets($request)]]);
    }

    /**
     * Compteurs de tout le répertoire, quels que soient les filtres : total, chaque équipe (même vide, EAD 2 avant EAD 10),
     * personnes extérieures et personnes sans adresse e-mail.
     *
     * @return array{total: int, sans_equipe: int, sans_email: int, equipes: array<int, array{id: int, sigle: string, nombre: int}>}
     */
    private static function compteurs(): array
    {
        $parEquipe = MembreEquipe::query()->selectRaw('equipe_accueil_id, COUNT(*) as nombre')->groupBy('equipe_accueil_id')
            ->pluck('nombre', 'equipe_accueil_id');

        return [
            'total' => (int) $parEquipe->sum(),
            'sans_equipe' => (int) MembreEquipe::query()->whereNull('equipe_accueil_id')->count(),
            'sans_email' => (int) MembreEquipe::query()->sansEmail()->count(),
            'equipes' => EquipeAccueil::query()->get(['id', 'sigle'])
                ->sortBy('sigle', SORT_NATURAL)->values()
                ->map(fn (EquipeAccueil $equipe): array => ['id' => $equipe->id, 'sigle' => $equipe->sigle, 'nombre' => (int) $parEquipe->get($equipe->id, 0)])
                ->all(),
        ];
    }

    /**
     * Compteurs des onglets de la liste : chaque fonction et les personnes sans e-mail, dans l'équipe et la recherche
     * choisies (l'onglet ouvert ne change pas les nombres des autres).
     *
     * @return array{tous: int, responsable: int, encadrant: int, membre: int, sans_email: int}
     */
    private static function onglets(Request $request): array
    {
        $base = self::requeteFiltree(new Request($request->only(['recherche', 'equipe'])))->reorder();
        $parFonction = (clone $base)->selectRaw('fonction, COUNT(*) as nombre')->groupBy('fonction')->pluck('nombre', 'fonction');

        return [
            'tous' => (int) $parFonction->sum(),
            ...collect(FonctionMembre::cases())->mapWithKeys(fn (FonctionMembre $f): array => [$f->value => (int) $parFonction->get($f->value, 0)])->all(),
            'sans_email' => (int) (clone $base)->sansEmail()->count(),
        ];
    }

    /**
     * Liste filtrée, partagée avec l'export : recherche, équipe (`sans` pour les personnes extérieures), fonction,
     * ou les personnes cochées (`ids`).
     *
     * @return Builder<MembreEquipe>
     */
    public static function requeteFiltree(Request $request): Builder
    {
        return MembreEquipe::query()
            ->when($request->string('recherche')->trim()->toString(), fn (Builder $q, string $terme) => $q->recherche($terme))
            ->when($request->array('ids'), fn (Builder $q, array $ids) => $q->whereIn('id', $ids))
            ->when($request->input('equipe') === 'sans', fn (Builder $q) => $q->whereNull('equipe_accueil_id'))
            ->when($request->integer('equipe'), fn (Builder $q, int $equipe) => $q->where('equipe_accueil_id', $equipe))
            ->when($request->input('fonction'), fn (Builder $q, string $fonction) => $q->where('fonction', $fonction))
            ->when($request->input('email') === 'sans', fn (Builder $q) => $q->sansEmail())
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

        if ($membre->comitesSuivi()->exists()) {
            return response()->json(['message' => $membre->nomAvecTitre().' est dans le comité de suivi d\'un doctorant : retirez cette personne du comité avant de la supprimer.'], 409);
        }

        $membre->delete();

        return response()->noContent();
    }

    /**
     * Même équipe, fonction ou grade pour les personnes cochées ; ce qui n'est pas envoyé ne change pas.
     */
    public function modifierLot(LotMembresEquipeRequest $request): JsonResponse
    {
        $membres = $request->selection()->get();
        $modifications = $request->modifications();
        DB::transaction(fn () => $membres->each(function (MembreEquipe $membre) use ($modifications): void {
            if (array_key_exists('equipe_accueil_id', $modifications)) {
                $membre->changerEquipe($modifications['equipe_accueil_id'] === null ? null : (int) $modifications['equipe_accueil_id']);
            }
            $membre->update($modifications);
        }));
        $nombre = $membres->count();

        return response()->json([
            'modifies' => $nombre,
            'message' => $nombre > 1 ? "{$nombre} membres d'équipe modifiés." : "{$nombre} membre d'équipe modifié.",
        ]);
    }

    /**
     * Place une ou plusieurs personnes dans une autre équipe d'accueil, ou hors de toute équipe.
     */
    public function changerEquipe(LotMembresEquipeRequest $request, ChangerEquipeMembres $changer): JsonResponse
    {
        $id = $request->validated('equipe_accueil_id');
        $equipe = $id === null ? null : EquipeAccueil::query()->findOrFail($id);
        $resultat = $changer($request->selection()->get(), $equipe);
        $nombre = $resultat['deplaces'];
        $personnes = $nombre > 1 ? "{$nombre} personnes" : "{$nombre} personne";

        return response()->json([...$resultat, 'message' => match (true) {
            $nombre === 0 => 'Aucun changement : '.($equipe ? "déjà dans {$equipe->sigle}." : 'déjà sans équipe.'),
            $equipe === null => "{$personnes} sans équipe d'accueil (extérieure".($nombre > 1 ? 's' : '').').',
            default => $personnes.($nombre > 1 ? ' placées' : ' placée')." dans {$equipe->sigle}.".($resultat['deja'] ? " {$resultat['deja']} y ".($resultat['deja'] > 1 ? 'étaient' : 'était').' déjà.' : ''),
        }]);
    }

    /**
     * Supprime les personnes cochées, sauf celles d'une séance, d'une commission de lecture ou d'un comité de suivi : elles sont gardées et nommées.
     */
    public function supprimerLot(LotMembresEquipeRequest $request): JsonResponse
    {
        [$gardes, $libres] = $request->selection()->withExists(['passages', 'commissionsLecture', 'comitesSuivi'])->get()
            ->partition(fn (MembreEquipe $membre): bool => $membre->passages_exists || $membre->commissions_lecture_exists || $membre->comites_suivi_exists);
        DB::transaction(fn () => $libres->each->delete());

        $nombre = $libres->count();
        $noms = $gardes->map(fn (MembreEquipe $membre) => $membre->nomAvecTitre())->values();
        $messages = array_filter([
            $nombre > 0 ? ($nombre > 1 ? "{$nombre} membres d'équipe supprimés." : "1 membre d'équipe supprimé.") : null,
            $noms->isNotEmpty() ? ($noms->count() > 1 ? 'Gardés' : 'Gardé').', dans une séance, une commission de lecture ou un comité de suivi : '.$noms->implode(', ').'.' : null,
        ]);

        return response()->json([
            'supprimes' => $nombre,
            'gardes' => $noms,
            'message' => implode(' ', $messages) ?: 'Ces personnes ont déjà été supprimées.',
        ], $nombre === 0 && $noms->isNotEmpty() ? 409 : 200);
    }
}
