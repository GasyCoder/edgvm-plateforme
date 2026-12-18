<?php

namespace App\Models;

use App\Enums\AvisEvaluation;
use App\Enums\DecisionCandidature;
use App\Enums\MentionSoutenance;
use App\Enums\ModaliteAudition;
use App\Enums\RoleIntervenant;
use App\Enums\StatutDoctorant;
use App\Enums\StatutSeance;
use App\Enums\TypeSeance;
use App\Notifications\DecisionCandidature as DecisionCandidatureNotification;
use App\Support\RythmeEnvoi;
use Database\Factories\PassageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/**
 * Passage d'un doctorant lors d'une séance : créneau, sujet présenté, modérateurs et jury.
 */
#[Table('passages')]
#[Fillable(['doctorant_id', 'cas_special', 'debut', 'fin', 'sujet', 'specialite', 'decision', 'avis_projet', 'remarques_projet', 'modalite_audition', 'decision_observation', 'decision_notifiee_le', 'mention', 'pv_soutenance_chemin', 'pv_soutenance_nom', 'pv_soutenance_type', 'ordre', 'convoque_le', 'convocation_empreinte'])]
class Passage extends Model
{
    /** @use HasFactory<PassageFactory> */
    use HasFactory;

    /** PV de soutenance signé : disque privé, formats et poids acceptés */
    public const DISQUE = 'local';

    public const PV_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    public const PV_TAILLE_MAX_KO = 10240;

    protected static function booted(): void
    {
        static::deleted(fn (Passage $passage) => $passage->pv_soutenance_chemin ? Storage::disk(self::DISQUE)->delete($passage->pv_soutenance_chemin) : null);
    }

    /**
     * Le sujet saisi dans une séance s'écrit en majuscules, comme celui du dossier.
     *
     * @return Attribute<?string, ?string>
     */
    protected function sujet(): Attribute
    {
        return Attribute::set(fn (?string $sujet): ?string => $sujet === null ? null : mb_strtoupper($sujet));
    }

    /**
     * @return BelongsTo<Seance, $this>
     */
    public function seance(): BelongsTo
    {
        return $this->belongsTo(Seance::class);
    }

    /**
     * @return BelongsTo<Doctorant, $this>
     */
    public function doctorant(): BelongsTo
    {
        return $this->belongsTo(Doctorant::class);
    }

    /**
     * PV d'évaluation saisi après la séance (séminaire, état d'avancement).
     *
     * @return HasOne<ProcesVerbal, $this>
     */
    public function procesVerbal(): HasOne
    {
        return $this->hasOne(ProcesVerbal::class);
    }

    /**
     * Modérateurs et jury (personnes des équipes d'accueil), avec leur rôle.
     *
     * @return BelongsToMany<MembreEquipe, $this>
     */
    public function intervenants(): BelongsToMany
    {
        return $this->belongsToMany(MembreEquipe::class, 'intervenants_passage')
            ->withPivot('role', 'ordre')
            ->withTimestamps()
            ->orderByRaw("CASE intervenants_passage.role WHEN 'moderateur' THEN 0 WHEN 'president' THEN 1 WHEN 'rapporteur_interne' THEN 2 WHEN 'rapporteur_externe' THEN 3 WHEN 'rapporteur' THEN 4 WHEN 'examinateur' THEN 5 WHEN 'directeur' THEN 6 WHEN 'co_directeur' THEN 7 WHEN 'co_encadrant' THEN 8 ELSE 9 END")
            ->orderBy('intervenants_passage.ordre')
            ->orderBy('membres_equipe.nom');
    }

    /**
     * Noms des intervenants ayant l'un de ces rôles : « Pr RAKOTO Jean, Dr RABE Hery ».
     * Avec $avecRole, chaque nom est suivi de son rôle : « Pr RAKOTO Jean (Président du jury) ».
     *
     * @param  array<int, RoleIntervenant>  $roles
     */
    public function nomsIntervenants(array $roles, bool $avecRole = false): string
    {
        return implode(', ', $this->listeIntervenants($roles, $avecRole));
    }

