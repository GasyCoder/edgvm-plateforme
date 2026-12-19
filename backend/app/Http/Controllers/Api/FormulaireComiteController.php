<?php

namespace App\Http\Controllers\Api;

use App\Enums\TypeFormulaireComite;
use App\Http\Controllers\Controller;
use App\Http\Resources\PersonnaliteComiteResource;
use App\Models\Doctorant;
use App\Models\DocumentEcole;
use App\Models\Reglage;
use App\Support\FichierWord;
use App\Support\FormulaireComite;
use App\Support\JournalSecurite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Formulaires du comité de suivi de thèse remplis avec les dossiers (menu Documents), en PDF ou en Word. L'administration les imprime tous, ou vierges ;
 * un doctorant n'ouvre que le sien, si l'École le propose.
 */
class FormulaireComiteController extends Controller
{
    /** Doctorants actifs et le formulaire qu'ils doivent remplir ; compteurs par formulaire. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('create', DocumentEcole::class);
        $filtres = $request->validate(self::reglesFiltres());

        $page = $this->doctorants($filtres)->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(function (Doctorant $doctorant): array {
                $formulaire = FormulaireComite::de($doctorant);

                return [
                    'id' => $doctorant->uuid,
                    'nom_complet' => $doctorant->nomComplet(),
                    'matricule' => $doctorant->matricule,
                    'equipe' => $doctorant->equipeAccueil?->sigle,
                    'niveau' => $doctorant->niveauConnu(),
                    'formulaire' => $formulaire?->type()->court(),
                    'manques' => $formulaire?->manques() ?? [],
                    'comite_suivi' => PersonnaliteComiteResource::collection($doctorant->comiteSuivi),
                    'url' => "/telechargements/doctorants/{$doctorant->uuid}/formulaire-comite.pdf",
                ];
            }),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
            'compteurs' => collect(['tous' => null, ...array_column(TypeFormulaireComite::cases(), 'value', 'value')])
                ->map(fn (?string $type): int => $this->doctorants([...$filtres, 'type' => $type])->count()),
            'lot_max' => FormulaireComite::LOT_MAX,
            'reglages' => ['visible' => FormulaireComite::propose()],
        ]);
    }

    /** Formulaire proposé ou non aux doctorants. */
    public function regler(Request $request): JsonResponse
    {
        $this->authorize('create', DocumentEcole::class);
        $visible = (bool) $request->validate(['visible' => ['required', 'boolean']])['visible'];
        Reglage::definir('comite_suivi.visible', $visible ? '1' : '0');
        JournalSecurite::noter('comite_suivi.regle', ['visible' => $visible]);

        return response()->json(['data' => ['visible' => FormulaireComite::propose()]]);
    }

    /** L'administration, ou le doctorant lui-même si l'École propose le formulaire. */
    public function un(Request $request, Doctorant $doctorant, string $format): Response|StreamedResponse
    {
        $this->authorize('viewDonneesPersonnelles', $doctorant);
        abort_unless($request->user()->estSuperAdmin() || FormulaireComite::propose(), 403);
        $formulaire = FormulaireComite::de($doctorant);
        abort_if($formulaire === null, 404, 'Aucune inscription connue pour ce dossier.');

        return $this->document(collect([$formulaire]), $formulaire->nomFichier($format), $format);
    }

    /** Formulaires cochés (`ids[]`) ou toute la liste filtrée (`tous=1`, par parties de `LOT_MAX` : `partie=2`), dans un seul document. */
    public function lot(Request $request, string $format): Response|StreamedResponse
    {
        $this->authorize('create', DocumentEcole::class);
        $filtres = $request->validate([
            ...self::reglesFiltres(),
            'tous' => ['boolean'],
            'partie' => ['integer', 'min:1'],
            'ids' => ['required_without:tous', 'array', 'min:1', 'max:'.FormulaireComite::LOT_MAX],
            'ids.*' => ['string'],
        ], ['ids.required_without' => 'Choisissez au moins un doctorant.']);

        $formulaires = ($request->boolean('tous') ? $this->doctorants($filtres) : $this->doctorants([])->whereIn('uuid', $filtres['ids'] ?? []))
            ->forPage($request->boolean('tous') ? $request->integer('partie', 1) : 1, FormulaireComite::LOT_MAX)->get()
            ->map(fn (Doctorant $doctorant): ?FormulaireComite => FormulaireComite::de($doctorant))->filter()->values();
        abort_if($formulaires->isEmpty(), 404, 'Aucun formulaire à imprimer.');

        return $this->document($formulaires, 'formulaires-comite-'.now()->format('Y-m-d').'.'.$format, $format);
    }

    /** Formulaire sans nom, à remplir entièrement à la main : administration seulement. */
    public function vierge(TypeFormulaireComite $type, string $format): Response|StreamedResponse
    {
        $this->authorize('create', DocumentEcole::class);
        $formulaire = FormulaireComite::vierge($type);

        return $this->document(collect([$formulaire]), $formulaire->nomFichier($format), $format);
    }

    /**
     * @param  array{type?: ?string, recherche?: ?string}  $filtres
     * @return Builder<Doctorant>
     */
    private function doctorants(array $filtres): Builder
    {
        return Doctorant::query()->with(FormulaireComite::RELATIONS)
            ->tap(fn (Builder $q) => FormulaireComite::filtrer($q, TypeFormulaireComite::tryFrom((string) ($filtres['type'] ?? ''))))
            ->recherche($filtres['recherche'] ?? null)
            ->orderBy('nom')->orderBy('prenoms')->orderBy('id');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private static function reglesFiltres(): array
    {
        return ['type' => ['nullable', Rule::enum(TypeFormulaireComite::class)], 'recherche' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']];
    }

    /**
     * @param  Collection<int, FormulaireComite>  $formulaires
     */
    private function document(Collection $formulaires, string $nom, string $format): Response|StreamedResponse
    {
        if ($format === 'docx') {
            return FichierWord::envoyer(FormulaireComite::word($formulaires), $nom);
        }

        return response(FormulaireComite::pdf($formulaires), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nom.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
