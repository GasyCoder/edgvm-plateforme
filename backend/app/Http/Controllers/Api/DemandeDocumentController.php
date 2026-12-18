<?php

namespace App\Http\Controllers\Api;

use App\Actions\DelivrerActe;
use App\Enums\FormatDemande;
use App\Enums\StatutDemande;
use App\Exceptions\ActeImpossible;
use App\Http\Controllers\Controller;
use App\Http\Requests\DemandeDocumentRequest;
use App\Http\Resources\DemandeDocumentResource;
use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\DemandeDocument;
use App\Models\ModeleActe;
use App\Models\User;
use App\Notifications\DemandeDocumentTraitee;
use App\Notifications\NouvelleDemandeDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Demandes de documents : le doctorant demande et suit ; la scolarité traite (voir aussi traiter...).
 */
class DemandeDocumentController extends Controller
{
    /** Onglets de la scolarité : en attente, prêtes à retirer, traitées (délivrées, remises, refusées, annulées) */
    public const ONGLETS = ['en_attente' => [StatutDemande::EnAttente], 'pretes' => [StatutDemande::Prete], 'traitees' => [StatutDemande::Delivree, StatutDemande::Remise, StatutDemande::Refusee, StatutDemande::Annulee]];

    /**
     * Documents que le doctorant peut demander : modèles d'actes actifs, sans ceux réservés à l'École, avec l'acte valide s'il l'a déjà.
     */
    public function catalogue(Request $request): JsonResponse
    {
        $this->authorize('create', DemandeDocument::class);
        $actes = Acte::query()->where('doctorant_id', $request->user()->doctorant->id)->whereNull('annule_le')->latest('delivre_le')->get()->unique('modele_acte_id')->keyBy('modele_acte_id');

        return response()->json(['data' => ModeleActe::query()->where('actif', true)->pourDoctorants()->orderBy('ordre')->orderBy('nom')->get()->map(fn (ModeleActe $modele): array => [
            'id' => $modele->id,
            'code' => $modele->code,
            'nom' => $modele->nom,
            'acte' => ($acte = $actes->get($modele->id)) ? ['id' => $acte->id, 'numero' => $acte->numero, 'pdf_url' => '/telechargements/actes/'.$acte->id.'.pdf'] : null,
        ])->values()]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', DemandeDocument::class);
        $requete = DemandeDocument::query()->with(['modele', 'doctorant'])->latest()->latest('id');

        if (! $request->user()->estSuperAdmin()) {
            return DemandeDocumentResource::collection($requete->where('doctorant_id', $request->user()->doctorant->id)->limit(50)->get())->response();
        }

        $onglet = array_key_exists($request->string('onglet')->toString(), self::ONGLETS) ? $request->string('onglet')->toString() : 'en_attente';
        $requete->recherche($request->string('recherche')->trim()->toString());
        $page = (clone $requete)->whereIn('statut', self::ONGLETS[$onglet])->paginate(20)->withQueryString();

        return DemandeDocumentResource::collection($page)->additional(['compteurs' => collect(self::ONGLETS)
            ->map(fn (array $statuts) => (clone $requete)->whereIn('statut', $statuts)->count())->all()])->response();
    }

    /**
     * Nombre de demandes en attente, pour la pastille du menu.
     */
    public function compte(Request $request): JsonResponse
    {
        abort_unless($request->user()->estSuperAdmin(), 403);

        return response()->json(['data' => ['en_attente' => DemandeDocument::query()->where('statut', StatutDemande::EnAttente)->count()]]);
    }

    public function store(DemandeDocumentRequest $request): JsonResponse
    {
        $demande = DemandeDocument::query()->create([
            'doctorant_id' => $request->user()->doctorant->id,
            'modele_acte_id' => $request->validated('modele_acte_id'),
            'libelle_libre' => $request->filled('modele_acte_id') ? null : trim((string) $request->validated('libelle_libre')),
            'format' => $request->validated('format'),
            'exemplaires' => $request->validated('format') === 'papier' ? ($request->integer('exemplaires') ?: 1) : 1,
            'message' => filled($request->validated('message')) ? trim($request->validated('message')) : null,
            'statut' => StatutDemande::EnAttente,
        ])->load(['modele', 'doctorant']);

        Notification::send(User::query()->where('role', 'super_admin')->where('actif', true)->get(), new NouvelleDemandeDocument($demande));

        return (new DemandeDocumentResource($demande))->response()->setStatusCode(201);
    }

    /**
     * Le doctorant retire sa demande tant que la scolarité ne l'a pas traitée.
     */
    public function annuler(DemandeDocument $demande): DemandeDocumentResource
    {
        $this->authorize('annuler', $demande);
        $this->exiger($demande, [StatutDemande::EnAttente], 'Seule une demande en attente peut être annulée.');
        $demande->update(['statut' => StatutDemande::Annulee, 'traitee_le' => now()]);

        return new DemandeDocumentResource($demande->load(['modele', 'doctorant']));
    }

    /**
     * Demande PDF : délivre l'acte tout de suite si le modèle n'attend aucun champ à saisir (la délivrance satisfait la
     * demande) ; sinon, la scolarité le délivre depuis la fiche du doctorant.
     */
    public function delivrer(Request $request, DemandeDocument $demande, DelivrerActe $delivrer): DemandeDocumentResource
    {
        $this->authorize('traiter', $demande);
        $this->exiger($demande, [StatutDemande::EnAttente], 'Cette demande n\'est plus en attente.');
        $modele = $demande->modele;

        if ($demande->format !== FormatDemande::Pdf || $modele === null) {
            throw ValidationException::withMessages(['demande' => 'Seule une demande de version électronique se délivre ici.']);
        }

        if (collect($modele->champs ?? [])->contains(fn (array $champ) => (bool) ($champ['obligatoire'] ?? false))) {
            throw ValidationException::withMessages(['demande' => 'Ce document demande des informations à saisir : délivrez-le depuis la fiche du doctorant.']);
        }

        try {
            $delivrer($modele, $demande->doctorant, AnneeUniversitaire::courante(), [], $request->user());
        } catch (ActeImpossible $erreur) {
            throw ValidationException::withMessages(['demande' => $erreur->getMessage()]);
        }

        return new DemandeDocumentResource($demande->refresh()->load(['modele', 'doctorant']));
    }

    /**
     * Original papier préparé et tamponné : le doctorant est prévenu qu'il peut le retirer.
     */
    public function prete(Request $request, DemandeDocument $demande): DemandeDocumentResource
    {
        $this->authorize('traiter', $demande);
        $this->exiger($demande, [StatutDemande::EnAttente], 'Cette demande n\'est plus en attente.');
        if ($demande->format !== FormatDemande::Papier) {
            throw ValidationException::withMessages(['demande' => 'Une version électronique se délivre, elle ne se retire pas.']);
        }

        $demande->update(['statut' => StatutDemande::Prete, 'prete_le' => now(), 'traitee_par' => $request->user()->id]);
        $demande->doctorant->user?->notify(new DemandeDocumentTraitee($demande));

        return new DemandeDocumentResource($demande->load(['modele', 'doctorant']));
    }

    /**
     * Original papier retiré par le doctorant.
     */
    public function remise(Request $request, DemandeDocument $demande): DemandeDocumentResource
    {
        $this->authorize('traiter', $demande);
        $this->exiger($demande, [StatutDemande::Prete], 'Le document doit d\'abord être prêt à retirer.');
        $demande->update(['statut' => StatutDemande::Remise, 'remise_le' => now(), 'traitee_le' => now(), 'traitee_par' => $request->user()->id]);

        return new DemandeDocumentResource($demande->load(['modele', 'doctorant']));
    }

    public function refuser(Request $request, DemandeDocument $demande): DemandeDocumentResource
    {
        $this->authorize('traiter', $demande);
        $request->validate(['motif' => ['required', 'string', 'max:500']], ['motif.required' => 'Indiquez le motif du refus.']);
        $this->exiger($demande, StatutDemande::ouvertes(), 'Cette demande est déjà traitée.');

        $demande->update(['statut' => StatutDemande::Refusee, 'motif_refus' => trim($request->string('motif')->toString()), 'traitee_le' => now(), 'traitee_par' => $request->user()->id]);
        $demande->doctorant->user?->notify(new DemandeDocumentTraitee($demande));

        return new DemandeDocumentResource($demande->load(['modele', 'doctorant']));
    }

    /**
     * @param  array<int, StatutDemande>  $statuts
     */
    private function exiger(DemandeDocument $demande, array $statuts, string $message): void
    {
        if (! in_array($demande->statut, $statuts, true)) {
            throw ValidationException::withMessages(['demande' => $message]);
        }
    }
}
