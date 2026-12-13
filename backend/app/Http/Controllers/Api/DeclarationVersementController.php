<?php

namespace App\Http\Controllers\Api;

use App\Actions\ValiderDeclarationVersement;
use App\Enums\RoleUtilisateur;
use App\Enums\StatutDeclaration;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeclarationVersementRequest;
use App\Http\Requests\ValiderDeclarationRequest;
use App\Http\Resources\DeclarationVersementResource;
use App\Http\Resources\PaiementResource;
use App\Models\DeclarationVersement;
use App\Models\FraisDoctorant;
use App\Models\User;
use App\Notifications\DeclarationVersementEnvoyee;
use App\Notifications\DeclarationVersementRefusee;
use App\Notifications\NouvelleDeclarationVersement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Versements déclarés par les doctorants : envoi et annulation par le doctorant, vérification par la scolarité.
 */
class DeclarationVersementController extends Controller
{
    public const ONGLETS = ['a_verifier' => StatutDeclaration::EnAttente, 'valides' => StatutDeclaration::Validee, 'refuses' => StatutDeclaration::Refusee];

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', DeclarationVersement::class);
        $onglet = $request->string('statut')->toString();
        $onglet = array_key_exists($onglet, self::ONGLETS) ? $onglet : 'a_verifier';
        $requete = DeclarationVersement::query()->recherche($request->string('recherche')->trim()->toString());

        /* À vérifier : le plus ancien d'abord, dans l'ordre d'arrivée */
        $page = (clone $requete)->where('statut', self::ONGLETS[$onglet])->with(['doctorant', 'paiement', 'traiteePar'])
            ->when($onglet === 'a_verifier', fn ($q) => $q->oldest('id'), fn ($q) => $q->latest('traitee_le')->latest('id'))
            ->paginate(20)->withQueryString();
        $doublons = $onglet === 'a_verifier' ? DeclarationVersement::doublons(new Collection($page->items())) : [];

