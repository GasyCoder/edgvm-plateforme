<?php

namespace App\Http\Controllers\Api;

use App\Enums\CibleDiffusion;
use App\Enums\StatutDiffusion;
use App\Enums\StatutEnvoi;
use App\Enums\SujetDiffusion;
use App\Http\Controllers\Controller;
use App\Http\Requests\DiffusionRequest;
use App\Http\Resources\DiffusionResource;
use App\Jobs\EnvoyerDiffusion;
use App\Models\Diffusion;
use App\Models\Doctorant;
use App\Models\Passage;
use App\Models\PieceDiffusion;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\InformationEcole;
use App\Support\DestinatairesDiffusion;
use App\Support\JournalSecurite;
use App\Support\NettoyeurHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * E-mails de l'École aux doctorants et aux membres d'équipe : brouillon, essai, envoi étalé, suivi par personne.
 */
class DiffusionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Diffusion::class);
        $statut = $request->string('onglet')->toString() === 'brouillons' ? StatutDiffusion::Brouillon : StatutDiffusion::Envoyee;
        $recherche = trim($request->string('recherche')->toString());

        return DiffusionResource::collection(Diffusion::query()
            ->where('statut', $statut->value)
            ->when($recherche !== '', fn ($q) => $q->where('objet', 'like', "%{$recherche}%"))
            ->withCount(Diffusion::suivi())
            ->with(['pieces', 'equipeAccueil', 'auteur'])
            ->orderByDesc($statut === StatutDiffusion::Brouillon ? 'updated_at' : 'envoyee_le')->orderByDesc('id')
            ->paginate(20))
            ->additional(['compteurs' => [
                'envoyes' => Diffusion::query()->where('statut', StatutDiffusion::Envoyee->value)->count(),
                'brouillons' => Diffusion::query()->where('statut', StatutDiffusion::Brouillon->value)->count(),
            ]]);
    }

    /**
     * Combien de personnes recevront l'e-mail, et combien n'ont pas d'adresse.
     */
    public function destinataires(Request $request): JsonResponse
    {
        $this->authorize('create', Diffusion::class);
        $choix = $request->validate([
            'cible' => ['required', Rule::enum(CibleDiffusion::class)],
            'equipe_accueil_id' => ['nullable', 'integer'],
            'niveau' => ['nullable', Rule::in(['D1', 'D2', 'D3', 'derogation'])],
        ]);

        return response()->json(['data' => (new DestinatairesDiffusion(
            CibleDiffusion::from($choix['cible']),
            isset($choix['equipe_accueil_id']) ? (int) $choix['equipe_accueil_id'] : null,
            $choix['niveau'] ?? null,
        ))->compteurs()]);
    }

    /**
     * Doctorants, candidats et membres d'équipe à choisir un à un. « doctorant » (identifiant public de la fiche)
     * donne cette seule personne, « membres » (numéros séparés par des virgules) ces membres d'équipe : pour écrire depuis
     * une fiche ou la liste des membres.
     */
    public function personnes(Request $request): JsonResponse
    {
        $this->authorize('create', Diffusion::class);
        $texte = trim($request->string('recherche')->toString());

        if ($request->filled('seance')) {
            $trouvees = $this->personnesDeSeance($request);
        } elseif ($request->filled('membres')) {
            $cles = collect(explode(',', $request->string('membres')->toString()))->map(fn (string $id) => (int) $id)->filter()->unique()
                ->take(DestinatairesDiffusion::CHOISIES_MAX)->map(fn (int $id) => "membre:{$id}")->values()->all();
            $trouvees = DestinatairesDiffusion::choisies($cles)->filter(fn (array $p): bool => $p['email'] !== '')->values();
        } elseif ($request->filled('doctorant')) {
            $id = Doctorant::query()->where('uuid', $request->string('doctorant')->toString())->value('id');
            $trouvees = DestinatairesDiffusion::choisies($id ? ["doctorant:{$id}"] : [])->filter(fn (array $p): bool => $p['email'] !== '');
        } else {
            $trouvees = mb_strlen($texte) < 2 ? collect() : DestinatairesDiffusion::rechercher(mb_substr($texte, 0, 100));
        }

        return response()->json(['data' => $trouvees
            ->map(fn (array $personne): array => array_intersect_key($personne, array_flip(['cle', 'type', 'nom', 'email', 'detail'])))->values()]);
    }

    /**
     * Personnes d'une séance : doctorants programmés et intervenants (modérateurs, jury), ou une partie (« qui », « passages »).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function personnesDeSeance(Request $request): Collection
    {
        $seance = Seance::query()->findOrFail($request->integer('seance'));
        $qui = $request->string('qui', 'tous')->toString();
        $passages = $seance->passages()->with('intervenants')->orderBy('debut')
            ->when($request->filled('passages'), fn ($q) => $q->whereKey(array_map('intval', explode(',', $request->string('passages')->toString()))))
            ->get();

        $cles = collect()
            ->concat($qui === 'intervenants' ? [] : $passages->map(fn (Passage $passage) => "doctorant:{$passage->doctorant_id}"))
            ->concat($qui === 'doctorants' ? [] : $passages->flatMap(fn (Passage $passage) => $passage->intervenants->map(fn ($membre) => "membre:{$membre->id}")))
            ->unique()->take(DestinatairesDiffusion::CHOISIES_MAX)->values()->all();

        return DestinatairesDiffusion::choisies($cles)->filter(fn (array $p): bool => $p['email'] !== '')->values();
    }

    public function show(Request $request, Diffusion $diffusion): DiffusionResource
    {
        $this->authorize('view', $diffusion);

        if ($request->user()->estSuperAdmin()) {
            $diffusion->load(['equipeAccueil', 'auteur', 'destinataires' => fn ($q) => $q
                ->orderByRaw("CASE statut WHEN 'echec' THEN 0 WHEN 'en_attente' THEN 1 ELSE 2 END")->orderBy('nom')]);
            $diffusion->loadCount(Diffusion::suivi());
        }

        return new DiffusionResource($diffusion->load(['pieces', 'seance']));
    }

    public function store(DiffusionRequest $request): JsonResponse
    {
        $diffusion = $this->enregistrer($request, new Diffusion(['statut' => StatutDiffusion::Brouillon, 'cree_par' => $request->user()->id]));

        return (new DiffusionResource($diffusion))->response()->setStatusCode(201);
    }

    public function update(DiffusionRequest $request, Diffusion $diffusion): DiffusionResource
    {
        abort_unless($diffusion->estBrouillon(), 409, 'Cet e-mail est déjà envoyé : il ne se modifie plus.');

        return new DiffusionResource($this->enregistrer($request, $diffusion));
    }

    public function destroy(Diffusion $diffusion): Response
    {
        $this->authorize('delete', $diffusion);
        $diffusion->delete();
        JournalSecurite::noter('diffusion.supprimee', ['diffusions' => [$diffusion->id]]);

        return response()->noContent();
    }

    /**
     * Supprime plusieurs e-mails (brouillons ou envoyés), avec leurs pièces jointes et leur suivi.
     */
    public function supprimer(Request $request): JsonResponse
    {
        $this->authorize('create', Diffusion::class);
        $ids = $request->validate(
            ['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['integer', 'distinct']],
            ['ids.required' => 'Choisissez au moins un e-mail.', 'ids.min' => 'Choisissez au moins un e-mail.', 'ids.max' => '100 e-mails au plus à la fois.'],
        )['ids'];

        $diffusions = Diffusion::query()->whereKey($ids)->get();
        $diffusions->each(function (Diffusion $diffusion): void {
            $this->authorize('delete', $diffusion);
            $diffusion->delete();
        });
        JournalSecurite::noter('diffusion.supprimee', ['diffusions' => $diffusions->modelKeys()]);
        $nombre = $diffusions->count();

        return response()->json(['message' => $nombre > 1 ? "{$nombre} e-mails supprimés." : ($nombre ? 'E-mail supprimé.' : 'Aucun e-mail à supprimer.')]);
    }

    /**
     * Reprend un e-mail (envoyé ou non) dans un nouveau brouillon, pièces jointes comprises.
     */
    public function dupliquer(Request $request, Diffusion $diffusion): JsonResponse
    {
        $this->authorize('update', $diffusion);

        $copie = DB::transaction(function () use ($request, $diffusion): Diffusion {
            $copie = $diffusion->replicate(['statut', 'envoyee_le', 'cree_par'])->fill(['statut' => StatutDiffusion::Brouillon, 'cree_par' => $request->user()->id]);
            $copie->save();

            foreach ($diffusion->pieces as $piece) {
                $chemin = "diffusions/{$copie->id}/".Str::uuid().'.'.pathinfo($piece->chemin, PATHINFO_EXTENSION);
                if (Storage::disk(PieceDiffusion::DISQUE)->copy($piece->chemin, $chemin)) {
                    $copie->pieces()->create([...$piece->only(['nom_original', 'type_mime', 'taille']), 'chemin' => $chemin]);
                }
            }

            return $copie;
        });

        return (new DiffusionResource($copie->load(['pieces', 'seance'])->loadCount(Diffusion::suivi())))->response()->setStatusCode(201);
    }

    /**
     * Envoie l'e-mail, tel qu'il sera reçu, à la seule personne connectée.
     */
    public function essai(Request $request, Diffusion $diffusion): JsonResponse
    {
        $this->authorize('update', $diffusion);
        $this->verifierComplet($diffusion);

        try {
            Notification::route('mail', $request->user()->email)->notifyNow(new InformationEcole($diffusion, $request->user()->name, avecBouton: true, essai: true));
        } catch (Throwable $exception) {
            report($exception);
            abort(503, 'L\'essai n\'a pas pu partir. Réessayez dans quelques minutes.');
        }

        return response()->json(['message' => 'Essai envoyé à '.$request->user()->email.'.']);
    }

    /**
     * Envoi aux destinataires : la cloche tout de suite, les e-mails l'un après l'autre. Une seule fois par message.
     */
    public function envoyer(Request $request, Diffusion $diffusion): JsonResponse
    {
        $this->authorize('update', $diffusion);

        $nombre = DB::transaction(function () use ($diffusion): int {
            $diffusion = Diffusion::query()->lockForUpdate()->findOrFail($diffusion->id);
            abort_unless($diffusion->estBrouillon(), 409, 'Cet e-mail est déjà envoyé.');
            $this->verifierComplet($diffusion);

            $personnes = DestinatairesDiffusion::pour($diffusion)->liste();
            if ($personnes->isEmpty()) {
                throw ValidationException::withMessages(['cible' => 'Personne à prévenir : aucune adresse e-mail pour ce choix.']);
            }

            $diffusion->destinataires()->createMany($personnes->map(fn (array $personne): array => [...$personne, 'statut' => StatutEnvoi::EnAttente])->all());
            $diffusion->update(['statut' => StatutDiffusion::Envoyee, 'envoyee_le' => now()]);

            Notification::sendNow(User::query()->whereKey($personnes->pluck('user_id')->filter())->get(), new InformationEcole($diffusion));
            EnvoyerDiffusion::etaler($diffusion->destinataires()->orderBy('id')->pluck('id'));

            return $personnes->count();
        });

        JournalSecurite::noter('diffusion.envoyee', ['diffusion' => $diffusion->id, 'destinataires' => $nombre]);
        $duree = (int) ceil($nombre * EnvoyerDiffusion::INTERVALLE_SECONDES / 60);

        return response()->json([
            'data' => new DiffusionResource($diffusion->refresh()->loadCount(Diffusion::suivi())),
            'message' => $nombre > 1 ? "Envoi lancé à {$nombre} personnes, terminé dans environ {$duree} min." : 'Envoi lancé à une personne.',
        ]);
    }

    /**
     * Relance seulement les envois en échec.
     */
    public function relancer(Diffusion $diffusion): JsonResponse
    {
        $this->authorize('update', $diffusion);

        $nombre = DB::transaction(function () use ($diffusion): int {
            $echecs = $diffusion->destinataires()->where('statut', StatutEnvoi::Echec->value)->lockForUpdate()->pluck('id');
            $diffusion->destinataires()->whereKey($echecs)->update(['statut' => StatutEnvoi::EnAttente->value, 'erreur' => null]);
            EnvoyerDiffusion::etaler($echecs);

            return $echecs->count();
        });
        abort_if($nombre === 0, 409, 'Aucun envoi en échec.');

        return response()->json(['message' => $nombre > 1 ? "{$nombre} envois relancés." : 'Envoi relancé.']);
    }

    /**
     * « ?afficher=1 » ouvre un PDF ou une image dans le navigateur ; sinon le fichier se télécharge.
     */
    public function telechargerPiece(Request $request, PieceDiffusion $piece): StreamedResponse
    {
        $this->authorize('view', $piece->diffusion);
        abort_unless(Storage::disk(PieceDiffusion::DISQUE)->exists($piece->chemin), 404, 'Fichier introuvable.');

        return Storage::disk(PieceDiffusion::DISQUE)->response($piece->chemin, $piece->nom_original, [
            'Content-Type' => $piece->type_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $request->boolean('afficher') && $piece->peutSAfficher() ? 'inline' : 'attachment');
    }

    private function enregistrer(DiffusionRequest $request, Diffusion $diffusion): Diffusion
    {
        $champs = $request->safe()->only(['objet', 'sujet', 'seance_id', 'cible', 'equipe_accueil_id', 'niveau']);

        $diffusion->fill([
            ...$champs,
            'objet' => trim((string) ($champs['objet'] ?? '')) ?: null,
            'contenu' => NettoyeurHtml::nettoyer((string) $request->validated('contenu'), liens: true),
            'seance_id' => $champs['sujet'] === SujetDiffusion::Seance->value ? ($champs['seance_id'] ?? null) : null,
            'equipe_accueil_id' => $champs['equipe_accueil_id'] ?? null,
            'niveau' => in_array($champs['cible'], [CibleDiffusion::Membres->value, CibleDiffusion::Personnes->value], true) ? null : ($champs['niveau'] ?? null),
            'personnes' => $champs['cible'] === CibleDiffusion::Personnes->value
                ? DestinatairesDiffusion::choisies(array_map(fn (string $cle) => str_starts_with($cle, 'adresse:') ? 'adresse:'.mb_strtolower(trim(substr($cle, 8))) : $cle, (array) $request->validated('personnes')))->pluck('cle')->unique()->values()->all()
                : null,
        ])->save();

        $diffusion->pieces()->whereKeyNot((array) $request->validated('pieces_gardees'))->get()->each->delete();

        foreach ($request->file('pieces', []) as $fichier) {
            $extension = strtolower($fichier->getClientOriginalExtension() ?: (string) $fichier->extension());
            $diffusion->pieces()->create([
                'chemin' => $fichier->storeAs("diffusions/{$diffusion->id}", Str::uuid().'.'.$extension, PieceDiffusion::DISQUE),
                'nom_original' => mb_substr($fichier->getClientOriginalName(), -190),
                'type_mime' => $fichier->getMimeType() ?? 'application/octet-stream',
                'taille' => $fichier->getSize(),
            ]);
        }

        return $diffusion->load(['pieces', 'seance'])->loadCount(Diffusion::suivi());
    }

    private function verifierComplet(Diffusion $diffusion): void
    {
        if ($manques = $diffusion->manques()) {
            throw ValidationException::withMessages($manques);
        }
    }
}
