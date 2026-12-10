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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documents de l'École : gérés par la scolarité (Paramètres), lus par les doctorants dans leur espace.
 */
class DocumentEcoleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DocumentEcole::class);

        return DocumentEcoleResource::collection(DocumentEcole::query()
            ->when(! $request->user()->estSuperAdmin(), fn ($q) => $q->where('visible_doctorants', true))
            ->dansLOrdre()
            ->get());
    }

    public function store(DocumentEcoleRequest $request): JsonResponse
    {
        $fichier = $request->file('fichier');
        $extension = strtolower($fichier->getClientOriginalExtension() ?: (string) $fichier->extension());

        $document = DocumentEcole::query()->create([
            'titre' => trim($request->validated('titre')),
            'description' => $request->validated('description'),
            'chemin' => $fichier->storeAs('documents-ecole', Str::uuid().'.'.$extension, DocumentEcole::DISQUE),
            'nom_original' => $fichier->getClientOriginalName(),
            'type_mime' => $fichier->getMimeType() ?? 'application/octet-stream',
            'taille' => $fichier->getSize(),
            'joindre_admission' => $request->boolean('joindre_admission'),
            'visible_doctorants' => $request->boolean('visible_doctorants', true),
            'ordre' => $request->integer('ordre'),
            'ajoute_par' => $request->user()->id,
        ]);

        return (new DocumentEcoleResource($document))->response()->setStatusCode(201);
    }

    public function update(DocumentEcoleRequest $request, DocumentEcole $document): DocumentEcoleResource
    {
        $document->update(collect($request->validated())->except('fichier')->all());

        return new DocumentEcoleResource($document);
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