        return DeclarationVersementResource::collection($page)->additional([
            'compteurs' => collect(self::ONGLETS)->map(fn (StatutDeclaration $statut) => (clone $requete)->where('statut', $statut)->count())->all(),
            'doublons' => (object) $doublons,
        ])->response();
    }

    /**
     * Nombre de versements à vérifier, pour la pastille du menu.
     */
    public function compte(): JsonResponse
    {
        $this->authorize('viewAny', DeclarationVersement::class);

        return response()->json(['data' => ['a_verifier' => DeclarationVersement::query()->enAttente()->count()]]);
    }

    public function store(DeclarationVersementRequest $request): JsonResponse
    {
        $doctorant = $request->user()->doctorant;
        $remplacee = $request->filled('remplace') ? DeclarationVersement::query()->findOrFail($request->integer('remplace')) : null;

        $declaration = DB::transaction(function () use ($request, $doctorant, $remplacee): DeclarationVersement {
            $declaration = DeclarationVersement::query()->create([
                ...$request->safe()->only(['autre_motif', 'montant', 'date_versement', 'mode', 'numero_recu', 'reference', 'nom_payeur', 'message']),
                ...$this->ranger($doctorant->uuid, $request->file('justificatif'), $remplacee),
                'doctorant_id' => $doctorant->id,
                'frais' => $request->fraisChoisis()->map(fn (FraisDoctorant $frais): array => ['id' => $frais->id, 'libelle' => $frais->libelle])->all(),
                'statut' => StatutDeclaration::EnAttente,
            ]);
            $remplacee?->update(['statut' => StatutDeclaration::Annulee]);

            return $declaration;
        });

        NouvelleDeclarationVersement::prevenir($declaration, User::query()->where('role', RoleUtilisateur::SuperAdmin)->where('actif', true)->get());
        $request->user()->notify(new DeclarationVersementEnvoyee($declaration));

        return (new DeclarationVersementResource($declaration))->response()->setStatusCode(201);
    }

    /**
     * Le doctorant retire son envoi tant que la scolarité ne l'a pas vérifié.
     */
    public function annuler(DeclarationVersement $declaration): DeclarationVersementResource
    {
        $this->authorize('annuler', $declaration);
        $this->cloturer($declaration, ['statut' => StatutDeclaration::Annulee]);

        return new DeclarationVersementResource($declaration);
    }

    /**
     * Vérifié : le versement devient un paiement enregistré (montant et répartition confirmés par la scolarité).
     */
    public function valider(ValiderDeclarationRequest $request, DeclarationVersement $declaration, ValiderDeclarationVersement $valider): JsonResponse
    {
        $this->authorize('traiter', $declaration);
        $paiement = $valider($declaration, $request->safe()->except('justificatif'), $request->user());

        return (new PaiementResource($paiement->load(['doctorant', 'saisiPar', 'imputations.frais'])))->response()->setStatusCode(201);
    }

    public function refuser(Request $request, DeclarationVersement $declaration): DeclarationVersementResource
    {
        $this->authorize('traiter', $declaration);
        $request->validate(['motif' => ['required', 'string', 'min:3', 'max:500']], ['motif.required' => 'Indiquez le motif du refus.']);

        $this->cloturer($declaration, ['statut' => StatutDeclaration::Refusee, 'motif_refus' => $request->string('motif')->trim()->toString(), 'traitee_par' => $request->user()->id]);
        $declaration->doctorant->user?->notify(new DeclarationVersementRefusee($declaration));

        return new DeclarationVersementResource($declaration->load('doctorant'));
    }

    /**
     * Reçu envoyé (photo ou PDF), ouvert dans le navigateur.
     */
    public function voirJustificatif(DeclarationVersement $declaration): StreamedResponse
    {
        $this->authorize('view', $declaration);
        $disque = Storage::disk(DeclarationVersement::DISQUE);
        abort_unless($disque->exists($declaration->justificatif_chemin), 404, 'Reçu introuvable.');

        return $disque->response($declaration->justificatif_chemin, $declaration->justificatif_nom, [
            'Content-Type' => $declaration->justificatif_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

    /**
     * Change l'état d'un versement encore en attente, une seule fois même si deux personnes agissent ensemble.
     *
     * @param  array<string, mixed>  $valeurs
     *
     * @throws ValidationException
     */
    private function cloturer(DeclarationVersement $declaration, array $valeurs): void
    {
        $fait = DeclarationVersement::query()->whereKey($declaration->id)->enAttente()->update([...$valeurs, 'traitee_le' => now()]);
        if ($fait === 0) {
            throw ValidationException::withMessages(['declaration' => 'Ce versement n\'est plus à vérifier.']);
        }

        $declaration->refresh();
    }

    /**
     * Range le reçu envoyé, ou reprend celui de la déclaration corrigée.
     *
     * @return array{justificatif_chemin: string, justificatif_nom: string, justificatif_type: string, justificatif_taille: int}
     */
    private function ranger(string $dossier, ?UploadedFile $fichier, ?DeclarationVersement $remplacee): array
    {
        $nom = fn (string $extension): string => Str::lower(Str::random(24)).'.'.$extension;

        if ($fichier === null) {
            $chemin = 'versements/'.$dossier.'/'.$nom(pathinfo($remplacee->justificatif_chemin, PATHINFO_EXTENSION));
            if (! Storage::disk(DeclarationVersement::DISQUE)->copy($remplacee->justificatif_chemin, $chemin)) {
                throw ValidationException::withMessages(['justificatif' => 'Joignez de nouveau la photo ou le scan du reçu.']);
            }

            return ['justificatif_chemin' => $chemin, ...$remplacee->only(['justificatif_nom', 'justificatif_type', 'justificatif_taille'])];
        }

        return [
            'justificatif_chemin' => $fichier->storeAs('versements/'.$dossier, $nom($fichier->extension()), DeclarationVersement::DISQUE),
            'justificatif_nom' => Str::limit($fichier->getClientOriginalName() ?: 'recu', 200, ''),
            'justificatif_type' => $fichier->getMimeType() ?? 'application/octet-stream',
            'justificatif_taille' => $fichier->getSize(),
        ];
    }
}
