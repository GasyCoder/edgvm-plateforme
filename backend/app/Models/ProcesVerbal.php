<?php

namespace App\Models;

use App\Enums\AvisEvaluation;
use App\Enums\ModaliteAudition;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutInscription;
use App\Enums\StatutSeance;
use App\Enums\TypeSeance;
use App\Enums\VersionFicheEvaluation;
use App\Support\GabaritActe;
use Carbon\CarbonImmutable;
use Database\Factories\ProcesVerbalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * PV d'évaluation d'un passage (séminaire doctoral, état d'avancement) : recopie par la scolarité
 * de la fiche d'évaluation remplie et signée à la main par le comité. C'est une trace dans le dossier :
 * la plateforme rappelle les suites prévues par la fiche, sans rien bloquer.
 */
#[Table('proces_verbaux')]
#[Fillable([
    'passage_id', 'doctorant_id', 'version', 'niveau', 'est_derogation',
    'avis_rapport', 'remarques_rapport', 'credits_accordes', 'articles_publies',
    'avis_document', 'remarques_ecole', 'formations_suivies',
    'avis_comite', 'remarques_generales', 'observation_comite', 'derogation_a_deposer', 'admis', 'ajourne', 'decision_texte', 'evalue_le', 'modalite_audition', 'resultat_notifie_le', 'resultat_notifie_par', 'directeur_en_copie', 'resultat_a_renvoyer',
    'fiche_signee_chemin', 'fiche_signee_nom', 'fiche_signee_type', 'fiche_signee_taille', 'saisi_par',
])]
class ProcesVerbal extends Model
{
    /** @use HasFactory<ProcesVerbalFactory> */
    use HasFactory;

    public const DISQUE = 'local';

    /** Fiche signée : PDF ou photo, 10 Mo au plus */
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    public const TAILLE_MAX_KO = 10240;

    /** Crédits accordés : sur 150 */
    public const CREDITS_MAX = 150;

    /** Non validé : nouvelle présentation dans les deux semaines */
    public const DELAI_NOUVELLE_PRESENTATION_JOURS = 14;

    /** Séances dont les passages reçoivent une fiche d'évaluation */
    public const TYPES_SEANCES = [TypeSeance::Seminaire, TypeSeance::EtatAvancement, TypeSeance::Autre];

    /** Ce que le doctorant reçoit : un changement après l'envoi le remet « à notifier » */
    public const CHAMPS_RESULTAT = [
        'avis_rapport', 'remarques_rapport', 'credits_accordes', 'articles_publies', 'avis_document', 'formations_suivies',
        'avis_comite', 'remarques_generales', 'observation_comite', 'derogation_a_deposer', 'admis', 'ajourne', 'decision_texte', 'evalue_le', 'modalite_audition',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => Inscription::oublierEnAttente());
        static::deleted(fn () => Inscription::oublierEnAttente());
        static::saving(function (ProcesVerbal $pv): void {
            if ($pv->isDirty('admis') && ! $pv->isDirty('ajourne')) {
                $pv->ajourne = false;
            }
            $pv->ajourne = (bool) $pv->ajourne;
            if ($pv->ajourne) {
                $pv->admis = false;
            }
            $pv->decision_texte = trim((string) $pv->decision_texte) ?: null;
        });

        static::updating(function (ProcesVerbal $pv): void {
            if ($pv->getOriginal('resultat_notifie_le') !== null && ! $pv->isDirty('resultat_notifie_le') && $pv->isDirty(self::CHAMPS_RESULTAT)) {
                $pv->resultat_a_renvoyer = true;
            }
        });

