<?php

namespace App\Http\Controllers\Api;

use App\Actions\DeplacerPassages;
use App\Actions\EnchainerSeances;
use App\Enums\AvisEvaluation;
use App\Enums\DecisionCandidature;
use App\Enums\FonctionMembre;
use App\Enums\StatutDoctorant;
use App\Enums\StatutSeance;
use App\Http\Controllers\Controller;
use App\Http\Requests\AffecterIntervenantsRequest;
use App\Http\Requests\CompleterDecisionCandidatRequest;
use App\Http\Requests\DeplacerPassagesRequest;
use App\Http\Requests\OrdreIntervenantsRequest;
use App\Http\Requests\PauseSeanceRequest;
use App\Http\Requests\RemplacerIntervenantRequest;
use App\Http\Requests\RetirerIntervenantRequest;
use App\Http\Requests\SeanceRequest;
use App\Http\Resources\SeanceResource;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\ConvocationIntervenant;
use App\Notifications\ConvocationPassage;
use App\Support\Disponibilites;
use App\Support\RythmeEnvoi;
use App\Support\SituationFinanciere;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Séances de communication : programmation des passages, modérateurs et jury sans double réservation,
 * règle de paiement soldé, convocations par e-mail et dans la plateforme.
 */
class SeanceController extends Controller
{
    public const RELATIONS = ['passages.doctorant.user', 'passages.doctorant.equipeAccueil', 'passages.doctorant.inscriptionCourante', 'passages.doctorant.derniereInscription', 'passages.intervenants.equipeAccueil', 'passages.procesVerbal'];

    /** Ce qui reste à faire sur une séance à venir. */
    private const ETATS = ['sans_passage', 'a_convoquer'];

    /**
     * Séances de la période demandée, avec les compteurs des deux périodes ; pour l'administration, aussi ce qui reste à faire
     * parmi les séances à venir non annulées (`etat` : `sans_passage`, ou `a_convoquer` quand des passages sont placés sans convocation).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Seance::class);
        $user = $request->user();
        $avenir = $request->input('periode', 'a_venir') === 'a_venir';
        $etat = $user->estSuperAdmin() && $avenir && in_array($request->input('etat'), self::ETATS, true) ? $request->input('etat') : null;

        $base = fn (): Builder => Seance::query()
            ->visiblesPour($user)
            ->when($request->filled('type'), fn (Builder $q) => $q->where('type', $request->input('type')));

        $seances = $base()
            ->withCount('passages')
            /* Un doctorant lit l'heure de son passage dès la liste ; la ressource ne garde que les passages qu'il a le droit de voir */
            ->when($user->estDoctorant(), fn (Builder $q) => $q->with(self::RELATIONS))
            ->when($avenir, fn (Builder $q) => $q->whereDate('date', '>=', today()), fn (Builder $q) => $q->whereDate('date', '<', today()))
            ->when($etat, fn (Builder $q) => $this->filtrerEtat($q, $etat))
            ->orderBy('date', $avenir ? 'asc' : 'desc')
            ->orderBy('heure_debut')
            ->paginate(20);

        $compteurs = [
            'a_venir' => $base()->whereDate('date', '>=', today())->count(),
            'passees' => $base()->whereDate('date', '<', today())->count(),
        ];
        if ($user->estSuperAdmin()) {
            foreach (self::ETATS as $cle) {
                $compteurs[$cle] = $this->filtrerEtat($base()->whereDate('date', '>=', today()), $cle)->count();
            }
        }

