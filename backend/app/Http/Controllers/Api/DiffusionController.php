<?php

namespace App\Http\Controllers\Api;

use App\Enums\CanalDiffusion;
use App\Enums\CibleDiffusion;
use App\Enums\StatutDiffusion;
use App\Enums\StatutEnvoi;
use App\Enums\SujetDiffusion;
use App\Http\Controllers\Controller;
use App\Http\Requests\DiffusionRequest;
use App\Http\Resources\DiffusionResource;
use App\Jobs\EnvoyerDiffusion;
use App\Jobs\EnvoyerSmsDiffusion;
use App\Models\Diffusion;
use App\Models\Doctorant;
use App\Models\Passage;
use App\Models\PieceDiffusion;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\Canaux\Contrats\EnvoiSms;
use App\Notifications\Canaux\SmsImpossible;
use App\Notifications\InformationEcole;
use App\Support\DestinatairesDiffusion;
use App\Support\JournalSecurite;
use App\Support\NettoyeurHtml;
use App\Support\RythmeEnvoi;
use App\Support\Telephone;
use App\Support\TexteSms;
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
 * Messages de l'École (e-mail, SMS ou les deux) aux doctorants et aux membres d'équipe : brouillon, essai, envoi étalé, suivi par personne.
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
            ->when($recherche !== '', fn ($q) => $q->where(fn ($w) => $w->where('objet', 'like', "%{$recherche}%")->orWhere('texte_sms', 'like', "%{$recherche}%")))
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
            'canal' => ['nullable', Rule::enum(CanalDiffusion::class)],
            'equipe_accueil_id' => ['nullable', 'integer'],
            'niveau' => ['nullable', Rule::in(['D1', 'D2', 'D3', 'derogation'])],
        ]);

        return response()->json(['data' => (new DestinatairesDiffusion(
            CibleDiffusion::from($choix['cible']),
            isset($choix['equipe_accueil_id']) ? (int) $choix['equipe_accueil_id'] : null,
            $choix['niveau'] ?? null,
            canal: CanalDiffusion::from($choix['canal'] ?? 'email'),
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
            $trouvees = DestinatairesDiffusion::choisies($cles)->filter(DestinatairesDiffusion::joignable(...))->values();
        } elseif ($request->filled('doctorant')) {
            $id = Doctorant::query()->where('uuid', $request->string('doctorant')->toString())->value('id');
            $trouvees = DestinatairesDiffusion::choisies($id ? ["doctorant:{$id}"] : [])->filter(DestinatairesDiffusion::joignable(...));
        } else {
            $trouvees = mb_strlen($texte) < 2 ? collect() : DestinatairesDiffusion::rechercher(mb_substr($texte, 0, 100));
        }

        return response()->json(['data' => $trouvees
            ->map(fn (array $personne): array => array_intersect_key($personne, array_flip(['cle', 'type', 'nom', 'email', 'telephone', 'detail'])))->values()]);
    }

    /**
     * Liste d'adresses (et de numéros, si un SMS part) collée d'un coup : personnes reconnues, adresses fausses et doublons.
     */
    public function coller(Request $request): JsonResponse
    {
        $this->authorize('create', Diffusion::class);
        $donnees = $request->validate(
            ['texte' => ['required', 'string', 'max:60000'], 'canal' => ['required', Rule::enum(CanalDiffusion::class)]],
            ['texte.required' => 'Collez au moins une adresse.', 'texte.max' => 'Liste trop longue : 200 personnes au plus.'],
        );
        $canal = CanalDiffusion::from($donnees['canal']);
        $resultat = DestinatairesDiffusion::coller($donnees['texte'], $canal !== CanalDiffusion::Sms, $canal !== CanalDiffusion::Email);

        return response()->json([
            'data' => $resultat['personnes']->map(fn (array $personne): array => array_intersect_key($personne, array_flip(['cle', 'type', 'nom', 'email', 'telephone', 'detail'])))->values(),
            'refusees' => $resultat['refusees'],
            'doublons' => $resultat['doublons'],
        ]);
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

        return DestinatairesDiffusion::choisies($cles)->filter(DestinatairesDiffusion::joignable(...))->values();
    }

    public function show(Request $request, Diffusion $diffusion): DiffusionResource
    {
        $this->authorize('view', $diffusion);

        if ($request->user()->estSuperAdmin()) {
            $diffusion->load(['equipeAccueil', 'auteur', 'destinataires' => fn ($q) => $q
                ->orderByRaw("CASE WHEN statut = 'echec' OR statut_sms = 'echec' THEN 0 WHEN statut = 'en_attente' OR statut_sms = 'en_attente' THEN 1 ELSE 2 END")->orderBy('nom')]);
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
     * Envoie le message, tel qu'il sera reçu, à la seule personne connectée.
     */
    public function essai(Request $request, Diffusion $diffusion): JsonResponse
    {
        $this->authorize('update', $diffusion);
        $this->verifierComplet($diffusion);

        $moi = $request->user();
        $numero = $diffusion->canal->parSms()
            ? Telephone::mobile($moi->telephone) ?? throw ValidationException::withMessages(['texte_sms' => 'Ajoutez votre numéro de mobile dans « Mon compte » pour recevoir l\'essai.'])
            : null;

        try {
            if ($numero !== null) {
                app(EnvoiSms::class)->envoyer($numero, TexteSms::preparer((string) $diffusion->texte_sms));
            }
            if ($diffusion->canal->parEmail()) {
                Notification::route('mail', $moi->email)->notifyNow(new InformationEcole($diffusion, $moi->name, avecBouton: true, essai: true));
            }
        } catch (SmsImpossible $exception) {
            abort(503, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            abort(503, 'L\'essai n\'a pas pu partir. Réessayez dans quelques minutes.');
        }

        return response()->json(['message' => 'Essai envoyé à '.implode(' et ', array_filter([$diffusion->canal->parEmail() ? $moi->email : null, $numero])).'.']);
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
                throw ValidationException::withMessages(['cible' => 'Personne à prévenir : '.($diffusion->canal->parEmail() ? 'aucune adresse e-mail' : 'aucun numéro de mobile').' pour ce choix.']);
            }
            $this->verifierSolde($diffusion, $personnes->whereNotNull('telephone')->count());

            $diffusion->destinataires()->createMany($personnes->map(fn (array $personne): array => [
                ...$personne,
                'statut' => $personne['email'] === null ? null : StatutEnvoi::EnAttente,
                'statut_sms' => $personne['telephone'] === null ? null : StatutEnvoi::EnAttente,
            ])->all());
            $diffusion->update(['statut' => StatutDiffusion::Envoyee, 'envoyee_le' => now()]);

            Notification::sendNow(User::query()->whereKey($personnes->pluck('user_id')->filter())->get(), new InformationEcole($diffusion));
            EnvoyerDiffusion::etaler($diffusion->destinataires()->whereNotNull('email')->orderBy('id')->pluck('id'));
            EnvoyerSmsDiffusion::etaler($diffusion->destinataires()->whereNotNull('telephone')->orderBy('id')->pluck('id'));

            return $personnes->count();
        });

        JournalSecurite::noter('diffusion.envoyee', ['diffusion' => $diffusion->id, 'destinataires' => $nombre]);
        $diffusion->refresh()->loadCount(Diffusion::suivi());
        $duree = (int) ceil(max($diffusion->emails_count > 0 ? RythmeEnvoi::restant() : 0, $diffusion->sms_count * EnvoyerSmsDiffusion::INTERVALLE_SECONDES) / 60);

        return response()->json([
            'data' => new DiffusionResource($diffusion),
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

            $sms = $diffusion->destinataires()->where('statut_sms', StatutEnvoi::Echec->value)->lockForUpdate()->pluck('id');
            $this->verifierSolde($diffusion, $sms->count());
            $diffusion->destinataires()->whereKey($sms)->update(['statut_sms' => StatutEnvoi::EnAttente->value, 'erreur_sms' => null]);
            EnvoyerSmsDiffusion::etaler($sms);

            return $echecs->count() + $sms->count();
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
        $champs = $request->safe()->only(['canal', 'objet', 'sujet', 'seance_id', 'cible', 'equipe_accueil_id', 'niveau']);

        $diffusion->fill([
            ...$champs,
            'objet' => trim((string) ($champs['objet'] ?? '')) ?: null,
            'texte_sms' => trim((string) $request->validated('texte_sms')) ?: null,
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

    /**
     * Assez de SMS sur le compte pour tout le monde : sinon rien ne part, plutôt que de s'arrêter au milieu.
     */
    private function verifierSolde(Diffusion $diffusion, int $personnes): void
    {
        if ($personnes === 0) {
            return;
        }

        $necessaires = $personnes * TexteSms::nombre(TexteSms::preparer((string) $diffusion->texte_sms));
        $solde = app(EnvoiSms::class)->solde();

        if ($solde !== null && $solde < $necessaires) {
            throw ValidationException::withMessages(['texte_sms' => "Solde insuffisant : il faut {$necessaires} SMS, il en reste {$solde}. Rechargez votre compte mAPI."]);
        }
    }

    private function verifierComplet(Diffusion $diffusion): void
    {
        if ($manques = $diffusion->manques()) {
            throw ValidationException::withMessages($manques);
        }
    }
}
