<?php

namespace App\Http\Controllers\Api;

use App\Actions\DelivrerActesEvaluation;
use App\Actions\RenvoyerAdmission;
use App\Enums\DecisionCandidature;
use App\Enums\TypeSeance;
use App\Http\Controllers\Controller;
use App\Http\Requests\EssaiEvaluationRequest;
use App\Http\Requests\NotifierEvaluationsRequest;
use App\Http\Requests\ReglerEnvoiResultatsRequest;
use App\Http\Requests\RenvoyerCandidaturesRequest;
use App\Http\Resources\CandidatureResource;
use App\Http\Resources\EvaluationResource;
use App\Http\Resources\SoutenanceEvaluationResource;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\ResultatEvaluation;
use App\Notifications\ResultatEvaluationDirecteur;
use App\Support\DirecteurThese;
use App\Support\EnvoiResultats;
use App\Support\FichesResultat;
use App\Support\FichierWord;
use App\Support\GenerateurPdfActes;
use App\Support\LettresAdmission;
use App\Support\ListeCandidats;
use App\Support\RythmeEnvoi;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Évaluations saisies (PV) : suivi par la scolarité et envoi du résultat aux doctorants.
 * Onglets : à notifier (jamais envoyé ou modifié depuis), notifiés, suites en attente.
 */
class EvaluationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('create', ProcesVerbal::class);
        $onglet = $request->string('onglet')->toString();

        $filtree = $this->requeteFiltree($request);
        $page = $this->dansOnglet(clone $filtree, $onglet)
            ->with(['doctorant.equipeAccueil', 'doctorant.inscriptions.anneeUniversitaire', 'passage.seance'])
            ->orderByDesc('evalue_le')
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('par_page', 20), 5), 100))
            ->withQueryString();

        return EvaluationResource::collection($page)->additional(['compteurs' => [
            'a_notifier' => (clone $filtree)->aNotifier()->count(),
            'notifies' => (clone $filtree)->notifies()->count(),
            'suites' => (clone $filtree)->avecSuites()->count(),
            'candidatures' => Passage::query()->candidaturesASuivre()->count(),
            'soutenances' => Passage::query()->soutenancesAEvaluer()->count(),
        ], 'envoi' => EnvoiResultats::etat()])->response();
    }

    /**
     * Bloque l'envoi des résultats pendant les évaluations, ou l'autorise de nouveau.
     */
    public function reglerEnvoi(ReglerEnvoiResultatsRequest $request): JsonResponse
    {
        $bloque = $request->boolean('bloque');
        EnvoiResultats::regler($bloque, $request->user());

        return response()->json([
            'data' => EnvoiResultats::etat(),
            'message' => $bloque ? 'Envoi des résultats bloqué : personne ne peut notifier.' : 'Envoi des résultats autorisé.',
        ]);
    }

    /**
     * Nombre de résultats à envoyer, pour la pastille du menu.
     */
    public function compte(): JsonResponse
    {
        $this->authorize('create', ProcesVerbal::class);

        return response()->json(['data' => [
            'a_notifier' => ProcesVerbal::query()->aNotifier()->count(),
            'candidatures' => Passage::query()->candidaturesASuivre()->count(),
            'soutenances' => Passage::query()->soutenancesAEvaluer()->count(),
        ]]);
    }

    /**
     * Séances qui ont des évaluations, les plus récentes d'abord, avec leurs doctorants par niveau : choix de la liste à exporter
     * (ListeDoctorants::deEvaluations). « id » 0 : évalués hors séance, à la fin.
     */
    public function seances(): JsonResponse
    {
        $this->authorize('create', ProcesVerbal::class);

        $evaluations = ProcesVerbal::query()->select(['id', 'passage_id', 'niveau', 'evalue_le'])->with('passage:id,seance_id')->get()
            ->groupBy(fn (ProcesVerbal $pv): int => (int) $pv->passage?->seance_id);
        $seances = Seance::query()->withCount('passages')->whereKey($evaluations->keys())->get()->keyBy('id');

        return response()->json(['data' => $evaluations->map(function (Collection $pvs, int $id) use ($seances): array {
            $seance = $seances->get($id);

            return [
                'id' => $id,
                'titre' => $seance?->titre ?? 'Évalués hors séance',
                'dates' => $pvs->map(fn (ProcesVerbal $pv): string => $pv->evalue_le->toDateString())->unique()->sort()->values(),
                'niveaux' => $pvs->countBy('niveau')->sortKeys(),
                'programmes' => $seance?->passages_count,
                'retardataires' => (bool) $seance?->pourRetardataires(),
                'avancement' => $seance?->type === TypeSeance::EtatAvancement,
            ];
        })->sortBy(fn (array $seance): array => [$seance['id'] === 0 ? 1 : 0, -(int) str_replace('-', '', $seance['dates']->last()), -$seance['id']])->values()]);
    }

    /**
     * Candidats passés devant le jury d'une présentation de projet : à suivre (décision à saisir, à appliquer
     * ou à annoncer) ou suivies. Les plus récentes séances d'abord, dans l'ordre du programme.
     */
    public function candidatures(Request $request): JsonResponse
    {
        $this->authorize('create', ProcesVerbal::class);
        $recherche = $this->rechercheCandidat($request);

        $page = $this->candidaturesSuivies($request)
            ->with(['seance', 'doctorant.equipeAccueil', 'intervenants'])
            ->orderByDesc(Seance::query()->select('date')->whereColumn('seances.id', 'passages.seance_id'))
            ->orderBy('debut')
            ->orderBy('id')
            ->paginate(min(max($request->integer('par_page', 20), 5), 100))
            ->withQueryString();

        return CandidatureResource::collection($page)->additional(['compteurs' => [
            'a_evaluer' => Passage::query()->tap($recherche)->candidaturesAEvaluer()->count(),
            'a_traiter' => Passage::query()->tap($recherche)->candidaturesATraiter()->count(),
            'envoyees' => Passage::query()->tap($recherche)->candidaturesSuivies()->count(),
        ]])->response();
    }

    /**
     * Fiches d'évaluation remplies avec le résultat des doctorants, une par page, en PDF ou en Word : PV choisis (`ids`),
     * ou tous ceux de l'onglet avec ses filtres (`tous`). Par date puis dans l'ordre du programme.
     */
    public function exporterDoctorants(Request $request, string $format): Response|StreamedResponse
    {
        $this->authorize('create', ProcesVerbal::class);
        $this->verifierChoix($request);

        $requete = $request->boolean('tous')
            ? $this->dansOnglet($this->requeteFiltree($request), $request->string('onglet')->toString())
            : ProcesVerbal::query()->whereKey($request->input('ids'));
        $this->verifierNombre($requete);

        $pvs = $requete->with(['doctorant.equipeAccueil', 'passage.seance', 'passage.intervenants'])->get()
            ->sortBy(fn (ProcesVerbal $pv): array => [$pv->evalue_le->toDateString(), $pv->passage?->debut->toDateTimeString() ?? '9999', mb_strtolower($pv->doctorant->nomComplet())])
            ->values();

        return $this->fichesResultat($pvs, 'doctorants', $format);
    }

    /**
     * Les mêmes fiches pour les candidats dont le jury a rendu sa décision : présentations choisies (`ids`) ou tout l'onglet (`tous`).
     */
    public function exporterCandidats(Request $request, string $format): Response|StreamedResponse
    {
        $this->authorize('create', ProcesVerbal::class);
        $this->verifierChoix($request);

        $requete = ($request->boolean('tous') ? $this->candidaturesSuivies($request) : Passage::query()->candidatures()->whereKey($request->input('ids')))
            ->whereNotNull('decision');
        $this->verifierNombre($requete);

        return $this->fichesResultat($requete->with(['doctorant.equipeAccueil', 'seance', 'intervenants'])->orderBy('debut')->orderBy('id')->get(), 'candidats', $format);
    }

    /**
     * Liste des candidats en PDF (N°, référence du dossier, nom et prénom(s)), par ordre alphabétique :
     * présentations choisies (`ids`) ou tout l'onglet (`tous`) (ListeCandidats).
     */
    public function exporterListeCandidats(Request $request): Response
    {
        $this->authorize('create', ProcesVerbal::class);
        $this->verifierChoix($request);

        $requete = $request->boolean('tous') ? $this->candidaturesSuivies($request) : Passage::query()->candidatures()->whereKey($request->input('ids'));
        abort_if((clone $requete)->count() === 0, 404, 'Aucun candidat dans ce choix.');
        abort_if((clone $requete)->count() > FichesResultat::MAX, 422, 'Plus de '.FichesResultat::MAX.' candidats : filtrez la liste avant d\'exporter.');

        $liste = ListeCandidats::pour($requete->with('doctorant')->get());

        return response($liste->pdf(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$liste->nomFichier().'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Lettres d'admission en première année des candidats admis : présentations choisies (`ids`) ou tout l'onglet (`tous`).
     * Lettre délivrée si le candidat est déjà admis, sinon le modèle rempli, à signer (LettresAdmission).
     */
    public function exporterLettresAdmission(Request $request, string $format): Response|StreamedResponse
    {
        $this->authorize('create', ProcesVerbal::class);
        $this->verifierChoix($request);

        $requete = ($request->boolean('tous') ? $this->candidaturesSuivies($request) : Passage::query()->candidatures()->whereKey($request->input('ids')))
            ->where('decision', DecisionCandidature::Admis->value);
        abort_if((clone $requete)->count() === 0, 404, 'Aucun candidat admis dans ce choix.');
        abort_if((clone $requete)->count() > FichesResultat::MAX, 422, 'Plus de '.FichesResultat::MAX.' lettres : filtrez la liste avant d\'exporter.');

        $passages = $requete->with(['doctorant.equipeAccueil', 'seance'])->orderBy('debut')->orderBy('id')->get();
        $actes = LettresAdmission::actes($passages);
        abort_if($actes->isEmpty(), 422, "Le modèle de la lettre d'admission est désactivé (Actes > Modèles).");
        $nom = LettresAdmission::nomFichier($passages, $actes->count(), $format);

        return $format === 'docx'
            ? FichierWord::envoyer(LettresAdmission::word($actes), $nom)
            : response(GenerateurPdfActes::generer($actes), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$nom.'"',
                'Cache-Control' => 'private, no-store',
            ]);
    }

    /**
     * Soutenances déjà tenues : à évaluer (mention à saisir d'après le PV du jury) ou évaluées. Les plus récentes d'abord.
     */
    public function soutenances(Request $request): JsonResponse
    {
        $this->authorize('create', ProcesVerbal::class);
        $evaluees = $request->string('suivi')->toString() === 'evaluees';
        $terme = trim($request->string('recherche')->toString());
        $requete = fn (): Builder => Passage::query()->when($terme !== '', fn (Builder $q) => $q->whereHas('doctorant', fn (Builder $d) => $d->recherche($terme)));

        $page = $requete()
            ->tap(fn (Builder $q) => $evaluees ? $q->soutenancesTenues()->whereNotNull('mention') : $q->soutenancesAEvaluer())
            ->with(['seance', 'doctorant.equipeAccueil', 'intervenants'])
            ->orderByDesc('debut')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return SoutenanceEvaluationResource::collection($page)->additional(['compteurs' => [
            'a_evaluer' => $requete()->soutenancesAEvaluer()->count(),
            'evaluees' => $requete()->soutenancesTenues()->whereNotNull('mention')->count(),
        ]])->response();
    }

    /**
     * Renvoie, à tout moment, l'e-mail déjà envoyé aux candidats choisis : décision aux ajournés et non admis
     * informés, e-mail d'admission (attestation, fiche, documents) aux admis devenus doctorants.
     */
    public function renvoyerCandidatures(RenvoyerCandidaturesRequest $request, RenvoyerAdmission $renvoyerAdmission): JsonResponse
    {
        $passages = Passage::query()->candidatures()
            ->whereIn('id', $request->validated('passages'))
            ->with(['seance', 'doctorant.user', 'doctorant.equipeAccueil', 'intervenants'])
            ->get()
            ->sortBy(fn (Passage $p) => mb_strtolower($p->doctorant->nom.' '.$p->doctorant->prenoms))
            ->values();

        $renvoyes = 0;
        $refus = [];
        foreach ($passages as $passage) {
            $renvoi = $passage->renvoi();
            if ($renvoi === null) {
                $refus[] = ['doctorant' => $passage->doctorant->nomComplet(), 'raison' => $passage->raisonSansRenvoi()];

                continue;
            }
            $renvoi === 'admission' ? $renvoyerAdmission($passage, $request->user()) : $passage->informerDecision();
            $renvoyes++;
        }

        return response()->json([
            'renvoyes' => $renvoyes,
            'refus' => $refus,
            'message' => match (true) {
                $renvoyes === 0 => 'Rien à renvoyer : aucun e-mail n\'a encore été envoyé à ces candidats.',
                $renvoyes === 1 => 'E-mail renvoyé à 1 candidat.',
                default => "E-mails renvoyés à {$renvoyes} candidats.",
            },
        ], $renvoyes > 0 ? 200 : 422);
    }

    /**
     * Pour le dialogue d'envoi : chaque doctorant choisi, son adresse, et l'e-mail de son directeur s'il est connu.
     */
    public function destinataires(Request $request): JsonResponse
    {
        $this->authorize('create', ProcesVerbal::class);
        $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer', 'exists:proces_verbaux,id']]);

        $pvs = ProcesVerbal::query()->with('doctorant.user')->whereKey($request->input('ids'))->orderBy('id')->get();

        return response()->json(['data' => $pvs->map(fn (ProcesVerbal $pv): array => [
            'id' => $pv->id,
            'doctorant' => $pv->doctorant->nomComplet(),
            'email' => $pv->doctorant->user?->email,
            'compte_actif' => (bool) $pv->doctorant->user?->actif,
            'directeur' => $pv->doctorant->directeur_these,
            'directeur_email' => DirecteurThese::trouver($pv->doctorant->directeur_these)?->email,
        ])->values()]);
    }

    /**
     * Envoie le résultat à chaque doctorant choisi (cloche et e-mail, fiche d'évaluation signée)
     * et, si demandé, au directeur en copie.
     * Un directeur saisi dans le dialogue rejoint le répertoire des membres d'équipe.
     */
    public function notifier(NotifierEvaluationsRequest $request, DelivrerActesEvaluation $delivrerActes): JsonResponse
    {
        abort_if(EnvoiResultats::estBloque(), 423, EnvoiResultats::MESSAGE);
        $copie = $request->boolean('directeur_en_copie');
        $message = filled($request->validated('message')) ? trim($request->validated('message')) : null;
        $directeurs = 0;

        $autres = 0;
        foreach ($request->pvs() as $pv) {
            $fiche = $delivrerActes($pv, $request->user());
            $compte = $pv->doctorant->user;
            $adresse = $request->autreAdresse($pv);
            if ($adresse === null) {
                $compte?->notify((new ResultatEvaluation($pv, $message, $fiche))->delay(['mail' => RythmeEnvoi::prochain()]));
            } else {
                /* Adresse saisie par la scolarité : l'e-mail part là seulement, sans cloche sur le compte du doctorant (demandé par l'utilisateur) */
                Notification::route('mail', $adresse)->notify((new ResultatEvaluation($pv, $message, $fiche, $adresse))->delay(['mail' => RythmeEnvoi::prochain()]));
                $autres++;
            }

            $email = $copie && filled($pv->doctorant->directeur_these) ? $request->emailDirecteur($pv->doctorant->directeur_these) : null;
            if ($email !== null) {
                $this->retenirDirecteur($pv->doctorant->directeur_these, $email, $pv->doctorant->equipe_accueil_id);
                $notification = (new ResultatEvaluationDirecteur($pv, $pv->doctorant->directeur_these, $message, $fiche))->delay(['mail' => RythmeEnvoi::prochain()]);
                ($compte = User::query()->where('email', $email)->first())
                    ? $compte->notify($notification)
                    : Notification::route('mail', $email)->notify($notification);
                $directeurs++;
            }

            $pv->update([
                'resultat_notifie_le' => now(),
                'resultat_notifie_par' => $request->user()->id,
                'directeur_en_copie' => $email !== null,
                'resultat_a_renvoyer' => false,
            ]);
        }

        $doctorants = $request->pvs()->count();

        return response()->json([
            'message' => "Résultat envoyé à {$doctorants} doctorant".($doctorants > 1 ? 's' : '')
                .($directeurs > 0 ? ", avec {$directeurs} directeur".($directeurs > 1 ? 's' : '').' en copie' : '')
                .($autres > 0 ? ($autres > 1 ? " ({$autres} à une autre adresse)" : ' (à une autre adresse)') : '').'.',
            'envoyes' => $doctorants,
            'directeurs' => $directeurs,
            'autres_adresses' => $autres,
        ]);
    }

    /**
     * Essai : l'e-mail du résultat et sa fiche, à l'adresse de la scolarité seulement. Rien n'est noté sur l'évaluation, aucun acte
     * n'est délivré et le doctorant ne voit rien : permis aussi quand l'envoi des résultats est bloqué.
     */
    public function essai(EssaiEvaluationRequest $request, DelivrerActesEvaluation $actes): JsonResponse
    {
        $pv = $request->pv();
        $message = filled($request->validated('message')) ? trim($request->validated('message')) : null;

        try {
            Notification::route('mail', $request->adresse())
                ->notifyNow(new ResultatEvaluation($pv, $message, $actes->apercu($pv), $request->adresse(), essai: true));
        } catch (Throwable $exception) {
            report($exception);
            abort(503, 'L\'essai n\'a pas pu partir. Réessayez dans quelques minutes.');
        }

        return response()->json(['message' => "Essai envoyé à {$request->adresse()} seulement, pas à {$pv->doctorant->nomComplet()}."]);
    }

    /**
     * Le directeur reçoit l'e-mail saisi : complété dans le répertoire s'il y est sans adresse, ajouté sinon.
     */
    private function retenirDirecteur(string $directeur, string $email, ?int $equipe): void
    {
        $membre = DirecteurThese::trouver($directeur);

        if ($membre !== null) {
            if (blank($membre->email)) {
                $membre->update(['email' => $email]);
            }

            return;
        }

        MembreEquipe::reprendreOuCreer([...DirecteurThese::decouper($directeur), 'email' => $email, 'equipe_accueil_id' => $equipe]);
    }

    private function verifierChoix(Request $request): void
    {
        if (! $request->boolean('tous')) {
            $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.FichesResultat::MAX], 'ids.*' => ['integer']]);
        }
    }

    /**
     * @param  Builder<ProcesVerbal>|Builder<Passage>  $requete
     */
    private function verifierNombre(Builder $requete): void
    {
        $nombre = (clone $requete)->count();
        abort_if($nombre === 0, 404, 'Aucune évaluation à exporter.');
        abort_if($nombre > FichesResultat::MAX, 422, 'Plus de '.FichesResultat::MAX.' fiches : filtrez la liste avant d\'exporter.');
    }

    /**
     * @param  Collection<int, ProcesVerbal>|Collection<int, Passage>  $sources
     */
    private function fichesResultat(Collection $sources, string $groupe, string $format): Response|StreamedResponse
    {
        $nom = FichesResultat::nomFichier($sources, $groupe, $format);

        return $format === 'docx'
            ? FichierWord::envoyer(FichesResultat::word($sources), $nom)
            : response(FichesResultat::pdf($sources), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$nom.'"',
                'Cache-Control' => 'private, no-store',
            ]);
    }

    /**
     * @param  Builder<ProcesVerbal>  $requete
     * @return Builder<ProcesVerbal>
     */
    private function dansOnglet(Builder $requete, string $onglet): Builder
    {
        return $requete->tap(fn (Builder $q) => match ($onglet) {
            'notifies' => $q->notifies(),
            'suites' => $q->avecSuites(),
            default => $q->aNotifier(),
        });
    }

    /**
     * Candidatures de l'onglet demandé (à évaluer, à traiter ou envoyées), avec la recherche.
     *
     * @return Builder<Passage>
     */
    private function candidaturesSuivies(Request $request): Builder
    {
        return Passage::query()
            ->tap($this->rechercheCandidat($request))
            ->tap(fn (Builder $q) => match ($request->string('suivi')->toString()) {
                'a_traiter' => $q->candidaturesATraiter(),
                'envoyees' => $q->candidaturesSuivies(),
                default => $q->candidaturesAEvaluer(),
            });
    }

    /**
     * @return Closure(Builder<Passage>): Builder<Passage>
     */
    private function rechercheCandidat(Request $request): Closure
    {
        $terme = trim($request->string('recherche')->toString());

        return fn (Builder $q) => $q->when($terme !== '', fn (Builder $q) => $q->whereHas('doctorant', fn (Builder $d) => $d->where(fn (Builder $w) => $w
            ->where('nom', 'like', "%{$terme}%")->orWhere('prenoms', 'like', "%{$terme}%")->orWhere('matricule', 'like', "%{$terme}%"))));
    }

    /**
     * Filtres communs aux trois onglets : recherche (nom, prénoms, matricule), équipe, niveau, avis du comité, admis.
     *
     * @return Builder<ProcesVerbal>
     */
    private function requeteFiltree(Request $request): Builder
    {
        $terme = trim($request->string('recherche')->toString());

        return ProcesVerbal::query()
            ->when($terme !== '', fn (Builder $q) => $q->whereHas('doctorant', fn (Builder $d) => $d->where(fn (Builder $w) => $w
                ->where('nom', 'like', "%{$terme}%")->orWhere('prenoms', 'like', "%{$terme}%")->orWhere('matricule', 'like', "%{$terme}%"))))
            ->when($request->filled('equipe'), fn (Builder $q) => $q->whereHas('doctorant', fn (Builder $d) => $d->where('equipe_accueil_id', $request->integer('equipe'))))
            ->when(in_array($request->string('niveau')->toString(), ['D1', 'D2', 'D3'], true), fn (Builder $q) => $q->where('niveau', $request->string('niveau')->toString()))
            ->when($request->filled('avis'), fn (Builder $q) => $q->where('avis_comite', $request->string('avis')->toString()))
            ->when($request->string('admis')->toString() === 'oui', fn (Builder $q) => $q->where('admis', true))
            ->when($request->string('admis')->toString() === 'non', fn (Builder $q) => $q->where('admis', false)->where('ajourne', false))
            ->when($request->string('admis')->toString() === 'ajourne', fn (Builder $q) => $q->where('ajourne', true))
            ->when($request->string('admis')->toString() === 'aucun', fn (Builder $q) => $q->whereNull('admis'));
    }
}