        return SeanceResource::collection($seances)->additional(['compteurs' => $compteurs]);
    }

    private function filtrerEtat(Builder $query, string $etat): Builder
    {
        return $etat === 'sans_passage'
            ? $query->where('statut', '!=', StatutSeance::Annulee->value)->whereDoesntHave('passages')
            : $query->where('statut', StatutSeance::Brouillon->value)->whereHas('passages');
    }

    public function store(SeanceRequest $request): JsonResponse
    {
        $seance = new Seance([
            ...$request->validated(),
            'pause' => $request->integer('pause'),
            'ecart_suite' => $request->filled('ecart_suite') ? $request->integer('ecart_suite') : 10,
            'exige_paiement_solde' => $request->boolean('exige_paiement_solde'),
            'statut' => StatutSeance::Brouillon,
            'cree_par' => $request->user()->id,
        ]);
        $this->caler($seance);
        $seance->save();

        return (new SeanceResource($seance->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(Seance $seance): SeanceResource
    {
        $this->authorize('view', $seance);

        return new SeanceResource($seance->load(self::RELATIONS));
    }

    /**
     * Un changement de date, d'heure de début, de durée ou de pause recalcule les horaires des passages.
     */
    public function update(SeanceRequest $request, Seance $seance): SeanceResource|JsonResponse
    {
        abort_unless($seance->estModifiable(), 409, 'Séance annulée.');
        $debut = $seance->commencement();
        $seance->fill([...$request->validated(), 'pause' => $request->integer('pause'), 'ecart_suite' => $request->filled('ecart_suite') ? $request->integer('ecart_suite') : $seance->ecart_suite]);
        $this->caler($seance);
        $horaires = $seance->isDirty(['date', 'duree_passage', 'pause']);
        /* Seule l'heure de début change : tout se décale, pauses comprises */
        $decalage = $horaires ? 0 : (int) $debut->diffInMinutes($seance->commencement(), false);

        try {
            DB::transaction(function () use ($seance, $horaires, $decalage): void {
                $enchainer = app(EnchainerSeances::class);
                $seance->save();
                if ($seance->wasChanged('type')) {
                    /* Décision déjà rendue : c'était bien la présentation d'un candidat, même admis depuis */
                    $seance->passages()->with('doctorant')->get()
                        ->each(fn (Passage $passage) => $passage->update(['cas_special' => $passage->decision === null && $seance->estCasSpecial($passage->doctorant)]));
                }
                if ($horaires) {
                    $this->replanifier($seance->refresh());
                } else {
                    $enchainer->decalerPassages($seance, null, $decalage);
                }
                $enchainer->suivantes($seance->refresh());
                $enchainer->verifier();
            });
        } catch (RuntimeException $exception) {
            return $this->refusConflits($exception);
        }

        return new SeanceResource($seance->load(self::RELATIONS));
    }

    /**
     * Supprimer une séance sans convocation ; sinon il faut l'annuler (les personnes ont été prévenues).
     */
    public function destroy(Seance $seance): Response|JsonResponse
    {
        $this->authorize('delete', $seance);

        if ($seance->convocations_envoyees_le) {
            return response()->json(['message' => 'Les convocations sont parties : annulez la séance plutôt que de la supprimer.'], 409);
        }

        if ($seance->passages()->whereHas('procesVerbal')->exists()) {
            return response()->json(['message' => 'Des PV d\'évaluation sont saisis pour cette séance : annulez-la plutôt que de la supprimer.'], 409);
        }

        $seance->delete();

        return response()->noContent();
    }

    public function annuler(Seance $seance): SeanceResource
    {
        $this->authorize('update', $seance);
        $seance->update(['statut' => StatutSeance::Annulee]);

        return new SeanceResource($seance->load(self::RELATIONS));
    }

    /**
     * Doctorants que l'on peut programmer : filtres par niveau, équipe, recherche ; chacun avec sa raison s'il ne peut pas.
     * Pour une présentation de projet : les candidats, ou avec `cas_special` les doctorants déjà inscrits.
     */
    public function candidats(Request $request, Seance $seance): JsonResponse
    {
        $this->authorize('update', $seance);
        $dejaProgrammes = $seance->passages()->pluck('doctorant_id')->all();
        $candidats = $seance->pourCandidats() && ! $request->boolean('cas_special');

        $doctorants = SituationFinanciere::avecTotaux(Doctorant::query())
            ->with(['equipeAccueil', 'inscriptionCourante', 'derniereInscription'])
            ->where('statut', $candidats ? StatutDoctorant::Candidat->value : StatutDoctorant::Actif->value)
            ->recherche($request->string('recherche')->trim()->toString())
            ->when($request->query('equipe') === 'exterieurs', fn (Builder $q) => $q->whereNull('equipe_accueil_id'))
            ->when($request->integer('equipe'), fn (Builder $q, int $equipe) => $q->where('equipe_accueil_id', $equipe))
            ->niveauCourant($candidats ? null : ($request->string('niveau')->toString() ?: null))
            ->orderBy('nom')->orderBy('prenoms')
            ->limit(300)
            ->get();

        return response()->json(['data' => $doctorants->map(fn (Doctorant $doctorant) => [
            'id' => $doctorant->uuid,
            'nom_complet' => $doctorant->nomComplet(),
            'matricule' => $doctorant->matricule,
            'niveau' => $doctorant->estCandidat() ? ($doctorant->decision_candidature?->libelle() ?? 'Candidat') : ($doctorant->niveauConnu() ?: null),
            'equipe' => $doctorant->equipeAccueil?->sigle,
            'sujet' => $doctorant->sujet_these,
            'deja_programme' => in_array($doctorant->id, $dejaProgrammes, true),
            'raison' => $seance->raisonInadmissible($doctorant),
        ])->values()]);
    }

    /**
     * Programme des doctorants à la suite des passages existants. Ceux qui ne peuvent pas passer sont listés avec la raison.
     */
    public function ajouterPassages(Request $request, Seance $seance): JsonResponse
    {
        $this->authorize('update', $seance);
        abort_unless($seance->estModifiable(), 409, 'Séance annulée.');
        $request->validate(['doctorants' => ['required', 'array', 'min:1', 'max:200'], 'doctorants.*' => ['string', 'distinct']], ['doctorants.required' => 'Choisissez au moins un doctorant.']);

        $doctorants = SituationFinanciere::avecTotaux(Doctorant::query())->whereIn('uuid', $request->input('doctorants'))->orderBy('nom')->orderBy('prenoms')->get();
        $dernier = $seance->passages()->reorder('fin', 'desc')->first();
        $prochain = $dernier ? $dernier->fin->addMinutes($seance->pause) : $seance->commencement();
        $ordre = (int) $seance->passages()->max('ordre');
        $ajoutes = 0;
        $refuses = [];

        try {
            DB::transaction(function () use ($doctorants, $seance, &$prochain, &$ordre, &$ajoutes, &$refuses): void {
                foreach ($doctorants as $doctorant) {
                    if ($seance->passages()->where('doctorant_id', $doctorant->id)->exists()) {
                        $refuses[] = ['doctorant' => $doctorant->nomComplet(), 'raison' => 'Déjà programmé dans cette séance.'];

                        continue;
                    }

                    if ($raison = $seance->raisonInadmissible($doctorant)) {
                        $refuses[] = ['doctorant' => $doctorant->nomComplet(), 'raison' => $raison];

                        continue;
                    }

                    $fin = $prochain->addMinutes($seance->duree_passage);
                    if (($occupe = Disponibilites::occupationsDoctorant($doctorant->id, $prochain, $fin))->isNotEmpty()) {
                        $refuses[] = ['doctorant' => $doctorant->nomComplet(), 'raison' => 'Déjà pris à cette heure : '.Disponibilites::decrire($occupe->first()).'.'];

                        continue;
                    }

                    $seance->passages()->create(['doctorant_id' => $doctorant->id, 'cas_special' => $seance->estCasSpecial($doctorant), 'debut' => $prochain, 'fin' => $fin, 'ordre' => ++$ordre]);
                    $prochain = $fin->addMinutes($seance->pause);
                    $ajoutes++;
                }
                $this->recalerSuite($seance);
            });
        } catch (RuntimeException $exception) {
            return $this->refusConflits($exception);
        }

        return response()->json([
            'data' => new SeanceResource($seance->refresh()->load(self::RELATIONS)),
            'ajoutes' => $ajoutes,
            'refuses' => $refuses,
            'message' => $ajoutes ? "{$ajoutes} doctorant(s) programmé(s)." : 'Aucun doctorant programmé.',
        ]);
    }

    /**
     * Modifie l'heure, la durée, le sujet ou la spécialité d'un passage ; refusé si le doctorant ou un intervenant est déjà pris.
     */
    public function modifierPassage(Request $request, Passage $passage): JsonResponse
    {
        $passage->loadMissing(['seance', 'doctorant', 'intervenants']);
        $seance = $passage->seance;
        $this->authorize('update', $seance);
        $donnees = $request->validate([
            'heure_debut' => ['required', 'date_format:H:i'],
            'duree' => ['required', 'integer', 'min:5', 'max:480'],
            'sujet' => ['nullable', 'string', 'max:500'],
            'specialite' => ['sometimes', 'nullable', 'string', 'max:190'],
        ], ['heure_debut.date_format' => 'Heure au format 09:30.']);

        $debut = CarbonImmutable::parse($seance->date->toDateString().' '.$donnees['heure_debut']);
        $fin = $debut->addMinutes((int) $donnees['duree']);
        $conflits = $this->conflitsPassage($passage, $debut, $fin);

        if ($conflits !== []) {
            return response()->json(['message' => 'Ce créneau est déjà pris.', 'conflits' => $conflits, 'errors' => ['heure_debut' => [$conflits[0]]]], 422);
        }

        try {
            DB::transaction(function () use ($passage, $debut, $fin, $donnees, $seance): void {
                $passage->update(['debut' => $debut, 'fin' => $fin, 'sujet' => $donnees['sujet'] ?? null, ...array_intersect_key($donnees, ['specialite' => true])]);
                $this->recalerSuite($seance);
            });
        } catch (RuntimeException $exception) {
            return $this->refusConflits($exception);
        }

        return response()->json(['data' => new SeanceResource($seance->refresh()->load(self::RELATIONS)), 'message' => 'Passage modifié.']);
    }

    /**
     * Pause après un passage (« Pause café », « Déjeuner ») : les passages suivants et les séances qui suivent se décalent.
     * Une durée de 0 retire la pause. Rien ne change si quelqu'un se retrouve pris ailleurs.
     */
    public function pause(PauseSeanceRequest $request, Passage $passage, EnchainerSeances $enchainer): JsonResponse
    {
        $seance = $passage->seance;
        abort_unless($seance->estModifiable(), 409, 'Séance annulée.');
        $suivant = $seance->passages()->reorder('debut')->whereKeyNot($passage->id)->where('debut', '>=', $passage->fin)->first();

        if ($suivant === null) {
            return response()->json(['message' => 'Après le dernier passage, il n\'y a rien à décaler.', 'errors' => ['duree' => ['Après le dernier passage, il n\'y a rien à décaler.']]], 422);
        }

        $duree = $request->integer('duree');

        try {
            DB::transaction(function () use ($enchainer, $passage, $suivant, $duree, $request, $seance): void {
                $enchainer->pause($passage, $suivant, $duree, $request->validated('libelle'));
                $enchainer->suivantes($seance->refresh());
                $enchainer->verifier();
            });
        } catch (RuntimeException $exception) {
            return $this->refusConflits($exception);
        }

        $nom = $seance->refresh()->pauses[$passage->fin->format('H:i')] ?? null;

        return response()->json([
            'data' => new SeanceResource($seance->load(self::RELATIONS)),
            'message' => $duree > 0
                ? 'Pause'.($nom !== null && $nom !== 'Pause' ? " « {$nom} »" : '')." de {$duree} min à {$passage->fin->format('H:i')} : la suite est décalée."
                : 'Pause retirée : la suite avance.',
        ]);
    }

    /**
     * Retire un passage ; avec `combler`, les suivants avancent d'une place.
     */
    public function supprimerPassage(Request $request, Passage $passage, DeplacerPassages $deplacer): JsonResponse
    {
        $seance = $passage->seance;
        $this->authorize('update', $seance);
        abort_if($passage->procesVerbal()->exists(), 409, 'Le PV d\'évaluation de ce passage est saisi : le passage ne peut plus être retiré.');
        abort_if($passage->estSoutenue(), 409, 'Le résultat de cette soutenance est saisi dans les évaluations : le passage ne peut plus être retiré.');

        try {
            DB::transaction(function () use ($request, $deplacer, $passage, $seance): void {
                $request->boolean('combler') ? $deplacer->retirer($passage) : $passage->delete();
                $this->recalerSuite($seance);
            });
        } catch (RuntimeException $exception) {
            return $this->refusConflits($exception);
        }

        return response()->json(['data' => new SeanceResource($seance->refresh()->load(self::RELATIONS)), 'message' => 'Passage retiré.']);
    }

    /**
     * Autres séances où placer un passage : à venir, non annulées, de même nature (une soutenance ne va qu'à une soutenance),
     * avec leurs places.
     */
    public function destinations(Seance $seance): JsonResponse
    {
        $this->authorize('update', $seance);
        $seances = Seance::query()->whereKeyNot($seance->id)->accueillent($seance)->with('passages.doctorant')->orderBy('date')->orderBy('heure_debut')->limit(50)->get();

        return response()->json(['data' => $seances->map(fn (Seance $autre): array => [
            'id' => $autre->id,
            'titre' => $autre->titre,
            'type_libelle' => $autre->type->libelle(),
            'date' => $autre->date->toDateString(),
            'heure_debut' => $autre->commencement()->format('H:i'),
            'passages' => $autre->passages->map(fn (Passage $passage): array => ['id' => $passage->id, 'heure_debut' => $passage->debut->format('H:i'), 'nom_complet' => $passage->doctorant->nomComplet()])->values(),
        ])]);
    }

    /**
     * Place un ou plusieurs passages à une autre heure ou dans une autre séance. Les suivants prennent les places libérées ;
     * les convocations déjà envoyées sont à renvoyer (jamais d'envoi automatique).
     */
    public function deplacerPassages(DeplacerPassagesRequest $request, Seance $seance, DeplacerPassages $deplacer): JsonResponse
    {
        $destination = $request->destination();
        abort_unless($seance->estModifiable(), 409, 'Séance annulée.');
        abort_unless($destination->is($seance) || Seance::query()->whereKey($destination->id)->accueillent($seance)->exists(), 422, 'Cette séance ne peut pas recevoir ces passages : choisissez une séance à venir du même genre.');
        $ids = array_map('intval', $request->validated('passages'));

        try {
            DB::transaction(function () use ($deplacer, $seance, $destination, $ids, $request): void {
                $deplacer->deplacer($seance, $destination, $ids, $request->filled('avant') ? $request->integer('avant') : null, ! $seance->estSoutenance() && $request->input('moderateurs', 'creneau') !== 'passage');
                $this->recalerSuite($seance, $destination);
            });
        } catch (RuntimeException $exception) {
            return $this->refusConflits($exception);
        }

        $places = Passage::query()->with('doctorant')->whereKey($ids)->orderBy('debut')->get();
        $jour = $destination->is($seance) ? '' : ' le '.$destination->date->format('d/m');
        $aReconvoquer = Passage::query()->with(['seance', 'intervenants'])->whereIn('seance_id', [$seance->id, $destination->id])->get()
            ->filter(fn (Passage $passage): bool => $passage->etatConvocation() === 'modifiee')->count();

        return response()->json([
            'data' => new SeanceResource($seance->refresh()->load(self::RELATIONS)),
            'a_reconvoquer' => $aReconvoquer,
            'message' => ($places->count() === 1 ? $places->first()->doctorant->nomComplet().' passe' : $places->count().' doctorants passent')
                .$jour.' à partir de '.$places->first()->debut->format('H:i').'.'
                .($aReconvoquer ? " {$aReconvoquer} personne(s) déjà convoquée(s) à prévenir de leur nouvel horaire." : ''),
        ]);
    }

    /**
     * Donne un nouvel ordre aux passages, aux mêmes heures (les pauses restent à leur place) ; sans ordre, remet tout bout à
     * bout depuis l'heure de début.
     */
    public function replanifierPassages(Request $request, Seance $seance, DeplacerPassages $deplacer): JsonResponse
    {
        $this->authorize('update', $seance);
        $request->validate(['ordre' => ['nullable', 'array'], 'ordre.*' => ['integer']]);

        try {
            DB::transaction(function () use ($request, $seance, $deplacer): void {
                $request->filled('ordre') ? $deplacer->reordonner($seance, $request->input('ordre')) : $this->replanifier($seance);
                $this->recalerSuite($seance);
            });
        } catch (RuntimeException $exception) {
            return $this->refusConflits($exception);
        }

        return response()->json(['data' => new SeanceResource($seance->refresh()->load(self::RELATIONS)), 'message' => $request->filled('ordre') ? 'Ordre modifié.' : 'Horaires recalculés.']);
    }

    /**
     * Personnes des équipes que l'on peut choisir comme modérateur ou jury, avec leurs indisponibilités
     * sur les créneaux des passages sélectionnés. Filtre `equipe` : l'id d'une équipe, ou « exterieurs ».
     */
    public function disponibilites(Request $request, Seance $seance): JsonResponse
    {
        $this->authorize('update', $seance);
        $request->validate(['passages' => ['required', 'array', 'min:1'], 'passages.*' => ['integer']]);
        $passages = $seance->passages()->with('intervenants')->whereIn('id', $request->input('passages'))->get();

        $membres = MembreEquipe::query()->with('equipeAccueil')
            ->when($request->query('equipe') === 'exterieurs', fn (Builder $q) => $q->whereNull('equipe_accueil_id'))
            ->when($request->integer('equipe'), fn (Builder $q, int $equipe) => $q->where('equipe_accueil_id', $equipe))
            ->orderByRaw("CASE fonction WHEN 'responsable' THEN 0 WHEN 'encadrant' THEN 1 ELSE 2 END")
            ->orderBy('nom')
            ->get();

        return response()->json(['data' => $membres->map(function (MembreEquipe $membre) use ($passages): array {
            $occupations = $passages->flatMap(fn (Passage $passage) => Disponibilites::occupationsMembre($membre->id, $passage->debut, $passage->fin, $passages->modelKeys()))
                ->unique('id')->map(fn (Passage $occupe) => Disponibilites::decrire($occupe))->values();

            return [
                'id' => $membre->id,
                'nom_avec_titre' => $membre->nomAvecTitre(),
                'fonction_libelle' => $membre->fonction->libelle(),
                'equipe' => $membre->equipeAccueil?->sigle,
                'email' => $membre->email,
                'deja_affecte' => $passages->filter(fn (Passage $p) => $p->intervenants->contains('id', $membre->id))->count(),
                'occupations' => $occupations,
            ];
        })->values()]);
    }

    /**
     * Affecte des personnes (modérateur ou jury) à un ou plusieurs passages. Tout est refusé si l'une d'elles est déjà prise.
     * Une personne saisie librement (`nouveau`) est ajoutée aux membres d'équipe, sauf si son adresse
     * e-mail y figure déjà : on reprend alors la personne connue. Rien n'est créé si l'affectation est refusée.
     */
    public function affecter(AffecterIntervenantsRequest $request, Seance $seance): JsonResponse
    {
        abort_unless($seance->estModifiable(), 409, 'Séance annulée.');
        $donnees = $request->validated();

        $passages = $seance->passages()->whereIn('id', $donnees['passages'])->get();
        $membres = MembreEquipe::query()->whereIn('id', $donnees['membres'] ?? [])->get();
        $nouveau = $donnees['nouveau'] ?? null;

        if ($nouveau !== null) {
            $existant = MembreEquipe::query()->whereRaw('lower(email) = ?', [$nouveau['email']])->first();

            if ($existant !== null) {
                $membres = $membres->push($existant)->unique('id')->values();
                $nouveau = null;
            }
        }

        $conflits = [];
        $aControler = $nouveau === null ? $membres : $membres->concat([new MembreEquipe(['titre' => $nouveau['titre'], 'nom' => $nouveau['nom']])]);

        foreach ($aControler as $membre) {
            if ($membre->exists) {
                foreach ($passages as $passage) {
                    foreach (Disponibilites::occupationsMembre($membre->id, $passage->debut, $passage->fin, $passages->modelKeys()) as $occupe) {
                        $conflits[] = $membre->nomAvecTitre().' est déjà pris : '.Disponibilites::decrire($occupe).'.';
                    }
                }
            }
            /* Deux passages choisis qui se chevauchent : la même personne ne peut pas tenir les deux. */
            foreach ($passages as $a) {
                foreach ($passages as $b) {
                    if ($a->id < $b->id && $a->debut < $b->fin && $a->fin > $b->debut) {
                        $conflits[] = $membre->nomAvecTitre().' ne peut pas être à deux passages en même temps ('.$a->debut->format('H:i').' et '.$b->debut->format('H:i').').';
                    }
                }
            }
        }

        if ($conflits !== []) {
            $conflits = array_values(array_unique($conflits));

            return response()->json(['message' => 'Personne non disponible sur ce créneau.', 'conflits' => $conflits, 'errors' => ['membres' => [$conflits[0]]]], 422);
        }

        DB::transaction(function () use ($passages, &$membres, $nouveau, $donnees): void {
            if ($nouveau !== null) {
                $membres->push(MembreEquipe::query()->create([
                    'equipe_accueil_id' => $nouveau['equipe_accueil_id'] ?? null,
                    'titre' => $nouveau['titre'],
                    'nom' => $nouveau['nom'],
                    'email' => $nouveau['email'],
                    'fonction' => FonctionMembre::Membre,
                ]));
            }

            foreach ($passages as $passage) {
                $presents = $passage->intervenants()->get();
                $rang = (int) $presents->max(fn (MembreEquipe $m): int => $m->pivot->ordre);
                foreach ($membres as $membre) {
                    $presents->contains('id', $membre->id)
                        ? $passage->intervenants()->updateExistingPivot($membre->id, ['role' => $donnees['role']])
                        : $passage->intervenants()->attach($membre->id, ['role' => $donnees['role'], 'ordre' => ++$rang]);
                }
            }
        });

        return response()->json([
            'data' => new SeanceResource($seance->refresh()->load(self::RELATIONS)),
            'message' => $membres->count().' personne(s) affectée(s) à '.$passages->count().' passage(s).'
                .($nouveau !== null ? ' '.$membres->last()->nomAvecTitre().' figure maintenant parmi les membres d\'équipe'.($membres->last()->equipeAccueil ? ' ('.$membres->last()->equipeAccueil->sigle.')' : '').'.' : ''),
        ]);
    }

    /**
     * Range les modérateurs (ou le jury) des passages choisis dans l'ordre donné ; ceux qui n'y figurent pas gardent
     * leur ordre, après. L'impression suit cet ordre. Rien n'est envoyé.
     */
    public function ordonnerIntervenants(OrdreIntervenantsRequest $request, Seance $seance): JsonResponse
    {
        abort_unless($seance->estModifiable(), 409, 'Séance annulée.');
        $voulu = array_flip(array_map('intval', $request->validated('membres')));
        $passages = $seance->passages()->with('intervenants')->whereIn('id', $request->validated('passages'))->get();

        DB::transaction(function () use ($passages, $voulu): void {
            foreach ($passages as $passage) {
                $passage->intervenants->values()
                    ->sortBy(fn (MembreEquipe $membre, int $rang): int => $voulu[$membre->id] ?? count($voulu) + $rang)
                    ->values()
                    ->each(fn (MembreEquipe $membre, int $rang) => $membre->pivot->ordre === $rang + 1
                        || $passage->intervenants()->updateExistingPivot($membre->id, ['ordre' => $rang + 1]));
            }
        });

        return response()->json([
            'data' => new SeanceResource($seance->refresh()->load(self::RELATIONS)),
            'message' => ($seance->estSoutenance() ? 'Ordre du jury enregistré' : 'Ordre des modérateurs enregistré')
                .($passages->count() > 1 ? ' sur '.$passages->count().' passages.' : '.'),
        ]);
    }

    /**
     * Remplace une personne par une autre sur les passages choisis, avec le même rôle. Là où la remplaçante intervient déjà,
     * l'ancienne est seulement retirée. Tout est refusé si la remplaçante est prise à l'une de ces heures ; les convoqués
     * concernés passent « À reconvoquer » (rien n'est envoyé).
     */
    public function remplacerIntervenant(RemplacerIntervenantRequest $request, Seance $seance): JsonResponse
    {
        abort_unless($seance->estModifiable(), 409, 'Séance annulée.');
        $ancien = MembreEquipe::query()->findOrFail($request->integer('ancien'));
        $membre = MembreEquipe::query()->findOrFail($request->integer('membre'));
        $passages = $seance->passages()->with('intervenants')->whereIn('id', $request->validated('passages'))->get();

        $conflits = $passages->flatMap(fn (Passage $passage) => Disponibilites::occupationsMembre($membre->id, $passage->debut, $passage->fin, $passages->modelKeys()))
            ->unique('id')->map(fn (Passage $occupe): string => $membre->nomAvecTitre().' est déjà pris : '.Disponibilites::decrire($occupe).'.')->values()->all();

        if ($conflits !== []) {
            return response()->json(['message' => 'Personne non disponible sur ce créneau.', 'conflits' => $conflits, 'errors' => ['membre' => [$conflits[0]]]], 422);
        }

        DB::transaction(function () use ($passages, $ancien, $membre): void {
            foreach ($passages as $passage) {
                $place = $passage->intervenants->firstWhere('id', $ancien->id)->pivot;
                $passage->intervenants()->detach($ancien->id);

                if (! $passage->intervenants->contains('id', $membre->id)) {
                    $passage->intervenants()->attach($membre->id, ['role' => $place->role, 'ordre' => $place->ordre]);
                }
            }
        });

        return response()->json([
            'data' => new SeanceResource($seance->refresh()->load(self::RELATIONS)),
            'message' => $membre->nomAvecTitre().' remplace '.$ancien->nomAvecTitre().' sur '.$passages->count().' passage'.($passages->count() > 1 ? 's' : '').'.',
        ]);
    }

    /**
     * Retire une personne de plusieurs passages à la fois (les passages cochés).
     */
    public function retirerDePassages(RetirerIntervenantRequest $request, Seance $seance): JsonResponse
    {
        abort_unless($seance->estModifiable(), 409, 'Séance annulée.');
        $membre = MembreEquipe::query()->findOrFail($request->integer('ancien'));
        $passages = $seance->passages()->whereIn('id', $request->validated('passages'))->get();
        DB::transaction(fn () => $passages->each(fn (Passage $passage) => $passage->intervenants()->detach($membre->id)));

        return response()->json([
            'data' => new SeanceResource($seance->refresh()->load(self::RELATIONS)),
            'message' => $membre->nomAvecTitre().' retiré de '.$passages->count().' passage'.($passages->count() > 1 ? 's' : '').'.',
        ]);
    }

    public function retirerIntervenant(Passage $passage, MembreEquipe $membre): JsonResponse
    {
        $seance = $passage->seance;
        $this->authorize('update', $seance);
        $passage->intervenants()->detach($membre->id);

        return response()->json(['data' => new SeanceResource($seance->refresh()->load(self::RELATIONS)), 'message' => 'Retiré du passage.']);
    }

    /**
     * Envoie les convocations, au choix :
     *  - « intelligent » (par défaut) : passages jamais convoqués, ou modifiés depuis l'envoi (horaire, lieu, sujet, modérateurs, jury) ;
     *  - « tous » : tous les passages ;
     *  - « passages » : seulement ceux de la liste (un par un ou une sélection).
     * Chaque doctorant concerné reçoit sa convocation (cloche et e-mail, avec son seul passage en PDF). Les modérateurs et le jury
     * ne sont prévenus que sur demande (`intervenants`) : chacun reçoit alors la liste complète de ses passages dans la séance
     * (e-mail, et cloche s'il a un compte avec la même adresse) ; ceux qui n'ont pas d'e-mail ne bloquent rien.
     */
    public function convoquer(Request $request, Seance $seance): JsonResponse
    {
        $this->authorize('update', $seance);
        abort_unless($seance->estModifiable(), 409, 'Séance annulée.');
        $donnees = $request->validate([
            'mode' => ['nullable', Rule::in(['intelligent', 'tous', 'passages'])],
            'passages' => ['required_if:mode,passages', 'array'],
            'passages.*' => ['integer'],
            'intervenants' => ['sometimes', 'boolean'],
        ], ['intervenants.boolean' => 'Dites par oui ou par non si les modérateurs sont prévenus.']);
        $mode = $donnees['mode'] ?? 'intelligent';

        $seance->load(['passages.doctorant.user', 'passages.doctorant.inscriptionCourante', 'passages.intervenants']);
        $seance->passages->each->setRelation('seance', $seance);
        $passages = match ($mode) {
            'tous' => $seance->passages,
            'passages' => $seance->passages->whereIn('id', $donnees['passages'] ?? [])->values(),
            default => $seance->passages->filter(fn (Passage $p) => $p->etatConvocation() !== 'a_jour')->values(),
        };

        if ($passages->isEmpty()) {
            return response()->json(['message' => $mode === 'intelligent' ? 'Tout le monde a déjà reçu une convocation à jour.' : 'Aucun passage à convoquer.'], 422);
        }

        /* Publiée d'abord : un e-mail peut partir aussitôt, et la séance doit déjà être visible */
        $seance->update(['statut' => StatutSeance::Publiee]);
        foreach ($passages as $passage) {
            $passage->doctorant->user?->notify((new ConvocationPassage($passage))->delay(['mail' => RythmeEnvoi::prochain()]));
        }

        $sansEmail = [];
        $intervenants = 0;
        $aPrevenir = $request->boolean('intervenants') ? $passages->flatMap(fn (Passage $p) => $p->intervenants)->unique('id') : collect();
        $aPrevenir->each(function (MembreEquipe $membre) use ($seance, &$sansEmail, &$intervenants): void {
            if (blank($membre->email)) {
                $sansEmail[] = $membre->nomAvecTitre();

                return;
            }

            $siens = $seance->passages->filter(fn (Passage $p) => $p->intervenants->contains('id', $membre->id))->values();
            $notification = (new ConvocationIntervenant($seance, $membre, $siens))->delay(['mail' => RythmeEnvoi::prochain()]);
            ($compte = User::query()->where('email', $membre->email)->first())
                ? $compte->notify($notification)
                : Notification::route('mail', $membre->email)->notify($notification);
            $intervenants++;
        });

        foreach ($passages as $passage) {
            $passage->forceFill(['convoque_le' => now(), 'convocation_empreinte' => $passage->empreinteConvocation()])->save();
        }
        $seance->update(['convocations_envoyees_le' => now()]);

        return response()->json([
            'data' => new SeanceResource($seance->refresh()->load(self::RELATIONS)),
            'message' => ($seance->type->convoque() ? 'Convocation' : 'Programme détaillé').' envoyé'.($seance->type->convoque() ? 'e' : '')." à {$passages->count()} ".($seance->pourCandidats() ? ($seance->aDesCasSpeciaux() ? 'personne(s)' : 'candidat(s)') : 'doctorant(s)')
                .($request->boolean('intervenants') ? " et {$intervenants} modérateur(s) ou membre(s) du jury" : '').', chacun avec son programme et le programme complet en PDF.'
                .(($duree = (int) ceil(RythmeEnvoi::restant() / 60)) > 1 ? " Les e-mails partent l'un après l'autre, terminé dans environ {$duree} min." : ''),
            'envoyes' => $passages->count(),
            'sans_email' => $sansEmail,
        ]);
    }

    /**
     * Décision du jury pour un candidat (présentation de projet de thèse) : admis, ajourné, non admis, ou rien.
     */
    public function decider(Request $request, Passage $passage): JsonResponse
    {
        $passage->loadMissing(['seance', 'doctorant']);
        $seance = $passage->seance;
        $this->authorize('update', $seance);
        abort_unless($passage->estCandidature(), 422, 'Les décisions se prennent lors des présentations de projet de thèse.');
        abort_unless($passage->doctorant->estCandidat(), 422, 'Ce candidat est déjà admis : la décision ne change plus.');
        $donnees = $request->validate([
            'decision' => ['nullable', Rule::enum(DecisionCandidature::class)],
            'avis_projet' => ['nullable', Rule::enum(AvisEvaluation::class)->except(AvisEvaluation::Ajourne)],
            'remarques_projet' => ['nullable', 'string', 'max:2000'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ], [
            'avis_projet.enum' => 'Choisissez « Validé », « Non validé » ou « Validé sous réserve ».',
            'remarques_projet.max' => 'Les remarques ne doivent pas dépasser 2000 caractères.',
        ]);
        $decidee = filled($donnees['decision'] ?? null);

        $passage->update([
            'decision' => $donnees['decision'] ?? null,
            'avis_projet' => $decidee ? ($donnees['avis_projet'] ?? null) : null,
            'remarques_projet' => $decidee ? ($donnees['remarques_projet'] ?? null) : null,
            'decision_observation' => $donnees['observation'] ?? null,
            'decision_notifiee_le' => null,
        ]);
        $passage->doctorant->update(['decision_candidature' => $donnees['decision'] ?? null]);

        return response()->json(['data' => new SeanceResource($seance->refresh()->load(self::RELATIONS)), 'message' => 'Décision enregistrée.']);
    }

    /**
     * Enregistrement automatique de l'évaluation d'un candidat, champ par champ : seuls les champs envoyés changent
     * (l'avis sur le projet peut précéder la décision). Une évaluation modifiée est à annoncer de nouveau.
     */
    public function completerDecision(CompleterDecisionCandidatRequest $request, Passage $passage): JsonResponse
    {
        $passage->loadMissing(['seance', 'doctorant']);
        abort_unless($passage->estCandidature(), 422, 'Les décisions se prennent lors des présentations de projet de thèse.');
        abort_unless($passage->doctorant->estCandidat(), 422, 'Ce candidat est déjà admis : la décision ne change plus.');
        $donnees = $request->validated();

        $passage->fill(collect($donnees)->mapWithKeys(fn (?string $valeur, string $champ): array => [
            $champ === 'observation' ? 'decision_observation' : $champ => is_string($valeur) && trim($valeur) === '' ? null : $valeur,
        ])->all());
        if ($passage->isDirty()) {
            $passage->decision_notifiee_le = null;
            $passage->save();
        }
        if (array_key_exists('decision', $donnees)) {
            $passage->doctorant->update(['decision_candidature' => $passage->decision]);
        }

        return response()->json(['message' => 'Évaluation enregistrée.', 'decision' => $passage->decision?->value]);
    }

    /**
     * Remet les passages bout à bout depuis le début de la séance. Lève une exception listant les conflits.
     */
    private function replanifier(Seance $seance): void
    {
        $passages = $seance->passages()->with(['doctorant', 'intervenants'])->reorder('ordre')->orderBy('debut')->get();
        $prochain = $seance->commencement();
        $conflits = [];
        $seance->update(['pauses' => null]);

        foreach ($passages as $passage) {
            $fin = $prochain->addMinutes($seance->duree_passage);
            $conflits = [...$conflits, ...$this->conflitsPassage($passage, $prochain, $fin, $passages->modelKeys())];
            $passage->update(['debut' => $prochain, 'fin' => $fin]);
            $prochain = $fin->addMinutes($seance->pause);
        }

        if (isset($fin) && $fin->toDateString() !== $seance->date->toDateString()) {
            array_unshift($conflits, ($seance->pause > 0 ? "Avec {$seance->pause} min d'écart après chaque passage, le dernier" : 'Le dernier passage')
                .' finirait le '.$fin->format('d/m \à H:i').' : la séance doit finir le jour même.'
                .($seance->pause > 0 ? ' Pour un déjeuner, gardez un petit écart et ajoutez une pause après un passage.' : ''));
        }

        if ($conflits !== []) {
            throw new RuntimeException(json_encode(array_values(array_unique($conflits)), JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * Conflits pour le doctorant et les intervenants d'un passage placé sur [début, fin[.
     *
     * @param  array<int, int>  $sauf  passages de la même séance à ignorer (en cours de replanification)
     * @return array<int, string>
     */
    private function conflitsPassage(Passage $passage, CarbonImmutable $debut, CarbonImmutable $fin, array $sauf = []): array
    {
        $sauf = [...$sauf, $passage->id];
        $conflits = Disponibilites::occupationsDoctorant($passage->doctorant_id, $debut, $fin, $sauf)
            ->map(fn (Passage $occupe) => $passage->doctorant->nomComplet().' est déjà pris : '.Disponibilites::decrire($occupe).'.')->all();

        foreach ($passage->intervenants as $membre) {
            foreach (Disponibilites::occupationsMembre($membre->id, $debut, $fin, $sauf) as $occupe) {
                $conflits[] = $membre->nomAvecTitre().' est déjà pris : '.Disponibilites::decrire($occupe).'.';
            }
        }

        return $conflits;
    }

    /**
     * Une séance qui suit une autre commence `ecart_suite` minutes après la fin de son dernier passage.
     */
    private function caler(Seance $seance): void
    {
        if ($seance->suit_seance_id !== null && ($precedente = Seance::query()->find($seance->suit_seance_id)) !== null) {
            $seance->heure_debut = $precedente->finPrevue()->addMinutes($seance->ecart_suite)->format('H:i');
        }
    }

    /**
     * Après un changement de passages : les séances qui suivent se recalent ; tout est refusé au moindre conflit.
     */
    private function recalerSuite(Seance ...$seances): void
    {
        $enchainer = app(EnchainerSeances::class);
        foreach ($seances as $seance) {
            $enchainer->suivantes($seance->refresh());
        }
        $enchainer->verifier();
    }

    /**
     * Séances du même jour après lesquelles une séance peut commencer, avec l'heure de fin de leur dernier passage.
     */
    public function memeJour(Request $request): JsonResponse
    {
        $this->authorize('create', Seance::class);
        $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'sauf' => ['nullable', 'integer']]);

        $seances = Seance::query()->with('suivante')->whereDate('date', $request->input('date'))->where('statut', '!=', StatutSeance::Annulee->value)
            ->when($request->integer('sauf'), fn (Builder $q, int $sauf) => $q->whereKeyNot($sauf))->orderBy('heure_debut')->get();

        return response()->json(['data' => $seances->map(fn (Seance $seance): array => [
            'id' => $seance->id,
            'titre' => $seance->titre,
            'lieu' => $seance->lieu,
            'heure_debut' => $seance->commencement()->format('H:i'),
            'heure_fin' => $seance->finPrevue()->format('H:i'),
            'suivie_par' => $seance->suivante?->id,
        ])->values()]);
    }

    private function refusConflits(RuntimeException $exception): JsonResponse
    {
        $conflits = json_decode($exception->getMessage(), true) ?: [$exception->getMessage()];

        return response()->json(['message' => 'Les nouveaux horaires créent des conflits : rien n\'a été changé.', 'conflits' => $conflits], 422);
    }
}