    /**
     * Les mêmes noms, un par élément.
     *
     * @param  array<int, RoleIntervenant>  $roles
     * @return array<int, string>
     */
    public function listeIntervenants(array $roles, bool $avecRole = false): array
    {
        $valeurs = array_map(fn (RoleIntervenant $role) => $role->value, $roles);

        return $this->intervenants
            ->filter(fn (MembreEquipe $membre) => in_array($membre->pivot->role, $valeurs, true))
            ->map(fn (MembreEquipe $membre) => $membre->nomAvecTitre().($avecRole ? ' ('.RoleIntervenant::from($membre->pivot->role)->libelle().')' : ''))
            ->values()
            ->all();
    }

    /** Tout le jury, rôle compris (sans les modérateurs). */
    public function juryDecrit(): string
    {
        return $this->nomsIntervenants(array_values(array_filter(RoleIntervenant::cases(), fn (RoleIntervenant $role) => $role->estJury())), true);
    }

    /**
     * Présentation du projet d'un candidat. Faux pour un doctorant déjà inscrit ajouté à la même séance (cas spécial) :
     * il présente son avancement et reçoit un PV, pas une décision de candidature.
     */
    public function estCandidature(): bool
    {
        return $this->seance->pourCandidats() && ! $this->cas_special;
    }

    /** Une fiche d'évaluation s'imprime depuis le programme : évaluation d'un doctorant, ou candidature. */
    public function aFicheEvaluation(): bool
    {
        return ProcesVerbal::passageConcerne($this) || ($this->estCandidature() && $this->seance->statut !== StatutSeance::Annulee);
    }

    /** Thèse soutenue : le jury a rendu sa mention. */
    public function estSoutenue(): bool
    {
        return $this->mention !== null;
    }

    /**
     * Soutenances déjà tenues (séance non annulée, aujourd'hui ou avant), à évaluer d'après le PV du jury.
     *
     * @param  Builder<Passage>  $requete
     */
    public function scopeSoutenancesTenues(Builder $requete): void
    {
        $requete->whereHas('seance', fn (Builder $seance) => $seance
            ->where('type', TypeSeance::Soutenance->value)
            ->where('statut', '!=', StatutSeance::Annulee->value)
            ->whereDate('date', '<=', today()));
    }

    /**
     * @param  Builder<Passage>  $requete
     */
    public function scopeSoutenancesAEvaluer(Builder $requete): void
    {
        $requete->soutenancesTenues()->whereNull('mention');
    }

    /**
     * Candidats passés à une présentation de projet déjà tenue (séance non annulée, aujourd'hui ou avant), sans les cas spéciaux.
     *
     * @param  Builder<Passage>  $requete
     */
    public function scopeCandidatures(Builder $requete): void
    {
        $requete->where('passages.cas_special', false)->whereHas('seance', fn (Builder $seance) => $seance
            ->where('type', TypeSeance::PresentationProjet->value)
            ->where('statut', '!=', StatutSeance::Annulee->value)
            ->whereDate('date', '<=', today()));
    }

    /**
     * Candidature encore à suivre : le candidat n'est pas admis et la décision du jury est à saisir,
     * à appliquer (admission) ou à lui annoncer (ajourné ou non admis pas encore informé).
     *
     * @param  Builder<Passage>  $requete
     */
    public function scopeCandidaturesASuivre(Builder $requete): void
    {
        $requete->candidatures()
            ->whereHas('doctorant', fn (Builder $doctorant) => $doctorant->where('statut', StatutDoctorant::Candidat->value))
            ->where(fn (Builder $q) => $q
                ->whereNull('decision')
                ->orWhere('decision', DecisionCandidature::Admis->value)
                ->orWhereNull('decision_notifiee_le'));
    }

    /**
     * Candidat passé devant le jury dont l'évaluation reste à saisir.
     *
     * @param  Builder<Passage>  $requete
     */
    public function scopeCandidaturesAEvaluer(Builder $requete): void
    {
        $requete->candidaturesASuivre()->whereNull('decision');
    }

    /**
     * Décision saisie, à appliquer : admission à prononcer, ou ajourné et non admis à informer.
     *
     * @param  Builder<Passage>  $requete
     */
    public function scopeCandidaturesATraiter(Builder $requete): void
    {
        $requete->candidaturesASuivre()->whereNotNull('decision');
    }

