<?php

namespace App\Http\Controllers\ApiPublique;

use App\Enums\StatutDoctorant;
use App\Http\Controllers\Controller;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Support\DirecteurThese;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Annuaire des doctorants pour le site vitrine : doctorants actifs qui ont accepté d'y figurer.
 * Jamais publiés : matricule, contacts, date de naissance, paiements, dérogation, bourse, actes.
 */
class DoctorantController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $terme = $request->string('recherche')->trim()->toString();
        $niveau = $request->string('niveau')->upper()->toString();

        $page = Doctorant::query()
            ->where('statut', StatutDoctorant::Actif->value)
            ->where('visible_annuaire', true)
            ->with(['equipeAccueil', 'inscriptionCourante', 'derniereInscription', 'inscriptions.anneeUniversitaire'])
            ->when($terme !== '', fn (Builder $q) => $q->where(fn (Builder $s) => $s
                ->where('nom', 'like', "%{$terme}%")
                ->orWhere('prenoms', 'like', "%{$terme}%")
                ->orWhere('sujet_these', 'like', "%{$terme}%")))
            ->when($request->filled('equipe'), fn (Builder $q) => $q->whereHas('equipeAccueil', fn (Builder $e) => $e->where('sigle', $request->string('equipe')->trim()->toString())))
            ->when(in_array($niveau, ['D1', 'D2', 'D3'], true), fn (Builder $q) => $q->where(fn (Builder $n) => $n->niveauCourant($niveau)
                /* Une dérogation compte comme D3 : elle n'est jamais signalée au public */
                ->when($niveau === 'D3', fn (Builder $d) => $d->orWhere(fn (Builder $derogation) => $derogation->niveauCourant('derogation')))))
            ->orderBy('nom')
            ->orderBy('prenoms')
            ->paginate(min(max($request->integer('par_page', 20), 1), 50));

        $membres = MembreEquipe::query()->orderBy('id')->get();

        return response()->json([
            'data' => collect($page->items())->map(fn (Doctorant $doctorant) => $this->format($doctorant, $membres))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * @param  Collection<int, MembreEquipe>  $membres  répertoire, pour écrire les directeurs sous leur nom et leur grade officiels
     * @return array<string, mixed>
     */
    private function format(Doctorant $doctorant, Collection $membres): array
    {
        return [
            'id' => $doctorant->uuid,
            'nom' => $doctorant->nomComplet(),
            'niveau' => $doctorant->inscriptionConnue()?->niveau->value,
            'annee_inscription' => $doctorant->premiereRentree(),
            'sujet' => $doctorant->sujet_these,
            'equipe' => $doctorant->equipeAccueil ? ['sigle' => $doctorant->equipeAccueil->sigle, 'nom' => $doctorant->equipeAccueil->nom] : null,
            'directeur' => DirecteurThese::publier($doctorant->directeur_these, $membres),
            'co_directeur' => DirecteurThese::publier($doctorant->co_directeur, $membres),
            'these_id' => filled($doctorant->sujet_these) ? $doctorant->uuid : null,
            'photo_url' => null,
        ];
    }
}
