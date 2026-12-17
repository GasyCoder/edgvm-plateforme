<?php

namespace App\Http\Controllers\Api;

use App\Actions\AdmettreNiveauSuperieur;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Http\Controllers\Controller;
use App\Http\Requests\EnregistrerProcesVerbalRequest;
use App\Http\Requests\FicheSigneeRequest;
use App\Http\Resources\ProcesVerbalResource;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use App\Support\GenerateurFichesEvaluation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PV d'évaluation : fiches pré-remplies à imprimer avant la séance, saisie par la scolarité après,
 * scan de la fiche signée, historique dans le dossier du doctorant.
 */
class ProcesVerbalController extends Controller
{
    /**
     * Fiches d'évaluation pré-remplies des passages choisis (tous si aucun), une par page, dans l'ordre du programme :
     * doctorants, et candidats d'une présentation de projet (demandé par l'utilisateur).
     */
    public function fiches(Request $request, Seance $seance): Response
    {
        $this->authorize('update', $seance);

        $ids = array_map('intval', (array) $request->input('passages', []));
        $passages = $seance->passages()
            ->with(['seance', 'doctorant.equipeAccueil', 'doctorant.inscriptionCourante', 'doctorant.derniereInscription', 'intervenants'])
            ->when($ids !== [], fn ($query) => $query->whereIn('id', $ids))
            ->get();
        abort_if($passages->isEmpty(), 404, 'Aucun passage à imprimer.');
        $passages = $passages->filter(fn (Passage $passage) => $passage->aFicheEvaluation())->values();
        abort_if($passages->isEmpty(), 422, 'Les fiches d\'évaluation concernent les séminaires, les états d\'avancement et les présentations de projet.');

        return $this->reponsePdf(GenerateurFichesEvaluation::generer($passages), 'fiches-evaluation-'.$seance->date->toDateString().'.pdf');
    }

