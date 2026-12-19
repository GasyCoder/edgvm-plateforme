<?php

namespace App\Models;

use App\Enums\DecisionCandidature;
use App\Enums\StatutDoctorant;
use App\Enums\StatutSeance;
use App\Enums\TypeSeance;
use App\Support\SituationFinanciere;
use Carbon\CarbonImmutable;
use Database\Factories\SeanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Séance de communication (séminaire doctoral, état d'avancement...) : des doctorants passent l'un après l'autre,
 * chacun devant ses modérateurs et son jury.
 */
#[Table('seances')]
#[Fillable(['type', 'titre', 'description', 'lieu', 'date', 'heure_debut', 'duree_passage', 'duree_questions', 'pause', 'suit_seance_id', 'ecart_suite', 'pauses', 'annee_universitaire_id', 'exige_paiement_solde', 'statut', 'convocations_envoyees_le', 'annoncee_le', 'cree_par'])]
class Seance extends Model
{
    /** @use HasFactory<SeanceFactory> */
    use HasFactory;

    /** Heure de l'École : celle des passages */
    public const FUSEAU = 'Indian/Antananarivo';

    /**
     * @return HasMany<Passage, $this>
     */
    public function passages(): HasMany
    {
        return $this->hasMany(Passage::class)->orderBy('debut')->orderBy('ordre');
    }

    /** N° d'un passage au programme complet (dès 1), le même sur toutes les versions du programme et sur sa fiche d'évaluation. */
    public function numeroDe(Passage $passage): int
    {
        return (int) $this->loadMissing('passages')->passages->search(fn (Passage $autre): bool => $autre->id === $passage->id) + 1;
    }

    /**
     * Séance du même jour à la fin de laquelle celle-ci commence.
     *
     * @return BelongsTo<Seance, $this>
     */
    public function precedente(): BelongsTo
    {
        return $this->belongsTo(Seance::class, 'suit_seance_id');
    }

    /**
     * Séance qui commence à la fin de celle-ci.
     *
     * @return HasOne<Seance, $this>
     */
    public function suivante(): HasOne
    {
        return $this->hasOne(Seance::class, 'suit_seance_id');
    }

    /** Fin du dernier passage, ou le début de la séance si elle n'en a pas encore. */
    public function finPrevue(): CarbonImmutable
    {
        $fin = $this->passages()->reorder()->max('fin');

        return $fin === null ? $this->commencement() : CarbonImmutable::parse($fin);
    }

    /**
     * @return BelongsTo<AnneeUniversitaire, $this>
     */
    public function anneeUniversitaire(): BelongsTo
    {
        return $this->belongsTo(AnneeUniversitaire::class);
    }

    /** Début de la séance (date et heure de début) */
    public function commencement(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date->toDateString().' '.substr((string) $this->heure_debut, 0, 5));
    }

    /**
     * Pourquoi ce doctorant ne peut pas être programmé, ou null s'il le peut. Une présentation de projet de thèse reçoit
     * les candidats et, en cas spécial, un doctorant actif qui présente son avancement.
     */
    public function raisonInadmissible(Doctorant $doctorant): ?string
    {
        if ($doctorant->estCandidat()) {
            if ($this->pourCandidats()) {
                return $doctorant->decision_candidature === DecisionCandidature::NonAdmis ? 'Candidature non retenue.' : null;
            }

            return 'Candidat : il passe d\'abord à une présentation de projet de thèse.';
        }

        if ($doctorant->statut !== StatutDoctorant::Actif) {
            return 'Dossier '.mb_strtolower($doctorant->statut->libelle()).'.';
        }

        if ($this->estSoutenance()) {
            if ($doctorant->livre_final_depose_le === null) {
                return 'Livre final non déposé (après la commission de lecture et les corrections).';
            }

            $soutenue = $doctorant->passagesSoutenance()->whereNotNull('mention')->where('seance_id', '!=', $this->id)->with('seance')->first();
            if ($soutenue !== null) {
                return 'Thèse déjà soutenue le '.$soutenue->debut->format('d/m/Y').'.';
            }
        }

        if ($this->exige_paiement_solde) {
            $reste = SituationFinanciere::pour($doctorant)['reste'];

            if ($reste > 0) {
                return 'Paiement non soldé : reste '.number_format($reste, 0, ',', "\u{00A0}")."\u{00A0}Ar.";
            }
        }

        return null;
    }

    /**
     * Séances visibles : toutes pour l'administration ; pour un doctorant, celles où il passe ;
     * pour un membre d'équipe, celles des doctorants de ses équipes ou celles où il intervient (même e-mail).
     * Une soutenance annoncée est publique : tous les doctorants et membres d'équipe la voient.
     *
     * @param  Builder<Seance>  $query
     */
    public function scopeVisiblesPour(Builder $query, User $user): void
    {
        if ($user->estSuperAdmin()) {
            return;
        }

        $annoncee = fn (Builder $q) => $q->where('type', TypeSeance::Soutenance->value)->whereNotNull('annoncee_le')->where('statut', '!=', StatutSeance::Annulee->value);

        if ($user->estDoctorant()) {
            $query->where(fn (Builder $q) => $q->whereHas('passages', fn (Builder $p) => $p->where('doctorant_id', $user->doctorant?->id ?? 0))->orWhere($annoncee));

            return;
        }

        $query->where(fn (Builder $q) => $q->whereHas('passages', fn (Builder $p) => $p
            ->whereHas('doctorant', fn (Builder $d) => $d->whereIn('equipe_accueil_id', $user->idsEquipesSuivies()))
            ->orWhereHas('intervenants', fn (Builder $m) => $m->where('email', $user->email)))
            ->orWhere($annoncee));
    }

    /**
     * Séances dont un doctorant peut ouvrir le programme complet : publiées, où il passe lui-même (toutes les années, pour ses
     * archives), ou séances de communication de l'année en cours où passent des doctorants de son niveau. Jamais la sélection des candidats ni une
     * soutenance où il ne passe pas.
     *
     * @param  Builder<Seance>  $query
     */
    public function scopeAuProgrammeDe(Builder $query, Doctorant $doctorant): void
    {
        $query->where('statut', StatutSeance::Publiee->value)
            ->where(fn (Builder $q) => $q
                ->whereHas('passages', fn (Builder $p) => $p->where('doctorant_id', $doctorant->id))
                ->orWhere(fn (Builder $communication) => $communication
                    ->where('annee_universitaire_id', AnneeUniversitaire::courante()?->id)
                    ->whereNotIn('type', [TypeSeance::PresentationProjet->value, TypeSeance::Soutenance->value])
                    ->whereHas('passages.doctorant', fn (Builder $d) => $d->duNiveauDe($doctorant))));
    }

    /**
     * Séances à venir où placer un passage de la séance donnée : non annulées, et une soutenance seulement avec une soutenance.
     *
     * @param  Builder<Seance>  $query
     */
    public function scopeAccueillent(Builder $query, Seance $origine): void
    {
        $query->where('statut', '!=', StatutSeance::Annulee->value)
            ->whereDate('date', '>=', today())
            ->where('type', $origine->estSoutenance() ? '=' : '!=', TypeSeance::Soutenance->value);
    }

    /**
     * Passages que ce compte a le droit de lire : un doctorant, le sien ; un membre d'équipe, ceux de ses doctorants
     * et ceux où il intervient. Une soutenance annoncée est publique : tous ses passages sont visibles.
     *
     * @return Collection<int, Passage>
     */
    public function passagesVisiblesPour(User $user): Collection
    {
        $equipes = $user->estMembreEad() ? array_map('intval', $user->idsEquipesSuivies()) : [];
        $publique = $this->estSoutenance() && $this->annoncee_le !== null;

        return $this->passages->each->setRelation('seance', $this)->filter(fn (Passage $passage): bool => match (true) {
            $publique, $user->estSuperAdmin() => true,
            $user->estDoctorant() => $passage->doctorant_id === $user->doctorant?->id,
            default => in_array($passage->doctorant->equipe_accueil_id, $equipes, true)
                || $passage->intervenants->contains(fn (MembreEquipe $membre) => $membre->email && $membre->email === $user->email),
        })->values();
    }

    /** « Séminaire doctoral de décembre », ou « État d'avancement, EAD 1 » si le titre ne dit pas déjà le type. */
    public function intitule(): string
    {
        return str_starts_with(mb_strtolower($this->titre), mb_strtolower($this->type->libelle()))
            ? $this->titre
            : $this->type->libelle().', '.$this->titre;
    }

    /** Séance réservée aux retardataires : son titre le dit. */
    public function pourRetardataires(): bool
    {
        return str_contains(mb_strtolower((string) $this->titre), 'retardataire');
    }

    /** Code du QR imprimé sur la fiche de programme, créé à la première demande et gardé ensuite. */
    public function codeVerification(): string
    {
        if ($this->code_verification === null) {
            static::withoutTimestamps(fn () => static::query()->whereKey($this->id)->whereNull('code_verification')->update(['code_verification' => Str::random(24)]));
            $this->setAttribute('code_verification', static::query()->whereKey($this->id)->value('code_verification'))->syncOriginalAttribute('code_verification');
        }

        return $this->code_verification;
    }

    /** Doctorant déjà inscrit dans une présentation de projet de thèse (un candidat admis garde sa candidature). */
    public function estCasSpecial(Doctorant $doctorant): bool
    {
        return $this->pourCandidats() && ! $doctorant->estCandidat();
    }

    /** Au moins un doctorant déjà inscrit parmi les passages chargés. */
    public function aDesCasSpeciaux(): bool
    {
        return $this->pourCandidats() && $this->passages->contains('cas_special', true);
    }

    /** Séance de sélection : les candidats présentent leur projet de thèse devant le jury. */
    public function pourCandidats(): bool
    {
        return $this->type === TypeSeance::PresentationProjet;
    }

    /** Soutenance de thèse : jury (président, rapporteurs, examinateurs, directeur), annonce publique, résultat. */
    /** Son dernier passage est fini, à l'heure de Madagascar (les heures des passages sont locales, sans fuseau). */
    public function estTerminee(): bool
    {
        $fin = $this->passages->max('fin') ?? $this->date->endOfDay();

        return $fin->format('Y-m-d H:i') <= now(self::FUSEAU)->format('Y-m-d H:i');
    }

    public function estSoutenance(): bool
    {
        return $this->type === TypeSeance::Soutenance;
    }

    public function estModifiable(): bool
    {
        return $this->statut !== StatutSeance::Annulee;
    }

    /** « 5 min de présentation et 5 min de questions et réponses », si le partage est précisé. */
    public function deroulementPassage(): ?string
    {
        return $this->duree_questions && $this->duree_questions < $this->duree_passage
            ? ($this->duree_passage - $this->duree_questions).' min de présentation et '.$this->duree_questions.' min de questions et réponses'
            : null;
    }

    protected function casts(): array
    {
        return [
            'type' => TypeSeance::class,
            'statut' => StatutSeance::class,
            'date' => 'date',
            'duree_passage' => 'integer',
            'duree_questions' => 'integer',
            'pause' => 'integer',
            'suit_seance_id' => 'integer',
            'ecart_suite' => 'integer',
            'pauses' => 'array',
            'exige_paiement_solde' => 'boolean',
            'convocations_envoyees_le' => 'datetime',
            'annoncee_le' => 'datetime',
        ];
    }
}
