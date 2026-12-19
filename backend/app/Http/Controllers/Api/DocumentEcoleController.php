<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DocumentEcoleRequest;
use App\Http\Resources\DocumentEcoleResource;
use App\Models\DocumentEcole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documents de l'École : gérés par la scolarité (menu Documents), lus par les doctorants dans leur espace.
 */
class DocumentEcoleController extends Controller
{
    /**
     * Administration : tout. Membre d'équipe : les documents visibles en cours. Doctorant : ceux pour tous et les pièces de son niveau
     * (`meta.niveaux`), archives comprises (`archive_le`).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DocumentEcole::class);
        $doctorant = $request->user()->estDoctorant() ? $request->user()->doctorant : null;

        if ($doctorant !== null) {
            return DocumentEcoleResource::collection(DocumentEcole::pourDoctorant($doctorant))
                ->additional(['meta' => ['niveaux' => DocumentEcole::niveauxDe($doctorant)]]);
        }

        return DocumentEcoleResource::collection(DocumentEcole::query()
            ->when(! $request->user()->estSuperAdmin(), fn ($q) => $q->where('visible_doctorants', true)->whereNull('archive_le'))
            ->dansLOrdre()
            ->get());
    }

    public function store(DocumentEcoleRequest $request): JsonResponse
    {
        $document = DocumentEcole::query()->create([
            'titre' => trim($request->validated('titre')),
            'description' => $request->validated('description'),
            'niveaux' => $request->niveaux(),
            ...$this->fichier($request->file('fichier')),
            'joindre_admission' => $request->boolean('joindre_admission'),
            'visible_doctorants' => $request->boolean('visible_doctorants', true),
            'ordre' => $request->integer('ordre'),
            'ajoute_par' => $request->user()->id,
        ]);

        return (new DocumentEcoleResource($document))->response()->setStatusCode(201);
    }

    /** Seuls les champs envoyés changent ; un nouveau fichier remplace l'ancien, effacé ensuite. « archive » range le document ou le remet en cours. */
    public function update(DocumentEcoleRequest $request, DocumentEcole $document): DocumentEcoleResource
    {
        $valeurs = collect($request->validated())->except(['fichier', 'niveaux', 'archive'])->all();
        if (array_key_exists('titre', $valeurs)) {
            $valeurs['titre'] = trim($valeurs['titre']);
        }
        if ($request->exists('niveaux')) {
            $valeurs['niveaux'] = $request->niveaux();
        }
        if ($request->has('archive')) {
            $valeurs['archive_le'] = $request->boolean('archive') ? ($document->archive_le ?? now()) : null;
        }
        $ancien = null;
        if ($request->hasFile('fichier')) {
            $ancien = $document->chemin;
            $valeurs = [...$valeurs, ...$this->fichier($request->file('fichier'))];
        }

        $document->update($valeurs);
        if ($ancien !== null && $ancien !== $document->chemin) {
            Storage::disk(DocumentEcole::DISQUE)->delete($ancien);
        }

        return new DocumentEcoleResource($document);
    }

    /**
     * Range le fichier déposé sous un nom aléatoire.
     *
     * @return array{chemin: string, nom_original: string, type_mime: string, taille: int}
     */
    private function fichier(UploadedFile $fichier): array
    {
        $extension = strtolower($fichier->getClientOriginalExtension() ?: (string) $fichier->extension());

        return [
            'chemin' => $fichier->storeAs('documents-ecole', Str::uuid().'.'.$extension, DocumentEcole::DISQUE),
            'nom_original' => $fichier->getClientOriginalName(),
            'type_mime' => $fichier->getMimeType() ?? 'application/octet-stream',
            'taille' => (int) $fichier->getSize(),
        ];
    }

    public function destroy(DocumentEcole $document): Response
    {
        $this->authorize('delete', $document);
        $document->delete();

        return response()->noContent();
    }

    /**
     * « ?afficher=1 » ouvre un PDF ou une image dans le navigateur ; sinon le fichier se télécharge.
     */
    public function telecharger(Request $request, DocumentEcole $document): StreamedResponse
    {
        $this->authorize('view', $document);
        abort_unless(Storage::disk(DocumentEcole::DISQUE)->exists($document->chemin), 404, 'Fichier introuvable.');

        $disposition = $request->boolean('afficher') && $document->peutSAfficher() ? 'inline' : 'attachment';

        return Storage::disk(DocumentEcole::DISQUE)->response($document->chemin, $document->nom_original, ['Content-Type' => $document->type_mime], $disposition);
    }
}