    /**
     * Fiches d'évaluation vierges des doctorants cochés dans la liste (sans séance), ou de tous ceux de la liste filtrée (`tous`), par ordre alphabétique.
     * Les candidats n'en reçoivent pas : leur présentation de projet a sa propre fiche.
     */
    public function fichesDoctorants(Request $request): Response
    {
        $this->authorize('create', ProcesVerbal::class);
        $tous = $request->boolean('tous');
        if (! $tous) {
            $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.CandidatController::MAX_FICHES], 'ids.*' => ['string']]);
        }

        $requete = $tous
            ? DoctorantController::requeteFiltree($request)->reorder()
            : Doctorant::query()->whereIn('uuid', (array) $request->input('ids'));
        abort_if($tous && (clone $requete)->count() > CandidatController::MAX_FICHES, 422, 'Plus de '.CandidatController::MAX_FICHES.' doctorants : filtrez la liste (niveau, équipe, statut) avant d\'imprimer.');

        $doctorants = $requete
            ->where('statut', '!=', StatutDoctorant::Candidat->value)
            ->with(['inscriptionCourante', 'derniereInscription', 'equipeAccueil'])
            ->orderBy('nom')
            ->orderBy('prenoms')
            ->get();
        abort_if($doctorants->isEmpty(), 404, 'Aucun doctorant à imprimer.');

        return $this->reponsePdf(GenerateurFichesEvaluation::generer($doctorants), 'fiches-evaluation-'.now()->format('Y-m-d-His').'.pdf');
    }

    /**
     * Le PV imprimé sur la fiche d'évaluation, cases cochées et remarques remplies.
     * Le doctorant n'y voit pas les remarques réservées à l'École doctorale.
     */
    public function pdf(Request $request, ProcesVerbal $procesVerbal): Response
    {
        $this->authorize('view', $procesVerbal);
        $procesVerbal->load(['doctorant.equipeAccueil', 'passage.seance', 'passage.intervenants']);

        return $this->reponsePdf(
            GenerateurFichesEvaluation::generer(collect([$procesVerbal]), $request->user()->can('viewRemarquesEcole', $procesVerbal)),
            'pv-evaluation-'.$procesVerbal->evalue_le->toDateString().'.pdf',
        );
    }

    /**
     * PV du passage, ou null. Pour la scolarité, la proposition de départ d'un nouveau PV (version, niveau, date, modalité de l'audition).
     */
    public function show(Request $request, Passage $passage): JsonResponse
    {
        $this->authorize('view', $passage->doctorant);
        $pv = $passage->procesVerbal;

        $proposition = null;
        if ($pv === null && $request->user()->can('create', ProcesVerbal::class)) {
            $inscription = ProcesVerbal::inscriptionPour($passage);
            $proposition = [
                'version' => ProcesVerbal::versionPour($inscription)->value,
                'niveau' => $inscription?->niveau?->value,
                'est_derogation' => (bool) $inscription?->est_derogation,
                'evalue_le' => $passage->seance->date->toDateString(),
                'modalite_audition' => $passage->modaliteAudition()->value,
            ];
        }

        return response()->json([
            'data' => $pv ? new ProcesVerbalResource($pv->load(['passage.seance', 'saisiPar'])) : null,
            'proposition' => $proposition,
            'saisie_ouverte' => ProcesVerbal::raisonSaisieImpossible($passage) === null,
        ]);
    }

    /**
     * Crée ou met à jour le PV du passage. Possible à partir du jour de la séance.
     */
    public function enregistrer(EnregistrerProcesVerbalRequest $request, Passage $passage): JsonResponse
    {
        if ($raison = ProcesVerbal::raisonSaisieImpossible($passage)) {
            abort(422, $raison);
        }

        $pv = $passage->procesVerbal;
        if ($pv !== null) {
            return $this->mettreAJour($request, $pv);
        }

        return $this->apresAdmission($request, fn () => $this->creerPour($passage->doctorant, $passage, $request), 'PV enregistré.', 201);
    }

    /**
     * Pour saisir un PV depuis le dossier : version et niveau proposés, séances passées où le doctorant attend encore son PV.
     */
    public function nouveau(Doctorant $doctorant): JsonResponse
    {
        $this->authorize('create', ProcesVerbal::class);
        $inscription = $doctorant->inscriptionConnue();

        $passages = $doctorant->passages()
            ->with(['seance', 'doctorant.inscriptionCourante', 'doctorant.derniereInscription'])
            ->whereDoesntHave('procesVerbal')
            ->get()
            ->filter(fn (Passage $passage) => ProcesVerbal::raisonSaisieImpossible($passage) === null)
            ->sortByDesc('debut')
            ->values();

        return response()->json([
            'proposition' => [
                'version' => ProcesVerbal::versionPour($inscription)->value,
                'niveau' => $inscription?->niveau?->value,
                'evalue_le' => today()->toDateString(),
            ],
            'passages' => $passages->map(fn (Passage $passage) => [
                'id' => $passage->id,
                'intitule' => $passage->seance->intitule(),
                'date' => $passage->seance->date->toDateString(),
                'version' => ProcesVerbal::versionPour(ProcesVerbal::inscriptionPour($passage))->value,
                'niveau' => ProcesVerbal::inscriptionPour($passage)?->niveau?->value,
                'modalite_audition' => $passage->modaliteAudition()->value,
            ]),
        ]);
    }

    /**
     * Saisie depuis le dossier du doctorant : rattachée à l'une de ses séances, ou hors séance.
     * Un envoi refait avec la même « clé » (réponse perdue, liaison coupée) retrouve le PV déjà créé, jamais un second.
     */
    public function creer(EnregistrerProcesVerbalRequest $request, Doctorant $doctorant): JsonResponse
    {
        if (! $request->filled('cle')) {
            return $this->creerDepuisDossier($request, $doctorant);
        }

        $cle = "pv-saisie:{$request->user()->id}:{$doctorant->id}:{$request->string('cle')}";

        return Cache::lock("{$cle}:verrou", 20)->block(10, function () use ($request, $doctorant, $cle): JsonResponse {
            $deja = $doctorant->procesVerbaux()->find(Cache::get($cle));
            if ($deja !== null) {
                return $this->mettreAJour($request, $deja);
            }

            $reponse = $this->creerDepuisDossier($request, $doctorant);
            Cache::put($cle, $reponse->getData()->data->id, now()->addDay());

            return $reponse;
        });
    }

    private function creerDepuisDossier(EnregistrerProcesVerbalRequest $request, Doctorant $doctorant): JsonResponse
    {
        $passage = null;
        if ($request->filled('passage_id')) {
            $passage = $doctorant->passages()->with('procesVerbal')->find($request->integer('passage_id'));
            $raison = match (true) {
                $passage === null => 'Cette séance n\'est pas celle du doctorant.',
                $passage->procesVerbal !== null => 'Le PV de cette séance est déjà saisi : modifiez-le.',
                default => ProcesVerbal::raisonSaisieImpossible($passage),
            };
            if ($raison !== null) {
                throw ValidationException::withMessages(['passage_id' => $raison]);
            }
        }

        return $this->apresAdmission($request, fn () => $this->creerPour($doctorant, $passage, $request), 'PV enregistré.', 201);
    }

    public function modifier(EnregistrerProcesVerbalRequest $request, ProcesVerbal $procesVerbal): JsonResponse
    {
        $this->authorize('update', $procesVerbal);

        return $this->mettreAJour($request, $procesVerbal);
    }

    /**
     * Enregistrement automatique pendant la saisie : seuls les champs envoyés changent. « Admis : Oui » est noté, mais n'inscrit
     * le doctorant qu'à la fin de la saisie (`modifier`) : un clic par erreur ne crée ni inscription ni frais.
     */
    public function enregistrerChamps(EnregistrerProcesVerbalRequest $request, ProcesVerbal $procesVerbal): JsonResponse
    {
        $this->authorize('update', $procesVerbal);

        $etaitAdmis = $procesVerbal->admis === true;
        $champs = $request->champs();
        if (array_key_exists('derogation_a_deposer', $champs)) {
            $champs['derogation_a_deposer'] = $request->boolean('derogation_a_deposer') && $procesVerbal->niveau === NiveauDoctorat::D3->value;
        }
        $procesVerbal->update([...$champs, 'saisi_par' => $request->user()->id]);

        return $this->avertir($this->reponse($procesVerbal, 'Enregistré.'), $procesVerbal, $etaitAdmis);
    }

    /**
     * Annule une saisie commencée par erreur : le jour même seulement, tant que rien n'en est sorti (résultat envoyé, inscription).
     */
    public function annulerSaisie(ProcesVerbal $procesVerbal): JsonResponse
    {
        $this->authorize('delete', $procesVerbal);
        abort_if($procesVerbal->created_at->isBefore(now()->subDay()), 422, 'Cette évaluation est enregistrée depuis plus d\'un jour : modifiez-la.');
        abort_if($procesVerbal->resultat_notifie_le !== null, 422, 'Le résultat a déjà été envoyé au doctorant : modifiez l\'évaluation.');
        abort_if(Inscription::query()->where('proces_verbal_id', $procesVerbal->id)->exists(), 422, 'Le doctorant est déjà inscrit au niveau supérieur : modifiez l\'évaluation.');
        $procesVerbal->delete();

        return response()->json(['message' => 'Saisie annulée.']);
    }

    private function mettreAJour(EnregistrerProcesVerbalRequest $request, ProcesVerbal $pv): JsonResponse
    {
        $etaitAdmis = $pv->admis === true;
        $reponse = $this->apresAdmission($request, fn () => tap($pv)->update($this->donnees($request, $pv->niveau)), 'PV mis à jour.');

        return $this->avertir($reponse, $pv, $etaitAdmis);
    }

    /**
     * « Admis : Oui » corrigé : l'inscription de l'année suivante, créée avec ses frais, n'est jamais retirée d'office ;
     * la scolarité est avertie qu'elle reste au dossier.
     */
    private function avertir(JsonResponse $reponse, ProcesVerbal $pv, bool $etaitAdmis): JsonResponse
    {
        $inscription = $etaitAdmis && $pv->admis !== true ? $pv->inscriptionSuivante() : null;
        if ($inscription === null) {
            return $reponse;
        }

        return $reponse->setData([
            ...$reponse->getData(true),
            'avertissement' => "L'inscription en {$inscription->niveau->value} pour {$inscription->anneeUniversitaire->libelle} ({$inscription->statut->libelle()}) et ses frais restent au dossier : annulez-la depuis la fiche du doctorant si elle n'a plus lieu d'être.",
        ]);
    }

    /**
     * Enregistre le PV puis, si le comité a coché « ADMIS : Oui », inscrit le doctorant au niveau supérieur
     * l'année suivante ; le message dit ce qui a été fait. Tout ou rien.
     *
     * @param  callable(): ProcesVerbal  $enregistrer
     */
    private function apresAdmission(EnregistrerProcesVerbalRequest $request, callable $enregistrer, string $message, int $statut = 200): JsonResponse
    {
        [$pv, $suite] = DB::transaction(function () use ($enregistrer, $request): array {
            $pv = $enregistrer();

            return [$pv, app(AdmettreNiveauSuperieur::class)($pv->loadMissing(['doctorant', 'passage.seance']), $request->user())];
        });

        return $this->reponse($pv, $suite ? "{$message} {$suite}" : $message, $statut);
    }

    /**
     * Le niveau est figé au moment de la saisie : celui de l'année de la séance, sinon l'inscription courante.
     */
    private function creerPour(Doctorant $doctorant, ?Passage $passage, EnregistrerProcesVerbalRequest $request): ProcesVerbal
    {
        $inscription = $passage ? ProcesVerbal::inscriptionPour($passage) : $doctorant->inscriptionConnue();

        return ProcesVerbal::query()->create([
            ...$this->donnees($request, $inscription?->niveau?->value),
            'passage_id' => $passage?->id,
            'doctorant_id' => $doctorant->id,
            'niveau' => $inscription?->niveau?->value,
            'est_derogation' => (bool) $inscription?->est_derogation,
        ]);
    }

    /**
     * « Demande de dérogation à déposer » ne concerne que le D3 (le niveau figé du PV) : ailleurs, elle reste fausse.
     *
     * @return array<string, mixed>
     */
    private function donnees(EnregistrerProcesVerbalRequest $request, ?string $niveau): array
    {
        return [
            ...$request->champs(),
            'derogation_a_deposer' => $request->boolean('derogation_a_deposer') && $niveau === NiveauDoctorat::D3->value,
            'saisi_par' => $request->user()->id,
        ];
    }

    private function reponse(ProcesVerbal $pv, string $message, int $statut = 200): JsonResponse
    {
        return response()->json([
            'data' => new ProcesVerbalResource($pv->load(['passage.seance', 'saisiPar'])),
            'message' => $message,
        ], $statut);
    }

    /**
     * Dépose ou remplace le scan de la fiche signée (l'ancien fichier est supprimé).
     */
    public function deposerFiche(FicheSigneeRequest $request, ProcesVerbal $procesVerbal): JsonResponse
    {
        $fichier = $request->file('fichier');
        $extension = strtolower($fichier->getClientOriginalExtension() ?: $fichier->extension());
        $ancien = $procesVerbal->fiche_signee_chemin;

        $procesVerbal->update([
            'fiche_signee_chemin' => $fichier->storeAs('proces-verbaux', Str::uuid().'.'.$extension, ProcesVerbal::DISQUE),
            'fiche_signee_nom' => $fichier->getClientOriginalName(),
            'fiche_signee_type' => $fichier->getMimeType() ?? 'application/octet-stream',
            'fiche_signee_taille' => $fichier->getSize(),
        ]);

        if ($ancien) {
            Storage::disk(ProcesVerbal::DISQUE)->delete($ancien);
        }

        return response()->json([
            'data' => new ProcesVerbalResource($procesVerbal->load(['passage.seance', 'saisiPar'])),
            'message' => 'Fiche signée jointe au PV.',
        ]);
    }

    public function retirerFiche(ProcesVerbal $procesVerbal): JsonResponse
    {
        $this->authorize('update', $procesVerbal);

        if ($procesVerbal->fiche_signee_chemin) {
            Storage::disk(ProcesVerbal::DISQUE)->delete($procesVerbal->fiche_signee_chemin);
        }
        $procesVerbal->update(['fiche_signee_chemin' => null, 'fiche_signee_nom' => null, 'fiche_signee_type' => null, 'fiche_signee_taille' => null]);

        return response()->json([
            'data' => new ProcesVerbalResource($procesVerbal->load(['passage.seance', 'saisiPar'])),
            'message' => 'Fiche signée retirée.',
        ]);
    }

    /**
     * « ?afficher=1 » ouvre le PDF ou l'image dans le navigateur ; sinon le fichier se télécharge.
     */
    public function telechargerFiche(Request $request, ProcesVerbal $procesVerbal): StreamedResponse
    {
        $this->authorize('view', $procesVerbal);
        abort_unless($procesVerbal->aFicheSignee() && Storage::disk(ProcesVerbal::DISQUE)->exists($procesVerbal->fiche_signee_chemin), 404, 'Fichier introuvable.');

        $disposition = $request->boolean('afficher') && $procesVerbal->ficheSigneeSAffiche() ? 'inline' : 'attachment';

        return Storage::disk(ProcesVerbal::DISQUE)->response($procesVerbal->fiche_signee_chemin, $procesVerbal->fiche_signee_nom, [
            'Content-Type' => $procesVerbal->fiche_signee_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $disposition);
    }

    /**
     * Historique des PV du doctorant, du plus récent au plus ancien. Seul le plus récent porte les rappels en cours.
     */
    public function duDoctorant(Doctorant $doctorant): AnonymousResourceCollection
    {
        $this->authorize('view', $doctorant);

        return ProcesVerbalResource::collection($doctorant->procesVerbaux()->with(['passage.seance', 'saisiPar'])->get());
    }

    private function reponsePdf(string $pdf, string $nom): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nom.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
