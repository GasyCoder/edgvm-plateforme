<?php

namespace App\Http\Controllers\Api;

use App\Actions\FusionnerDoctorants;
use App\Actions\TraiterAnomalie;
use App\Enums\StatutAnomalie;
use App\Enums\TypeAnomalie;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChoisirAnomalieRequest;
use App\Http\Requests\FusionnerAnomalieRequest;
use App\Http\Requests\IgnorerAnomalieRequest;
use App\Http\Resources\AnomalieResource;
use App\Http\Resources\DoctorantResource;
use App\Models\Anomalie;
use App\Models\Doctorant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Anomalies des dossiers (scolarité) : liste, compteur du menu, réparation, choix guidé et mise de côté.
 */
class AnomalieController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('gerer', Anomalie::class);
        $request->validate([
            'statut' => ['nullable', Rule::in(['tous', ...array_column(StatutAnomalie::cases(), 'value')])],
            'type' => ['nullable', Rule::enum(TypeAnomalie::class)],
            'recherche' => ['nullable', 'string', 'max:100'],
            'doctorant' => ['nullable', 'string', 'max:64'],
        ]);

        $statut = $request->input('statut', StatutAnomalie::ATraiter->value);
        $terme = trim((string) $request->input('recherche'));

        $anomalies = Anomalie::query()
            ->with(['doctorant', 'doctorantLie', 'traiteePar'])
            ->when($statut !== 'tous', fn (Builder $requete) => $requete->where('statut', $statut))
            ->when($request->filled('type'), fn (Builder $requete) => $requete->where('type', $request->input('type')))
            ->when($request->filled('doctorant'), fn (Builder $requete) => $requete->where(fn (Builder $sous) => $sous
                ->whereHas('doctorant', fn (Builder $doctorant) => $doctorant->where('uuid', $request->input('doctorant')))
                ->orWhereHas('doctorantLie', fn (Builder $doctorant) => $doctorant->where('uuid', $request->input('doctorant')))))
            ->when($terme !== '', fn (Builder $requete) => $requete->where(fn (Builder $sous) => $sous
                ->whereHas('doctorant', fn (Builder $doctorant) => $doctorant->recherche($terme))
                ->orWhereRaw('LOWER(CAST(details AS CHAR)) LIKE ?', ['%'.mb_strtolower($terme).'%'])))
            ->latest('detectee_le')
            ->latest('id')
            ->paginate(min(max($request->integer('par_page', 25), 5), 100))
            ->withQueryString();

        return AnomalieResource::collection($anomalies);
    }

    /**
     * Pastille du menu : anomalies à traiter, dont celles réparables d'un clic.
     */
    public function compte(): JsonResponse
    {
        $this->authorize('gerer', Anomalie::class);

        return response()->json(['data' => [
            'a_traiter' => Anomalie::query()->aTraiter()->count(),
            'automatiques' => Anomalie::query()->aTraiter()->whereIn('type', TypeAnomalie::automatiques())->count(),
        ]]);
    }

    public function reparer(Request $request, Anomalie $anomalie, TraiterAnomalie $traiter): AnomalieResource
    {
        $this->authorize('gerer', Anomalie::class);

        return new AnomalieResource($traiter->reparer($anomalie, $request->user())->load(['doctorant', 'doctorantLie', 'traiteePar']));
    }

    public function reparerTout(Request $request, TraiterAnomalie $traiter): JsonResponse
    {
        $this->authorize('gerer', Anomalie::class);

        return response()->json(['data' => ['reparees' => $traiter->reparerTout($request->user())]]);
    }

    public function choisir(ChoisirAnomalieRequest $request, Anomalie $anomalie, TraiterAnomalie $traiter): AnomalieResource
    {
        return new AnomalieResource($traiter->choisir($anomalie, $request->string('valeur')->toString(), $request->user())->load(['doctorant', 'doctorantLie', 'traiteePar']));
    }

    public function ignorer(IgnorerAnomalieRequest $request, Anomalie $anomalie, TraiterAnomalie $traiter): AnomalieResource
    {
        return new AnomalieResource($traiter->ignorer($anomalie, $request->string('motif')->toString(), $request->user())->load(['doctorant', 'doctorantLie', 'traiteePar']));
    }

    /**
     * Comparaison des deux dossiers d'un doublon : champs qui diffèrent, dossiers qui peuvent être gardés, refus éventuel.
     */
    public function fusion(Anomalie $anomalie, FusionnerDoctorants $fusionner): JsonResponse
    {
        $this->authorize('gerer', Anomalie::class);
        [$a, $b] = $this->paire($anomalie);

        return response()->json(['data' => [
            'a' => ['uuid' => $a->uuid, 'libelle' => $a->nomComplet(), 'matricule' => $a->matricule],
            'b' => ['uuid' => $b->uuid, 'libelle' => $b->nomComplet(), 'matricule' => $b->matricule],
            ...$fusionner->comparer($a, $b),
        ]]);
    }

    public function fusionner(FusionnerAnomalieRequest $request, Anomalie $anomalie, FusionnerDoctorants $fusionner): DoctorantResource
    {
        [$a, $b] = $this->paire($anomalie);
        $garde = collect([$a, $b])->firstWhere('uuid', $request->input('garder'));

        if (! $garde) {
            throw ValidationException::withMessages(['garder' => 'Choisissez un des deux dossiers.']);
        }

        $absorbe = $garde->is($a) ? $b : $a;
        $doctorant = $fusionner($garde, $absorbe, $request->input('choix', []), $request->user(), $anomalie);

        return new DoctorantResource($doctorant->load(['user', 'equipeAccueil']));
    }

    /**
     * @return array{0: Doctorant, 1: Doctorant}
     */
    private function paire(Anomalie $anomalie): array
    {
        if ($anomalie->type !== TypeAnomalie::DoublonProbable || $anomalie->statut !== StatutAnomalie::ATraiter || ! $anomalie->doctorant || ! $anomalie->doctorantLie) {
            throw ValidationException::withMessages(['anomalie' => 'Seul un doublon à traiter peut être fusionné.']);
        }

        return [$anomalie->doctorant, $anomalie->doctorantLie];
    }
}
