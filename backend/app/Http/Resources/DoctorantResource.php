<?php

namespace App\Http\Resources;

use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\User;
use App\Support\FicheInscription;
use App\Support\FormulaireComite;
use App\Support\SituationFinanciere;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Dossier doctorant. Les données personnelles ne sont visibles que par l'administration et le doctorant lui-même.
 *
 * @mixin Doctorant
 */
class DoctorantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $personnel = $user->can('viewDonneesPersonnelles', $this->resource);
        $rangs = $this->relationLoaded('inscriptions') ? $this->rangsDerogation() : [];

        return [
            'id' => $this->uuid,
            'matricule' => $this->matricule,
            'reference_dossier' => $this->when($user->estSuperAdmin(), $this->reference_dossier),
            'nom' => $this->nom,
            'prenoms' => $this->prenoms,
            'nom_complet' => $this->nomComplet(),
            'genre' => $this->genre,
            'email' => $this->whenLoaded('user', fn () => $this->user->email),
            'telephone' => $this->whenLoaded('user', fn () => $this->user->telephone),
            'date_naissance' => $this->when($personnel, fn () => $this->date_naissance?->toDateString()),
            'lieu_naissance' => $this->when($personnel, $this->lieu_naissance),
            'nationalite' => $this->when($personnel, $this->nationalite),
            'pays' => $this->when($personnel, $this->pays),
            'est_etranger' => $this->when($personnel, fn (): bool => $this->estEtranger()),
            'numero_piece' => $this->when($personnel, $this->numero_piece),
            'adresse' => $this->when($personnel, $this->adresse),
            'nom_mere' => $this->when($personnel, $this->nom_mere),
            'piece_delivree_le' => $this->when($personnel, fn () => $this->piece_delivree_le?->toDateString()),
            'piece_delivree_a' => $this->when($personnel, $this->piece_delivree_a),
            'bac_annee' => $this->when($personnel, $this->bac_annee),
            'bac_serie' => $this->when($personnel, $this->bac_serie),
            'diplome' => $this->when($personnel, $this->diplome),
            'universite_diplome' => $this->when($personnel, $this->universite_diplome),
            'taux_bourse' => $this->when($personnel, $this->taux_bourse),
            'bourse_demandee_le' => $this->when($personnel, fn () => $this->bourse_demandee_le?->toDateString()),
            'bourse_reference' => $this->when($personnel, $this->bourse_reference),
            'observation' => $this->when($user->estSuperAdmin(), $this->observation),
            'equipe' => new EquipeAccueilResource($this->whenLoaded('equipeAccueil')),
            'sujet_these' => $this->sujet_these,
            'directeur_these' => $this->directeur_these,
            'co_directeur' => $this->co_directeur,
            'co_encadrant' => $this->co_encadrant,
            /* Personnalités extérieures du comité de suivi de thèse */
            'comite_suivi' => $this->when(! $this->estCandidat() && $this->relationLoaded('comiteSuivi'), fn () => PersonnaliteComiteResource::collection($this->comiteSuivi)),
            /* Son formulaire du comité : la proposition en D1 seulement, ensuite le rapport du rendez-vous */
            'formulaire_comite' => $this->when($user->estSuperAdmin() && $this->relationLoaded('comiteSuivi'), function (): ?array {
                $type = FormulaireComite::de($this->resource)?->type();

                return $type === null ? null : ['titre' => $type->estRapport() ? 'Rapport, '.$type->court() : 'Proposition (D1)', 'proposition' => ! $type->estRapport()];
            }),
            'statut' => $this->statut->value,
            'statut_libelle' => $this->statut->libelle(),
            'est_candidat' => $this->estCandidat(),
            'candidature' => $this->when($this->candidature_le !== null || $this->estCandidat(), fn () => [
                'depose_le' => $this->candidature_le?->toDateString(),
                'decision' => $this->decision_candidature?->value,
                'decision_libelle' => $this->decision_candidature?->libelle(),
                'admis_le' => $this->admis_le?->toIso8601String(),
                'presentations' => $this->whenLoaded('passages', fn () => $this->passages
                    ->filter(fn ($passage) => $passage->seance && $passage->estCandidature())
                    ->sortByDesc('debut')
                    ->map(fn ($passage) => [
                        'passage_id' => $passage->id,
                        'seance_id' => $passage->seance_id,
                        'seance' => $passage->seance->titre,
                        'date' => $passage->debut->format('Y-m-d\TH:i'),
                        'decision' => $passage->decision?->value,
                        'decision_libelle' => $passage->decision?->libelle(),
                        'avis_projet' => $passage->avis_projet?->value,
                        'remarques_projet' => $passage->remarques_projet,
                        'modalite_audition' => $passage->modaliteAudition()->value,
                        'observation' => $passage->decision_observation,
                        'informe_le' => $passage->decision_notifiee_le?->toIso8601String(),
                        /* E-mail que la scolarité peut renvoyer depuis la fiche : decision, admission ou null */
                        'renvoi' => $request->user()?->estSuperAdmin() ? $passage->setRelation('doctorant', $this->resource)->renvoi() : null,
                    ])->values()),
            ]),
            'these' => $this->when(! $this->estCandidat() && $this->relationLoaded('passages'), fn () => [
                'livre_depose_le' => $this->livre_depose_le?->toDateString(),
                'lecture_le' => $this->lecture_le?->toDateString(),
                'lecture_corrections' => $this->lecture_corrections?->value,
                'lecture_corrections_libelle' => $this->lecture_corrections?->libelle(),
                'lecture_observation' => $this->lecture_observation,
                'corrections_validees_le' => $this->corrections_validees_le?->toDateString(),
                'corrections_terminees' => $this->correctionsTerminees(),
                'livre_final_depose_le' => $this->livre_final_depose_le?->toDateString(),
                /* Commission de lecture : réservée à la scolarité (adresses e-mail des membres) */
                'commission' => $user->estSuperAdmin() && $this->relationLoaded('commissionLecture')
                    ? $this->commissionLecture->map(fn (MembreEquipe $membre) => [
                        'id' => $membre->id,
                        'nom_avec_titre' => $membre->nomAvecTitre(),
                        'equipe' => $membre->equipeAccueil?->sigle,
                        'email' => $membre->email,
                        'informe_le' => $membre->pivot->informe_le ? Carbon::parse($membre->pivot->informe_le)->toIso8601String() : null,
                    ])->values()->all()
                    : null,
                'soutenance' => ($soutenance = $this->soutenanceChargee()) ? [
                    'seance_id' => $soutenance->seance_id,
                    'passage_id' => $soutenance->id,
                    'date' => $soutenance->debut->format('Y-m-d\TH:i'),
                    'lieu' => $soutenance->seance->lieu,
                    'jury' => $soutenance->juryDecrit(),
                    'mention' => $soutenance->mention?->value,
                    'mention_libelle' => $soutenance->mention?->libelle(),
                ] : null,
            ]),
            'est_boursier' => $this->est_boursier,
            /* Signalement interne de la scolarité */
            'est_retardataire' => $this->when($user->estSuperAdmin(), fn () => (bool) $this->est_retardataire),
            'visible_annuaire' => $this->visible_annuaire,
            'compte' => $this->when($user->estSuperAdmin() && $this->relationLoaded('user'), fn () => [
                'id' => $this->user_id,
                'actif' => $this->user->actif,
                'derniere_connexion_le' => $this->user->derniere_connexion_le?->toIso8601String(),
            ]),
            'inscription_courante' => $this->whenLoaded('inscriptionCourante', fn () => $this->inscriptionCourante
                ? $this->avecRang(new InscriptionResource($this->inscriptionCourante), $rangs, $personnel)
                : null),
            /* Admis au niveau supérieur, résultat pas encore envoyé : son niveau reste celui d'avant jusqu'à l'envoi */
            /* Évalué, résultat pas encore envoyé (admis ou non : rien n'est dévoilé au doctorant) */
            'resultat_en_cours' => $this->when($this->relationLoaded('inscriptionCourante'), fn (): bool => $this->resultatEnCours() || $this->evaluationEnAttente()),
            /* Liste de l'École : sépare « pas encore évalué » de « à réinscrire » */
            'evalue_cette_annee' => $this->when(! $user->estDoctorant() && array_key_exists('evalue_cette_annee', $this->resource->getAttributes()), fn (): bool => (bool) $this->evalue_cette_annee),
            /* Actif pas encore réinscrit, ou résultat pas encore envoyé : sa dernière inscription annoncée, pour son niveau */
            'derniere_inscription' => $this->when(
                $this->relationLoaded('derniereInscription') && $this->statut === StatutDoctorant::Actif && ($this->inscriptionCourante === null || $this->resultatEnCours()),
                fn () => $this->derniereInscription ? new InscriptionResource($this->derniereInscription) : null,
            ),
            'inscriptions' => $this->whenLoaded('inscriptions', fn () => $this->inscriptions
                ->sortByDesc(fn ($inscription) => $inscription->anneeUniversitaire?->debut)
                ->values()
                ->map(fn ($inscription) => $this->avecRang(new InscriptionResource($inscription), $rangs, $personnel))),
            'prochaine_inscription' => $this->when(
                $user->estSuperAdmin() && $this->relationLoaded('inscriptions'),
                fn () => $this->prochaineInscription(),
            ),
            'paiement' => $this->situationPaiement($user, $personnel),
            'photo_url' => $this->photo_chemin ? '/telechargements/doctorants/'.$this->uuid.'/photo?v='.substr(md5($this->photo_chemin), 0, 8) : null,
            'url_carte' => $this->when($user->can('update', $this->resource), '/telechargements/doctorants/'.$this->uuid.'/carte.pdf'),
            /* Fiche d'inscription remplie, seulement quand une inscription annoncée est en cours ou à venir (fiche du doctorant) */
            'url_fiche_inscription' => $this->when(
                $user->can('update', $this->resource) && $this->relationLoaded('inscriptions'),
                fn (): ?string => FicheInscription::inscriptionDe($this->resource) ? '/telechargements/doctorants/'.$this->uuid.'/fiche-inscription.pdf' : null,
            ),
            /* Liste : PV le plus récent, pour l'imprimer d'un clic */
            'dernier_pv_id' => $this->when($user->estSuperAdmin() && array_key_exists('dernier_pv_id', $this->resource->getAttributes()), fn () => $this->dernier_pv_id),
            'peut' => [
                'modifier' => $user->can('update', $this->resource),
            ],
        ];
    }

    /**
     * Situation de paiement : détaillée pour l'administration et le doctorant, statut seul pour un membre d'équipe.
     *
     * @return array<string, mixed>
     */
    private function situationPaiement(User $user, bool $personnel): array
    {
        $situation = SituationFinanciere::pour($this->resource);

        return $personnel ? $situation : ['statut' => $situation['statut'], 'statut_libelle' => $situation['statut_libelle']];
    }

    /**
     * @param  array<int, int>  $rangs
     */
    /**
     * Soutenance parmi les passages chargés : celle qui a une mention, sinon la plus récente (séances non annulées).
     */
    private function soutenanceChargee(): ?Passage
    {
        return $this->passages
            ->filter(fn (Passage $passage) => $passage->seance?->estSoutenance() && $passage->seance->estModifiable())
            ->sortBy([fn (Passage $a, Passage $b) => ($a->mention === null) <=> ($b->mention === null), fn (Passage $a, Passage $b) => $b->debut <=> $a->debut])
            ->first();
    }

    private function avecRang(InscriptionResource $ressource, array $rangs, bool $detailsVisibles): InscriptionResource
    {
        $ressource->rangDerogation = $rangs[$ressource->resource->id] ?? null;
        $ressource->detailsVisibles = $detailsVisibles;

        return $ressource;
    }

    /**
     * Niveau proposé pour la prochaine inscription : l'année suivante, ou une dérogation après D3.
     *
     * @return array{niveau: string, est_derogation: bool, type: string}
     */
    private function prochaineInscription(): array
    {
        $nombre = $this->inscriptions->where('statut', '!=', StatutInscription::Annulee)->count();
        $derogation = $nombre >= NiveauDoctorat::DUREE_NORMALE;

        return [
            'niveau' => $derogation ? NiveauDoctorat::D3->value : 'D'.($nombre + 1),
            'est_derogation' => $derogation,
            'type' => $nombre === 0 ? 'premiere' : 'reinscription',
        ];
    }
}
