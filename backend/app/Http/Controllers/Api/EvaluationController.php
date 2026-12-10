<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EvaluationResource;
use App\Models\ProcesVerbal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Évaluations saisies (PV) : suivi par la scolarité et envoi du résultat aux doctorants.
 * Onglets : à notifier (jamais envoyé ou modifié depuis), notifiés, suites en attente.
 */
class EvaluationController extends Controller
{
    public const ONGLETS = ['a_notifier', 'notifies', 'suites'];

    public function index(Request $request): JsonResponse
    {
        $this->authorize('create', ProcesVerbal::class);
        $onglet = in_array($request->string('onglet')->toString(), self::ONGLETS, true) ? $request->string('onglet')->toString() : 'a_notifier';

        $filtree = $this->requeteFiltree($request);
        $page = (clone $filtree)
            ->tap(fn (Builder $q) => match ($onglet) {
                'notifies' => $q->notifies(),
                'suites' => $q->avecSuites(),
                default => $q->aNotifier(),
            })
            ->with(['doctorant.equipeAccueil', 'doctorant.inscriptions.anneeUniversitaire', 'passage.seance'])
            ->orderByDesc('evalue_le')
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('par_page', 20), 5), 100))
            ->withQueryString();

        return EvaluationResource::collection($page)->additional(['compteurs' => [
            'a_notifier' => (clone $filtree)->aNotifier()->count(),
            'notifies' => (clone $filtree)->notifies()->count(),
            'suites' => (clone $filtree)->avecSuites()->count(),
        ]])->response();
    }

    /**
     * Filtres communs aux trois onglets : recherche (nom, prénoms, matricule), équipe, niveau, avis du comité, admis.
     *
     * @return Builder<ProcesVerbal>
     */
    private function requeteFiltree(Request $request): Builder
    {
        $terme = trim($request->string('recherche')->toString());

        return ProcesVerbal::query()
            ->when($terme !== '', fn (Builder $q) => $q->whereHas('doctorant', fn (Builder $d) => $d->where(fn (Builder $w) => $w
                ->where('nom', 'like', "%{$terme}%")->orWhere('prenoms', 'like', "%{$terme}%")->orWhere('matricule', 'like', "%{$terme}%"))))
            ->when($request->filled('equipe'), fn (Builder $q) => $q->whereHas('doctorant', fn (Builder $d) => $d->where('equipe_accueil_id', $request->integer('equipe'))))
            ->when(in_array($request->string('niveau')->toString(), ['D1', 'D2', 'D3'], true), fn (Builder $q) => $q->where('niveau', $request->string('niveau')->toString()))
            ->when($request->filled('avis'), fn (Builder $q) => $q->where('avis_comite', $request->string('avis')->toString()))
            ->when($request->string('admis')->toString() === 'oui', fn (Builder $q) => $q->where('admis', true))
            ->when($request->string('admis')->toString() === 'non', fn (Builder $q) => $q->where('admis', false))
            ->when($request->string('admis')->toString() === 'aucun', fn (Builder $q) => $q->whereNull('admis'));
    }
}
