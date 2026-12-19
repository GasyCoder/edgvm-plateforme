<?php

namespace App\Http\Controllers\Api;

use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReglagesFicheInscriptionRequest;
use App\Models\Doctorant;
use App\Models\DocumentEcole;
use App\Models\Reglage;
use App\Support\FicheInscription;
use App\Support\FichierWord;
use App\Support\JournalSecurite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fiches d'inscription remplies avec les dossiers (menu Documents), en PDF ou en Word. L'administration les imprime toutes, ou vierges ;
 * un doctorant n'ouvre que la sienne, au niveau de son inscription annoncée. En première année, elle est vierge : les nouveaux ne sont pas dans la liste.
 */
class FicheInscriptionController extends Controller
{
    /** Niveaux dont la fiche se remplit avec le dossier */
    private const NIVEAUX = ['D2', 'D3', 'derogation'];

    private const RELATIONS = ['user', 'equipeAccueil', 'derniereInscription.anneeUniversitaire'];

    /**
     * Doctorants réinscrits cette année (résultat annoncé), avec ce qui manque à leur fiche ; compteurs par niveau et contenu de la fiche.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('create', DocumentEcole::class);
        $filtres = $request->validate(self::reglesFiltres());

        $page = $this->inscrits($filtres)->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(function (Doctorant $doctorant): array {
                $fiche = FicheInscription::de($doctorant);

                return [
                    'id' => $doctorant->uuid,
                    'nom_complet' => $doctorant->nomComplet(),
                    'matricule' => $doctorant->matricule,
                    'equipe' => $doctorant->equipeAccueil?->sigle,
                    'niveau' => $doctorant->derniereInscription?->niveauAffiche(),
                    'manques' => $fiche?->manques() ?? [],
                    'url' => "/telechargements/doctorants/{$doctorant->uuid}/fiche-inscription.pdf",
                ];
            }),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
            'compteurs' => collect(['tous' => null, ...array_combine(self::NIVEAUX, self::NIVEAUX)])
                ->map(fn (?string $niveau): int => $this->inscrits([...$filtres, 'niveau' => $niveau])->count()),
            'lot_max' => FicheInscription::LOT_MAX,
            'reglages' => self::reglages(),
        ]);
    }

    public function regler(ReglagesFicheInscriptionRequest $request): JsonResponse
    {
        foreach ($request->valeurs() as $cle => $valeur) {
            Reglage::definir("fiche_inscription.{$cle}", $valeur);
        }
        JournalSecurite::noter('fiche_inscription.reglee', ['champs' => array_keys($request->valeurs())]);

        return response()->json(['data' => self::reglages()]);
    }

    /** L'administration, ou le doctorant lui-même si l'École propose la fiche. */
    public function une(Request $request, Doctorant $doctorant, string $format): Response|StreamedResponse
    {
        $this->authorize('viewDonneesPersonnelles', $doctorant);
        abort_unless($request->user()->estSuperAdmin() || FicheInscription::proposee(), 403);
        $fiche = FicheInscription::de($doctorant);
        abort_if($fiche === null, 404, "Aucune inscription n'est ouverte pour ce dossier.");

        return $this->document(collect([$fiche]), $fiche->nomFichier($format), $format, $request->boolean('telecharger'));
    }

    /** Fiches cochées (`ids[]`) ou toute la liste filtrée (`tous=1`, par parties de `LOT_MAX` : `partie=2`), dans un seul document. */
    public function lot(Request $request, string $format): Response|StreamedResponse
    {
        $this->authorize('create', DocumentEcole::class);
        $filtres = $request->validate([
            ...self::reglesFiltres(),
            'tous' => ['boolean'],
            'partie' => ['integer', 'min:1'],
            'ids' => ['required_without:tous', 'array', 'min:1', 'max:'.FicheInscription::LOT_MAX],
            'ids.*' => ['string'],
        ], ['ids.required_without' => 'Choisissez au moins un doctorant.']);

        $fiches = ($request->boolean('tous') ? $this->inscrits($filtres) : $this->inscrits([])->whereIn('uuid', $filtres['ids'] ?? []))
            ->forPage($request->boolean('tous') ? $request->integer('partie', 1) : 1, FicheInscription::LOT_MAX)->get()
            ->map(fn (Doctorant $doctorant): ?FicheInscription => FicheInscription::de($doctorant))->filter()->values();
        abort_if($fiches->isEmpty(), 404, "Aucune fiche d'inscription à imprimer.");

        return $this->document($fiches, 'fiches-inscription-'.now()->format('Y-m-d').'.'.$format, $format);
    }

    /** Fiche sans nom, à remplir entièrement à la main : administration seulement. */
    public function vierge(string $niveau, string $format): Response|StreamedResponse
    {
        $this->authorize('create', DocumentEcole::class);
        $fiche = FicheInscription::vierge($niveau);

        return $this->document(collect([$fiche]), $fiche->nomFichier($format), $format);
    }

    /**
     * @param  array{niveau?: ?string, recherche?: ?string}  $filtres
     * @return Builder<Doctorant>
     */
    private function inscrits(array $filtres): Builder
    {
        return Doctorant::query()->with(self::RELATIONS)
            ->where('statut', StatutDoctorant::Actif->value)
            ->parcours('nouveau')
            ->niveauCourant($filtres['niveau'] ?? null)
            ->whereDoesntHave('inscriptionCourante', fn (Builder $q) => $q->where('niveau', NiveauDoctorat::D1->value)->where('statut', '!=', StatutInscription::Annulee->value))
            ->recherche($filtres['recherche'] ?? null)
            ->orderBy('nom')->orderBy('prenoms')->orderBy('id');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private static function reglesFiltres(): array
    {
        return ['niveau' => ['nullable', 'in:'.implode(',', self::NIVEAUX)], 'recherche' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']];
    }

    /**
     * @return array{visible: bool, pieces_premiere: list<string>, pieces_reinscription: list<string>, pieces_derogation: list<string>}
     */
    private static function reglages(): array
    {
        return [
            'visible' => FicheInscription::proposee(),
            'pieces_premiere' => FicheInscription::pieces('premiere'),
            'pieces_reinscription' => FicheInscription::pieces('reinscription'),
            'pieces_derogation' => FicheInscription::pieces('derogation'),
        ];
    }

    /**
     * @param  Collection<int, FicheInscription>  $fiches
     */
    private function document(Collection $fiches, string $nom, string $format, bool $telecharger = false): Response|StreamedResponse
    {
        if ($format === 'docx') {
            return FichierWord::envoyer(FicheInscription::word($fiches), $nom);
        }

        return response(FicheInscription::pdf($fiches), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($telecharger ? 'attachment' : 'inline').'; filename="'.$nom.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
