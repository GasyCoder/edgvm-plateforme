<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\NotifierEvaluationsRequest;
use App\Http\Resources\CandidatureResource;
use App\Http\Resources\EvaluationResource;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\ResultatEvaluation;
use App\Notifications\ResultatEvaluationDirecteur;
use App\Support\DirecteurThese;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

/**
 * Évaluations saisies (PV) : suivi par la scolarité et envoi du résultat aux doctorants.
 * Onglets : à notifier (jamais envoyé ou modifié depuis), notifiés, suites en attente.
 */
class EvaluationController extends Controller
{
    public const ONGLETS = ['a_notifier', 'notifies', 'suites'];

    public function index(Request $request): JsonResponse
    {
        $this->authorize('create', ProcesVerbal::class);
        $onglet = in_array($request->string('onglet')->toString(), self::ONGLETS, true) ? $request->string('onglet')->toString() : 'a_notifier';

        $filtree = $this->requeteFiltree($request);
        $page = (clone $filtree)
            ->tap(fn (Builder $q) => match ($onglet) {
                'notifies' => $q->notifies(),
                'suites' => $q->avecSuites(),
                default => $q->aNotifier(),
            })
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
        ]])->response();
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
        ]]);
    }

    /**
     * Candidats passés devant le jury d'une présentation de projet : à suivre (décision à saisir, à appliquer
     * ou à annoncer) ou suivies. Les plus récentes séances d'abord, dans l'ordre du programme.
     */
    public function candidatures(Request $request): JsonResponse
    {
        $this->authorize('create', ProcesVerbal::class);
        $suivies = $request->string('suivi')->toString() === 'suivies';
        $terme = trim($request->string('recherche')->toString());
        $recherche = fn (Builder $q) => $q->when($terme !== '', fn (Builder $q) => $q->whereHas('doctorant', fn (Builder $d) => $d->where(fn (Builder $w) => $w
            ->where('nom', 'like', "%{$terme}%")->orWhere('prenoms', 'like', "%{$terme}%")->orWhere('matricule', 'like', "%{$terme}%"))));

        $page = Passage::query()
            ->tap($recherche)
            ->tap(fn (Builder $q) => $suivies ? $q->candidaturesSuivies() : $q->candidaturesASuivre())
            ->with(['seance', 'doctorant.equipeAccueil', 'intervenants'])
            ->orderByDesc(Seance::query()->select('date')->whereColumn('seances.id', 'passages.seance_id'))
            ->orderBy('debut')
            ->orderBy('id')
            ->paginate(min(max($request->integer('par_page', 20), 5), 100))
            ->withQueryString();

        return CandidatureResource::collection($page)->additional(['compteurs' => [
            'a_suivre' => Passage::query()->tap($recherche)->candidaturesASuivre()->count(),
            'suivies' => Passage::query()->tap($recherche)->candidaturesSuivies()->count(),
        ]])->response();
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
     * Envoie le résultat à chaque doctorant choisi (cloche et e-mail, PV joint) et, si demandé, au directeur en copie.
     * Un directeur saisi dans le dialogue rejoint le répertoire des membres d'équipe.
     */
    public function notifier(NotifierEvaluationsRequest $request): JsonResponse
    {
        $copie = $request->boolean('directeur_en_copie');
        $message = filled($request->validated('message')) ? trim($request->validated('message')) : null;
        $directeurs = 0;

        foreach ($request->pvs() as $pv) {
            $pv->doctorant->user?->notify(new ResultatEvaluation($pv, $message));

            $email = $copie && filled($pv->doctorant->directeur_these) ? $request->emailDirecteur($pv->doctorant->directeur_these) : null;
            if ($email !== null) {
                $this->retenirDirecteur($pv->doctorant->directeur_these, $email, $pv->doctorant->equipe_accueil_id);
                $notification = new ResultatEvaluationDirecteur($pv, $pv->doctorant->directeur_these, $message);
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
                .($directeurs > 0 ? ", avec {$directeurs} directeur".($directeurs > 1 ? 's' : '').' en copie' : '').'.',
            'envoyes' => $doctorants,
            'directeurs' => $directeurs,
        ]);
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
            ->when($request->string('admis')->toString() === 'non', fn (Builder $q) => $q->where('admis', false))
            ->when($request->string('admis')->toString() === 'aucun', fn (Builder $q) => $q->whereNull('admis'));
    }
}
