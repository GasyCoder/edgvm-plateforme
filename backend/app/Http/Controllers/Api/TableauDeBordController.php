<?php

namespace App\Http\Controllers\Api;

use App\Enums\AvisEvaluation;
use App\Enums\DecisionCandidature;
use App\Enums\SituationPaiement;
use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Enums\StatutSeance;
use App\Enums\TypeSeance;
use App\Http\Controllers\Controller;
use App\Http\Resources\AnneeUniversitaireResource;
use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\DeclarationVersement;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\FraisDoctorant;
use App\Models\Inscription;
use App\Models\Paiement;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use App\Models\User;
use App\Support\SituationFinanciere;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Chiffres et graphiques du tableau de bord, limités aux équipes d'un membre d'équipe.
 * Les montants, les candidats et les actes ne sont donnés qu'à la scolarité.
 */
class TableauDeBordController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->estDoctorant()) {
            return response()->json(['data' => ['doctorant_id' => $user->doctorant?->uuid]]);
        }

        $admin = $user->estSuperAdmin();
        $annee = AnneeUniversitaire::courante();
        $doctorants = fn (): Builder => Doctorant::query()->visiblesPour($user);
        $inscriptions = fn (): Builder => Inscription::query()
            ->where('annee_universitaire_id', $annee?->id)
            ->where('statut', '!=', StatutInscription::Annulee->value)
            /* Une inscription créée par un résultat pas encore envoyé ne compte qu'à l'envoi */
            ->annoncees()
            ->whereHas('doctorant', fn (Builder $doctorant) => $doctorant->visiblesPour($user));

        return response()->json(['data' => [
            'annee' => $annee ? new AnneeUniversitaireResource($annee) : null,
            'doctorants_actifs' => $doctorants()->where('statut', StatutDoctorant::Actif->value)->count(),
            'inscrits' => $inscriptions()->count(),
            /* Comme les cartes de la page Doctorants : le dernier niveau connu tant que la réinscription manque */
            'par_niveau' => collect(['D1', 'D2', 'D3', 'derogation'])
                ->mapWithKeys(fn (string $niveau) => [$niveau => $doctorants()->niveauCourant($niveau)->count()])
                ->all(),
            'derogations_sans_decision' => $inscriptions()->where('est_derogation', true)->whereNull('decision_derogation')->count(),
            'doctorants_en_retard' => $doctorants()->enRetardDePaiement()->count(),
            'reste_a_recouvrer' => $admin ? (int) FraisDoctorant::query()->impayes()->selectRaw('coalesce(sum(montant - montant_paye), 0) as reste')->value('reste') : null,
            'encaisse_annee' => $admin && $annee ? (int) Paiement::query()->whereNull('annule_le')->whereBetween('date_paiement', [$annee->debut, $annee->fin])->sum('montant') : null,
            'versements_a_verifier' => $admin ? DeclarationVersement::query()->enAttente()->count() : 0,
            'actifs_sans_inscription' => $annee ? $doctorants()->where('statut', StatutDoctorant::Actif->value)->whereDoesntHave('inscriptionCourante', fn (Builder $courante) => $courante->annoncees())->count() : 0,
            'boursiers' => $doctorants()->where('statut', StatutDoctorant::Actif->value)->where('est_boursier', true)->count(),
            'par_equipe' => EquipeAccueil::query()
                ->when(! $admin, fn (Builder $equipe) => $equipe->whereIn('id', $user->idsEquipesSuivies()))
                ->withCount(['doctorants' => fn (Builder $doctorant) => $doctorant->where('statut', StatutDoctorant::Actif->value)])
                ->ordonnees()
                ->get(['id', 'sigle', 'nom'])
                ->map(fn (EquipeAccueil $equipe) => ['id' => $equipe->id, 'sigle' => $equipe->sigle, 'nom' => $equipe->nom, 'doctorants' => $equipe->doctorants_count]),
            'statuts' => $this->statuts($user),
            'paiements_situation' => $this->situationsPaiement($user),
            'inscrits_par_annee' => $this->inscritsParAnnee($user),
            'pv' => $this->procesVerbaux($user, $annee),
            'seances_a_venir' => $this->seancesAVenir($user),
            'soutenances' => [
                'soutenues_annee' => $annee ? Passage::query()
                    ->whereNotNull('mention')
                    ->whereHas('seance', fn (Builder $seance) => $seance->where('type', TypeSeance::Soutenance->value)->whereBetween('date', [$annee->debut, $annee->fin]))
                    ->whereHas('doctorant', fn (Builder $doctorant) => $doctorant->visiblesPour($user))
                    ->count() : 0,
                'livres_finaux_deposes' => $doctorants()->whereNotNull('livre_final_depose_le')->whereDoesntHave('passagesSoutenance', fn (Builder $passage) => $passage->whereNotNull('mention'))->count(),
            ],
            'candidats' => $admin ? $this->candidats() : null,
            'encaissements_par_mois' => $admin && $annee ? $this->parMois($annee, Paiement::query()->whereNull('annule_le')->whereBetween('date_paiement', [$annee->debut, $annee->fin])->get(['date_paiement', 'montant']), 'date_paiement', 'montant') : null,
            'actes_par_mois' => $admin && $annee ? $this->parMois($annee, Acte::query()->whereNull('annule_le')->whereBetween('delivre_le', [$annee->debut->copy()->startOfDay(), $annee->fin->copy()->endOfDay()])->get(['delivre_le']), 'delivre_le') : null,
        ]]);
    }

    /**
     * Dossiers par statut (hors candidats).
     *
     * @return array<string, int>
     */
    private function statuts(User $user): array
    {
        $compte = Doctorant::query()->visiblesPour($user)->selectRaw('statut, count(*) as total')->groupBy('statut')->pluck('total', 'statut');

        return collect([StatutDoctorant::Actif, StatutDoctorant::Suspendu, StatutDoctorant::Abandon, StatutDoctorant::Diplome])
            ->mapWithKeys(fn (StatutDoctorant $statut) => [$statut->value => (int) ($compte[$statut->value] ?? 0)])
            ->all();
    }

    /**
     * Situation de paiement des doctorants actifs. Un membre d'équipe ne voit que ces statuts, jamais les montants.
     *
     * @return array<string, int>
     */
    private function situationsPaiement(User $user): array
    {
        $situations = array_fill_keys([SituationPaiement::Solde->value, SituationPaiement::Partiel->value, SituationPaiement::AVenir->value, SituationPaiement::EnRetard->value, SituationPaiement::RienAPayer->value], 0);

        SituationFinanciere::avecTotaux(Doctorant::query()->visiblesPour($user)->where('statut', StatutDoctorant::Actif->value))
            ->get(['id'])
            ->each(function (Doctorant $doctorant) use (&$situations): void {
                $situations[SituationFinanciere::pour($doctorant)['statut']]++;
            });

        return $situations;
    }

    /**
     * Inscriptions des cinq dernières années, par niveau.
     *
     * @return array<int, array{libelle: string, D1: int, D2: int, D3: int, derogation: int}>
     */
    private function inscritsParAnnee(User $user): array
    {
        $annees = AnneeUniversitaire::query()->whereDate('debut', '<=', today()->addYear())->orderByDesc('debut')->limit(5)->get()->sortBy('debut')->values();

        $lignes = Inscription::query()
            ->whereIn('annee_universitaire_id', $annees->modelKeys())
            ->where('statut', '!=', StatutInscription::Annulee->value)
            ->whereHas('doctorant', fn (Builder $doctorant) => $doctorant->visiblesPour($user))
            ->selectRaw('annee_universitaire_id, niveau, est_derogation, count(*) as total')
            ->groupBy('annee_universitaire_id', 'niveau', 'est_derogation')
            ->get();

        return $annees->map(function (AnneeUniversitaire $annee) use ($lignes): array {
            $siennes = $lignes->where('annee_universitaire_id', $annee->id);
            $compte = fn (string $niveau) => (int) $siennes->filter(fn (Inscription $i) => ! $i->est_derogation && $i->niveau->value === $niveau)->sum('total');

            return [
                'libelle' => $annee->libelle,
                'D1' => $compte('D1'),
                'D2' => $compte('D2'),
                'D3' => $compte('D3'),
                'derogation' => (int) $siennes->filter(fn (Inscription $i) => $i->est_derogation)->sum('total'),
            ];
        })->all();
    }

    /**
     * PV d'évaluation : passages à saisir (séances passées), avis du comité de l'année, rappels en cours.
     *
     * @return array{a_saisir: int, avis: array<string, int>, rappels: array<int, array{doctorant: array{id: string, nom_complet: string}, type: string, message: string, en_retard: bool}>, rappels_total: int}
     */
    private function procesVerbaux(User $user, ?AnneeUniversitaire $annee): array
    {
        $aSaisir = Passage::query()
            ->whereDoesntHave('procesVerbal')
            ->whereHas('seance', fn (Builder $seance) => $seance
                ->where('statut', '!=', StatutSeance::Annulee->value)
                ->whereDate('date', '<=', today()))
            ->where(fn (Builder $passage) => $passage
                ->whereHas('seance', fn (Builder $seance) => $seance->whereIn('type', array_map(fn (TypeSeance $type) => $type->value, ProcesVerbal::TYPES_SEANCES)))
                ->orWhere(fn (Builder $special) => $special->where('cas_special', true)->whereHas('seance', fn (Builder $seance) => $seance->where('type', TypeSeance::PresentationProjet->value))))
            ->whereHas('doctorant', fn (Builder $doctorant) => $doctorant->visiblesPour($user))
            ->count();

        $avis = ProcesVerbal::query()->visiblesPour($user)
            ->when($annee, fn (Builder $pv) => $pv->whereBetween('evalue_le', [$annee->debut, $annee->fin]))
            ->selectRaw('avis_comite, count(*) as total')->groupBy('avis_comite')->pluck('total', 'avis_comite');

        /* Le PV le plus récent de chaque doctorant porte les rappels en cours */
        $rappels = ProcesVerbal::query()->visiblesPour($user)
            ->with('doctorant')
            ->orderByDesc('evalue_le')->orderByDesc('id')
            ->get()
            ->unique('doctorant_id')
            ->flatMap(fn (ProcesVerbal $pv) => collect($pv->rappels())->map(fn (array $rappel) => [
                'doctorant' => ['id' => $pv->doctorant->uuid, 'nom_complet' => $pv->doctorant->nomComplet()],
                'type' => $rappel['type'],
                'message' => $rappel['message'],
                'en_retard' => $rappel['en_retard'],
            ]))
            ->sortByDesc('en_retard')
            ->values();

        return [
            'a_saisir' => $aSaisir,
            'avis' => collect(AvisEvaluation::cases())->mapWithKeys(fn (AvisEvaluation $a) => [$a->value => (int) ($avis[$a->value] ?? 0)])->all(),
            'rappels' => $rappels->take(8)->all(),
            'rappels_total' => $rappels->count(),
        ];
    }

    /**
     * Les cinq prochaines séances visibles (non annulées).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function seancesAVenir(User $user): Collection
    {
        return Seance::query()->visiblesPour($user)
            ->where('statut', '!=', StatutSeance::Annulee->value)
            ->whereDate('date', '>=', today())
            ->withCount('passages')
            ->orderBy('date')->orderBy('heure_debut')
            ->limit(5)
            ->get()
            ->map(fn (Seance $seance) => [
                'id' => $seance->id,
                'titre' => $seance->titre,
                'type' => $seance->type->value,
                'type_libelle' => $seance->type->libelle(),
                'date' => $seance->date->toDateString(),
                'heure_debut' => substr((string) $seance->heure_debut, 0, 5),
                'lieu' => $seance->lieu,
                'passages' => $seance->passages_count,
                'statut' => $seance->statut->value,
                'statut_libelle' => $seance->statut->libelle(),
            ]);
    }

    /**
     * Candidats par état de la décision du jury.
     *
     * @return array<string, int>
     */
    private function candidats(): array
    {
        $compte = Doctorant::query()->where('statut', StatutDoctorant::Candidat->value)
            ->selectRaw('decision_candidature, count(*) as total')->groupBy('decision_candidature')->pluck('total', 'decision_candidature');

        return [
            'en_attente' => (int) ($compte[''] ?? 0),
            'admis_jury' => (int) ($compte[DecisionCandidature::Admis->value] ?? 0),
            'ajourne' => (int) ($compte[DecisionCandidature::Ajourne->value] ?? 0),
            'non_admis' => (int) ($compte[DecisionCandidature::NonAdmis->value] ?? 0),
        ];
    }

    /**
     * Total (ou nombre) par mois de l'année universitaire, de septembre à août par exemple.
     *
     * @param  Collection<int, Model>  $lignes
     * @return array<int, array{mois: string, valeur: int}>
     */
    private function parMois(AnneeUniversitaire $annee, Collection $lignes, string $colonneDate, ?string $colonneMontant = null): array
    {
        $mois = [];
        for ($curseur = CarbonImmutable::parse($annee->debut)->startOfMonth(); $curseur->lte($annee->fin); $curseur = $curseur->addMonth()) {
            $mois[$curseur->format('Y-m')] = 0;
        }

        foreach ($lignes as $ligne) {
            $cle = CarbonImmutable::parse($ligne->getAttribute($colonneDate))->format('Y-m');
            if (array_key_exists($cle, $mois)) {
                $mois[$cle] += $colonneMontant ? (int) $ligne->getAttribute($colonneMontant) : 1;
            }
        }

        return collect($mois)->map(fn (int $valeur, string $cle) => ['mois' => $cle, 'valeur' => $valeur])->values()->all();
    }
}