        static::deleted(function (ProcesVerbal $pv): void {
            if ($pv->fiche_signee_chemin) {
                Storage::disk(self::DISQUE)->delete($pv->fiche_signee_chemin);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => VersionFicheEvaluation::class,
            'est_derogation' => 'boolean',
            'admis' => 'boolean',
            'ajourne' => 'boolean',
            'modalite_audition' => ModaliteAudition::class,
            'resultat_notifie_le' => 'datetime',
            'directeur_en_copie' => 'boolean',
            'resultat_a_renvoyer' => 'boolean',
            'avis_rapport' => AvisEvaluation::class,
            'avis_document' => AvisEvaluation::class,
            'avis_comite' => AvisEvaluation::class,
            'credits_accordes' => 'integer',
            'articles_publies' => 'integer',
            'formations_suivies' => 'integer',
            'derogation_a_deposer' => 'boolean',
            'evalue_le' => 'immutable_date',
            'fiche_signee_taille' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Passage, $this>
     */
    public function passage(): BelongsTo
    {
        return $this->belongsTo(Passage::class);
    }

    /**
     * @return BelongsTo<Doctorant, $this>
     */
    public function doctorant(): BelongsTo
    {
        return $this->belongsTo(Doctorant::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function saisiPar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }

    /**
     * PV qu'un utilisateur a le droit de voir : ceux des doctorants qu'il voit.
     *
     * @param  Builder<ProcesVerbal>  $query
     */
    public function scopeVisiblesPour(Builder $query, User $user): void
    {
        $query->whereHas('doctorant', fn (Builder $doctorant) => $doctorant->visiblesPour($user));
    }

    /**
     * Une séance de ce type reçoit-elle des fiches d'évaluation ? Les candidats et les soutenances ont leur propre résultat.
     */
    public static function seanceConcernee(Seance $seance): bool
    {
        return in_array($seance->type, self::TYPES_SEANCES, true) && $seance->statut !== StatutSeance::Annulee;
    }

    /** Passage évalué par un PV : celui d'une séance concernée, ou le cas spécial d'une présentation de projet de thèse. */
    public static function passageConcerne(Passage $passage): bool
    {
        return self::seanceConcernee($passage->seance)
            || ($passage->seance->pourCandidats() && $passage->cas_special && $passage->seance->statut !== StatutSeance::Annulee);
    }

    /**
     * Pourquoi le PV de ce passage ne peut pas encore être saisi, ou null s'il le peut.
     */
    public static function raisonSaisieImpossible(Passage $passage): ?string
    {
        return match (true) {
            ! self::passageConcerne($passage) => 'Le PV se saisit pour un séminaire ou un état d\'avancement.',
            $passage->seance->date->isFuture() => 'La saisie du PV s\'ouvre le jour de la séance ('.$passage->seance->date->format('d/m/Y').').',
            default => null,
        };
    }

    /**
     * @param  Builder<ProcesVerbal>  $requete
     */
    public function scopeANotifier(Builder $requete): void
    {
        $requete->where(fn (Builder $q) => $q->whereNull('resultat_notifie_le')->orWhere('resultat_a_renvoyer', true));
    }

    /**
     * @param  Builder<ProcesVerbal>  $requete
     */
    public function scopeNotifies(Builder $requete): void
    {
        $requete->whereNotNull('resultat_notifie_le')->where('resultat_a_renvoyer', false);
    }

    /**
     * Avis « non validé », « ajourné(e) » ou « validé sous réserve », ou dérogation à déposer : la fiche prévoit une suite.
     *
     * @param  Builder<ProcesVerbal>  $requete
     */
    public function scopeAvecSuites(Builder $requete): void
    {
        $requete->where(fn (Builder $q) => $q->whereIn('avis_comite', [AvisEvaluation::NonValide, AvisEvaluation::Ajourne, AvisEvaluation::ValideSousReserve])->orWhere('derogation_a_deposer', true));
    }

    /**
     * PV des passages de ces séances ; 0 : comité tenu hors séance.
     *
     * @param  Builder<ProcesVerbal>  $requete
     * @param  array<int, int|string>  $seances
     */
    public function scopeDesSeances(Builder $requete, array $seances): void
    {
        $requete->where(fn (Builder $q) => $q
            ->whereHas('passage', fn (Builder $passage) => $passage->whereIn('seance_id', $seances))
            ->when(in_array(0, array_map(intval(...), $seances), true), fn (Builder $q) => $q->orWhereNull('passage_id')));
    }

    /**
     * Inscription évaluée : celle de l'année de la séance si elle est à ce niveau, sinon la plus récente à ce niveau
     * (hors dérogation et annulation).
     */
    public function inscriptionEvaluee(): ?Inscription
    {
        $candidates = $this->doctorant->inscriptions()
            ->with('anneeUniversitaire')
            ->where('niveau', $this->niveau)
            ->where('statut', '!=', StatutInscription::Annulee)
            ->get()
            ->sortByDesc(fn (Inscription $inscription) => $inscription->anneeUniversitaire->debut);

        $anneeSeance = $this->passage?->seance?->annee_universitaire_id;

        return $candidates->firstWhere('annee_universitaire_id', $anneeSeance) ?? $candidates->first();
    }

    /**
     * Inscription de l'année qui suit l'inscription évaluée (créée par l'admission ou saisie à la main), ou null.
     */
    public function inscriptionSuivante(): ?Inscription
    {
        $debut = $this->inscriptionEvaluee()?->anneeUniversitaire->debut;

        return $debut === null ? null : $this->doctorant->inscriptions()
            ->with(['anneeUniversitaire', 'frais'])
            ->where('statut', '!=', StatutInscription::Annulee)
            ->whereHas('anneeUniversitaire', fn (Builder $q) => $q->where('debut', '>', $debut))
            ->get()
            ->sortBy(fn (Inscription $inscription) => $inscription->anneeUniversitaire->debut)
            ->first();
    }

    /**
     * Inscription du doctorant pour l'année de la séance, sinon la courante, sinon la dernière (pas encore réinscrit) ;
     * jamais celle créée par un résultat pas encore envoyé (le doctorant est encore évalué à son niveau d'avant).
     */
    public static function inscriptionPour(Passage $passage): ?Inscription
    {
        $doctorant = $passage->doctorant;
        $annee = $passage->seance->annee_universitaire_id;

        if ($annee !== null) {
            $inscription = $doctorant->inscriptions()->annoncees()->where('annee_universitaire_id', $annee)->first();
            if ($inscription !== null) {
                return $inscription;
            }
        }

        return $doctorant->inscriptionConnue();
    }

    /**
     * Version de la fiche selon l'inscription : D1 (hors dérogation) remplit la fiche « projet de thèse », les autres la fiche « document de thèse ».
     */
    public static function versionPour(?Inscription $inscription): VersionFicheEvaluation
    {
        return $inscription !== null && $inscription->niveau === NiveauDoctorat::D1 && ! $inscription->est_derogation
            ? VersionFicheEvaluation::ProjetThese
            : VersionFicheEvaluation::These;
    }

    /**
     * Ce que la fiche prévoit après cet avis : corrections, nouvelle présentation, dérogation à déposer.
     *
     * @return array<int, array{type: string, message: string, echeance: ?string, en_retard: bool}>
     */
    public function rappels(): array
    {
        $rappels = [];

        if ($this->avis_comite === AvisEvaluation::NonValide) {
            $echeance = CarbonImmutable::parse($this->evalue_le)->addDays(self::DELAI_NOUVELLE_PRESENTATION_JOURS);
            $rappels[] = [
                'type' => 'nouvelle_presentation',
                'message' => "Présenter le document modifié (et éventuellement un exposé) avant le {$echeance->format('d/m/Y')}.",
                'echeance' => $echeance->toDateString(),
                'en_retard' => $echeance->isBefore(today()),
            ];
        }

        if ($this->avis_comite === AvisEvaluation::Ajourne) {
            $rappels[] = ['type' => 'ajournement', 'message' => 'Présenter de nouveau le travail lors d\'une prochaine évaluation.', 'echeance' => null, 'en_retard' => false];
        }

        if ($this->avis_comite === AvisEvaluation::ValideSousReserve) {
            $rappels[] = ['type' => 'corrections', 'message' => 'Apporter les modifications demandées par le jury.', 'echeance' => null, 'en_retard' => false];
        }

        if ($this->derogation_a_deposer) {
            $rappels[] = ['type' => 'derogation', 'message' => 'Déposer la demande de dérogation.', 'echeance' => null, 'en_retard' => false];
        }

        return $rappels;
    }

    /**
     * Résultat tel qu'il est annoncé au doctorant (et à son directeur) : avis, admission, inscription suivante, suites ;
     * ni décision ni inscription avec une dérogation, comme sur la fiche.
     *
     * @return array<string, ?string>
     */
    public function detailsResultat(bool $avecFrais = true): array
    {
        $suivante = $this->admis && ! $this->concerneDerogation() ? $this->inscriptionSuivante() : null;
        $frais = $suivante?->frais->whereNull('annule_le')->sum(fn (FraisDoctorant $f) => $f->montant - $f->montant_paye) ?? 0;

        return [
            'Évaluation' => GabaritActe::dateLongue($this->evalue_le).($this->passage?->seance ? ', '.$this->passage->seance->intitule() : ''),
            'Avis du comité de suivi' => $this->avis_comite->libelle(),
            'Crédits accordés' => $this->credits_accordes !== null ? $this->credits_accordes.' sur '.self::CREDITS_MAX : null,
            'Décision du Conseil' => $this->decisionSurFiche(),
            'Inscription' => $suivante ? "{$suivante->niveau->value} pour {$suivante->anneeUniversitaire->libelle} ({$suivante->statut->libelle()})" : null,
            'Frais à régler' => $avecFrais && $frais > 0 ? number_format($frais, 0, ',', "\u{00A0}")."\u{00A0}Ar, auprès de la scolarité" : null,
            'Suites à donner' => collect($this->rappels())->pluck('message')->implode(' ') ?: null,
        ];
    }

    /**
     * Le même résultat en une phrase (cloche) : « Avis du comité : Validé. Admis : oui. Inscrit en D2 pour 2027-2028. »
     */
    public function phraseResultat(): string
    {
        $suivante = $this->admis && ! $this->concerneDerogation() ? $this->inscriptionSuivante() : null;

        return collect([
            'Avis du comité : '.$this->avis_comite->libelle().'.',
            $this->decisionSurFiche() === null ? null : 'Décision du Conseil : '.$this->decisionSurFiche().'.',
            $suivante ? "Inscrit en {$suivante->niveau->value} pour {$suivante->anneeUniversitaire->libelle}." : null,
            ...collect($this->rappels())->pluck('message')->all(),
        ])->filter()->implode(' ');
    }

    /**
     * Décision du Conseil de l'École Doctorale : le texte libre saisi, sinon « Ajourné » ou « Ajournée », « Non admis »,
     * « Admis en D2 pour l'année universitaire 2027-2028 »... ; null tant que rien n'est choisi.
     */
    public function decisionConseil(): ?string
    {
        if ($this->decision_texte) {
            return $this->decision_texte;
        }
        if ($this->ajourne) {
            return match ($this->doctorant?->genre) {
                'F' => 'Ajournée',
                'M' => 'Ajourné',
                default => 'Ajourné(e)',
            };
        }
        $suivante = $this->admis ? $this->inscriptionSuivante() : null;

        return match (true) {
            $this->admis === null => null,
            $this->admis === false => 'Non admis',
            $suivante === null => 'Admis',
            default => 'Admis en '.($suivante->est_derogation ? 'année de dérogation' : $suivante->niveau->value)." pour l'année universitaire ".$suivante->anneeUniversitaire->libelle,
        };
    }

    /**
     * Dérogation en cours, cochée, décidée par le Conseil ou demandée dans les remarques d'un D3 (« Dérogation obligatoire »).
     */
    public function concerneDerogation(): bool
    {
        if ($this->est_derogation || $this->derogation_a_deposer) {
            return true;
        }

        $remarques = $this->niveau === NiveauDoctorat::D3->value ? "{$this->remarques_generales} {$this->observation_comite}" : '';

        return preg_match('/(?<!pas de |pas de demande de |sans |sans demande de |aucune |aucune demande de )derogation/', Str::lower(Str::ascii("{$this->decisionConseil()} {$remarques}"))) === 1;
    }

    /**
     * Décision imprimée sur la fiche d'évaluation : jamais avec une dérogation ou une demande de dérogation (demandé par l'utilisateur).
     */
    public function decisionSurFiche(): ?string
    {
        return $this->concerneDerogation() ? null : $this->decisionConseil();
    }

    /**
     * Présentiel ou visioconférence : celle choisie dans le PV, sinon celle du passage ; null pour un comité hors séance sans choix.
     */
    public function modaliteAudition(): ?ModaliteAudition
    {
        return $this->modalite_audition ?? $this->passage?->modaliteAudition();
    }

    /** Résultat visible par le doctorant : notifié par l'École, et pas modifié depuis (il attend alors le nouvel envoi). */
    public function resultatAnnonce(): bool
    {
        return $this->resultat_notifie_le !== null && ! $this->resultat_a_renvoyer;
    }

    public function aFicheSignee(): bool
    {
        return $this->fiche_signee_chemin !== null;
    }

    public function ficheSigneeSAffiche(): bool
    {
        return $this->fiche_signee_type === 'application/pdf' || str_starts_with((string) $this->fiche_signee_type, 'image/');
    }
}
