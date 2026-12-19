<?php

namespace App\Http\Controllers\Api;

use App\Actions\AppliquerNouveauTarif;
use App\Actions\CreerDoctorant;
use App\Actions\SupprimerDoctorant;
use App\Enums\StatutDoctorant;
use App\Http\Controllers\Controller;
use App\Http\Requests\DoctorantRequest;
use App\Http\Requests\RetardatairesRequest;
use App\Http\Requests\SupprimerDoctorantsRequest;
use App\Http\Resources\DoctorantResource;
use App\Models\Doctorant;
use App\Models\ProcesVerbal;
use App\Models\TypeFrais;
use App\Support\Pays;
use App\Support\SituationFinanciere;
use App\Support\SuggestionsDiplome;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class DoctorantController extends Controller
{
    /**
     * Liste filtrable : recherche (nom, matricule, e-mail), équipe, niveau de l'année en cours, statut.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Doctorant::class);

        $doctorants = self::requeteFiltree($request)
            ->addSelect(['dernier_pv_id' => ProcesVerbal::query()->select('id')->whereColumn('proces_verbaux.doctorant_id', 'doctorants.id')->orderByDesc('evalue_le')->orderByDesc('id')->limit(1)])
            ->paginate(min(max($request->integer('par_page', 20), 5), 100))
            ->withQueryString();

        return DoctorantResource::collection($doctorants);
    }

    /**
     * Doctorants visibles par l'utilisateur, filtrés comme dans la liste (partagé avec l'export).
     *
     * @return Builder<Doctorant>
     */
    public static function requeteFiltree(Request $request, bool $avecFiltreNiveau = true): Builder
    {
        return SituationFinanciere::avecTotaux(Doctorant::query())
            ->visiblesPour($request->user())
            ->with(['user', 'equipeAccueil', 'inscriptionCourante.anneeUniversitaire', 'derniereInscription.anneeUniversitaire'])
            ->avecEvaluationEnAttente()
            ->avecEvaluationDeLAnnee()
            ->recherche($request->string('recherche')->trim()->toString())
            ->when($request->integer('equipe'), fn ($requete, int $equipe) => $requete->where('equipe_accueil_id', $equipe))
            ->when(
                $request->string('statut')->toString(),
                fn ($requete, string $statut) => $requete->where('statut', $statut),
                fn ($requete) => $requete->where('statut', '!=', StatutDoctorant::Candidat->value),
            )
            ->niveauCourant($avecFiltreNiveau ? ($request->string('niveau')->toString() ?: null) : null)
            ->parcours($avecFiltreNiveau ? ($request->string('parcours')->toString() ?: null) : null)
            ->when($request->filled('boursier'), fn ($requete) => $requete->where('est_boursier', $request->boolean('boursier')))
            /* Signalement interne : le filtre ne répond qu'à l'administration */
            ->when($request->filled('retardataire') && $request->user()->estSuperAdmin(), fn ($requete) => $requete->where('est_retardataire', $request->boolean('retardataire')))
            /* Pays : donnée du dossier, réservée à l'administration dans les listes */
            ->when($request->user()->estSuperAdmin(), fn ($requete) => $requete->origine($request->string('origine')->toString() ?: null))
            ->when($request->boolean('sans_inscription'), fn ($requete) => $requete->whereDoesntHave('inscriptionCourante', fn (Builder $courante) => $courante->annoncees()))
            ->when($request->input('paiement'), fn (Builder $requete, string $situation) => PaiementController::filtrerSituation($requete, $situation))
            ->orderBy('nom')
            ->orderBy('prenoms');
    }

    /**
     * Compteurs des cartes de la liste : doctorants par niveau (D1, D2, D3, dérogation ; le dernier connu tant que la réinscription manque),
     * avec tous les filtres de la liste sauf le niveau, pour que les cartes restent comparables quand on en choisit une.
     *
     * Chaque niveau se partage en « nouveaux » (inscrits cette année, résultat annoncé) et « anciens » (encore au niveau de l'an dernier :
     * pas réinscrits, ou résultat d'évaluation pas encore envoyé ; ils passent au niveau supérieur dès l'envoi). Les anciens sont
     * détaillés : résultats en cours, pas encore évalués, résultat envoyé mais à réinscrire.
     *
     * @return array{total: int, niveaux: array{D1: int, D2: int, D3: int, derogation: int}, parcours: array<string, array{nouveaux: int, anciens: int, en_cours: int, non_evalues: int, a_reinscrire: int}>, inscrits: int, boursiers: int, retardataires?: int, origines?: array{etrangers: int, inconnue: int}}
     */
    public function compteurs(Request $request): array
    {
        $this->authorize('viewAny', Doctorant::class);

        $base = self::requeteFiltree($request, avecFiltreNiveau: false);
        $compter = fn (callable $filtre): int => tap($base->clone(), $filtre)->count();

        $parcours = collect(['D1', 'D2', 'D3', 'derogation'])->mapWithKeys(function (string $niveau) use ($compter): array {
            $nombre = fn (string $parcours): int => $compter(fn (Builder $q) => $q->niveauCourant($niveau)->parcours($parcours));
            $anciens = ['en_cours' => $nombre('en_cours'), 'non_evalues' => $nombre('non_evalue'), 'a_reinscrire' => $nombre('a_reinscrire')];

            return [$niveau => ['nouveaux' => $nombre('nouveau'), 'anciens' => array_sum($anciens), ...$anciens]];
        });

        return [
            'total' => $base->clone()->count(),
            'niveaux' => $parcours->map(fn (array $nombres): int => $nombres['nouveaux'] + $nombres['anciens'])->all(),
            'parcours' => $parcours->all(),
            'inscrits' => $compter(fn (Builder $q) => $q->parcours('nouveau')),
            'boursiers' => $compter(fn (Builder $q) => $q->where('est_boursier', true)),
            ...($request->user()->estSuperAdmin() ? [
                'retardataires' => $compter(fn (Builder $q) => $q->where('est_retardataire', true)),
                'origines' => ['etrangers' => $compter(fn (Builder $q) => $q->origine('etrangers')), 'inconnue' => $compter(fn (Builder $q) => $q->origine('inconnue'))],
            ] : []),
        ];
    }

    /**
     * Diplômes et universités proposés pendant la saisie d'un dossier (doctorant ou candidat), pays et droits d'inscription de chacun.
     */
    public function suggestionsDiplome(): JsonResponse
    {
        $this->authorize('create', Doctorant::class);

        return response()->json([
            'data' => SuggestionsDiplome::toutes(),
            'pays' => Pays::choix(),
            'droits' => TypeFrais::query()->where('code', TypeFrais::DROITS_INSCRIPTION)->where('actif', true)->get()
                ->map(fn (TypeFrais $type): array => ['nationaux' => $type->varieSelonNiveau() ? null : $type->montantNational(null), 'etrangers' => $type->montant_etrangers])->first(),
        ]);
    }

    /**
     * Signale plusieurs doctorants comme retardataires, ou retire ce signalement. Un candidat n'est pas concerné.
     */
    public function retardataires(RetardatairesRequest $request): JsonResponse
    {
        $retardataire = $request->boolean('retardataire');
        $nombre = Doctorant::query()->whereIn('uuid', $request->validated('ids'))->where('statut', '!=', StatutDoctorant::Candidat->value)
            ->where('est_retardataire', ! $retardataire)->update(['est_retardataire' => $retardataire]);
        $pluriel = $nombre > 1 ? 's' : '';

        return response()->json(['message' => match (true) {
            $nombre === 0 => 'Rien à changer.',
            $retardataire => "{$nombre} doctorant{$pluriel} signalé{$pluriel} retardataire{$pluriel}.",
            default => "{$nombre} doctorant{$pluriel} retiré{$pluriel} des retardataires.",
        }]);
    }

    public function show(Doctorant $doctorant): DoctorantResource
    {
        $this->authorize('view', $doctorant);

        $doctorant = SituationFinanciere::avecTotaux(Doctorant::query()->whereKey($doctorant->id))->firstOrFail();

        return new DoctorantResource($doctorant->load(['user', 'equipeAccueil', 'inscriptions.anneeUniversitaire', 'inscriptions.frais', 'inscriptions.demandeDerogation', 'inscriptionCourante.anneeUniversitaire', 'derniereInscription.anneeUniversitaire', 'passages.seance', 'passages.intervenants', 'commissionLecture.equipeAccueil', 'comiteSuivi.equipeAccueil']));
    }

    /**
     * Crée le compte, le dossier et, si demandé, la première inscription ; envoie le lien de premier accès.
     * Avec « etape », vérifie seulement les champs d'une étape de l'assistant (rien n'est enregistré).
     */
    public function store(DoctorantRequest $request, CreerDoctorant $creerDoctorant): JsonResponse|Response
    {
        if ($request->estVerificationEtape()) {
            return response()->noContent();
        }

        $doctorant = $creerDoctorant($request->validated(), $request->boolean('envoyer_invitation', true));

        return $this->show($doctorant)->response()->setStatusCode(201);
    }

    /**
     * Modifie tout le dossier (PUT) ou seulement les champs envoyés (PATCH, enregistrement automatique du formulaire).
     * Un national devenu étranger au dossier, ou l'inverse : ses frais pas encore soldés passent au bon tarif.
     */
    public function update(DoctorantRequest $request, Doctorant $doctorant, AppliquerNouveauTarif $appliquerTarif): DoctorantResource|Response
    {
        if ($request->estVerificationEtape()) {
            return response()->noContent();
        }

        DB::transaction(function () use ($request, $doctorant, $appliquerTarif): void {
            $etaitEtranger = $doctorant->estEtranger();
            $doctorant->update($request->safe()->except(['email', 'telephone', 'envoyer_invitation']));
            $doctorant->user->update([
                'name' => $doctorant->nomComplet(),
                ...($request->estPartielle()
                    ? $request->safe()->only(['email', 'telephone'])
                    : ['email' => $request->string('email')->toString(), 'telephone' => $request->input('telephone')]),
            ]);

            if ($doctorant->estEtranger() !== $etaitEtranger) {
                TypeFrais::query()->whereNotNull('montant_etrangers')->get()->each(fn (TypeFrais $type) => $appliquerTarif($type, $doctorant));
            }
        });

        return $this->show($doctorant->refresh());
    }

    /**
     * Supprime définitivement un dossier sans trace officielle (erreur de saisie, doublon, personne jamais venue).
     */
    public function destroy(Doctorant $doctorant, SupprimerDoctorant $supprimer): JsonResponse
    {
        $this->authorize('delete', $doctorant);

        if ($refus = SupprimerDoctorant::refus($doctorant)) {
            return response()->json(['message' => $refus], 422);
        }

        $supprimer($doctorant);

        return response()->json(['message' => "Dossier de {$doctorant->nomComplet()} supprimé."]);
    }

    /**
     * Supprime les dossiers cochés qui peuvent l'être ; les autres sont gardés et nommés.
     */
    public function supprimerLot(SupprimerDoctorantsRequest $request, SupprimerDoctorant $supprimer): JsonResponse
    {
        ['supprimes' => $nombre, 'gardes' => $gardes] = $supprimer->plusieurs($request->selection());

        return response()->json([
            'supprimes' => $nombre,
            'gardes' => $gardes,
            'message' => implode(' ', array_filter([
                $nombre > 0 ? ($nombre > 1 ? "{$nombre} dossiers supprimés." : '1 dossier supprimé.') : null,
                $gardes !== [] ? (count($gardes) > 1 ? 'Gardés' : 'Gardé').' (paiement, acte, PV, reçu à vérifier ou soutenance) : '.implode(', ', $gardes).'.' : null,
            ])) ?: 'Ces dossiers ont déjà été supprimés.',
        ], $nombre === 0 && $gardes !== [] ? 409 : 200);
    }
}