    /**
     * Décision envoyée : candidat informé, ou admis devenu doctorant.
     *
     * @param  Builder<Passage>  $requete
     */
    public function scopeCandidaturesSuivies(Builder $requete): void
    {
        $requete->candidatures()->whereNotIn('passages.id', self::query()->candidaturesASuivre()->select('passages.id'));
    }

    /**
     * Où en est la candidature : decision_a_saisir, a_admettre, a_informer, informe ou admis (devenu doctorant).
     */
    public function etatCandidature(): string
    {
        return match (true) {
            $this->doctorant->statut !== StatutDoctorant::Candidat => 'admis',
            $this->decision === null => 'decision_a_saisir',
            $this->decision === DecisionCandidature::Admis => 'a_admettre',
            $this->decision_notifiee_le === null => 'a_informer',
            default => 'informe',
        };
    }

    /**
     * Ce qui peut être renvoyé au candidat : « decision » (ajourné ou non admis déjà informé),
     * « admission » (admis devenu doctorant par la plateforme), sinon null.
     */
    public function renvoi(): ?string
    {
        $candidat = $this->doctorant->statut === StatutDoctorant::Candidat;

        return match (true) {
            $candidat && $this->decision !== null && $this->decision !== DecisionCandidature::Admis && $this->decision_notifiee_le !== null => 'decision',
            ! $candidat && $this->decision === DecisionCandidature::Admis && $this->doctorant->admis_le !== null => 'admission',
            default => null,
        };
    }

    /**
     * Pourquoi rien ne peut être renvoyé pour ce passage.
     */
    public function raisonSansRenvoi(): string
    {
        return match ($this->etatCandidature()) {
            'decision_a_saisir' => 'Évaluation à saisir.',
            'a_admettre' => 'Admission à prononcer d\'abord.',
            'a_informer' => 'Pas encore informé : utilisez « Informer ».',
            default => 'Devenu doctorant : seul l\'e-mail d\'admission se renvoie.',
        };
    }

    /**
     * Annonce par e-mail sa décision à un candidat ajourné ou non admis, et note la date d'envoi.
     */
    public function informerDecision(): void
    {
        $this->doctorant->user?->notify((new DecisionCandidatureNotification($this))->delay(['mail' => RythmeEnvoi::prochain()]));
        $this->update(['decision_notifiee_le' => now()]);
    }

    /**
     * Ce que dit la convocation : si l'une de ces informations change, le passage est à reconvoquer.
     */
    public function empreinteConvocation(): string
    {
        $this->loadMissing(['seance', 'intervenants']);

        return hash('sha256', json_encode([
            $this->seance->titre,
            $this->seance->lieu,
            $this->debut->format('Y-m-d H:i'),
            $this->fin->format('Y-m-d H:i'),
            $this->sujet,
            $this->intervenants->map(fn (MembreEquipe $membre) => $membre->id.':'.$membre->pivot->role)->sort()->values()->all(),
        ]));
    }

    /**
     * « jamais » envoyée, « a_jour », ou « modifiee » depuis l'envoi.
     */
    public function etatConvocation(): string
    {
        return match (true) {
            $this->convoque_le === null => 'jamais',
            /* Convoqué avant que l'empreinte existe : on ne le compte pas comme modifié. */
            $this->convocation_empreinte === null => 'a_jour',
            $this->convocation_empreinte !== $this->empreinteConvocation() => 'modifiee',
            default => 'a_jour',
        };
    }

    /** Présentiel ou visioconférence : celle choisie dans l'évaluation, sinon déduite du lieu de la séance. */
    public function modaliteAudition(): ModaliteAudition
    {
        return $this->modalite_audition ?? ModaliteAudition::deduite($this->seance);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cas_special' => 'boolean',
            'debut' => 'immutable_datetime',
            'fin' => 'immutable_datetime',
            'ordre' => 'integer',
            'convoque_le' => 'datetime',
            'decision' => DecisionCandidature::class,
            'avis_projet' => AvisEvaluation::class,
            'modalite_audition' => ModaliteAudition::class,
            'decision_notifiee_le' => 'datetime',
            'mention' => MentionSoutenance::class,
        ];
    }
}
