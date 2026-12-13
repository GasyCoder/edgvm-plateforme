<?php

namespace App\Models;

use App\Enums\CanalDiffusion;
use App\Enums\CibleDiffusion;
use App\Enums\StatutDiffusion;
use App\Enums\StatutEnvoi;
use App\Enums\SujetDiffusion;
use App\Support\Courriel;
use App\Support\Sms;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Message (e-mail, SMS ou les deux) écrit par l'École pour les doctorants, les membres d'équipe ou les deux : d'abord un brouillon, puis envoyé
 * une seule fois (il ne se modifie plus, l'historique est gardé).
 */
#[Table('diffusions')]
#[Fillable(['canal', 'objet', 'contenu', 'texte_sms', 'sujet', 'seance_id', 'cible', 'equipe_accueil_id', 'niveau', 'personnes', 'statut', 'cree_par', 'envoyee_le'])]
class Diffusion extends Model
{
    /** @var array<string, string> */
    protected $attributes = ['canal' => 'email'];

    protected static function booted(): void
    {
        /* Un par un : chaque pièce efface son fichier */
        static::deleting(fn (Diffusion $diffusion) => $diffusion->pieces()->get()->each->delete());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'canal' => CanalDiffusion::class,
            'sujet' => SujetDiffusion::class,
            'cible' => CibleDiffusion::class,
            'statut' => StatutDiffusion::class,
            'envoyee_le' => 'datetime',
            'personnes' => 'array',
        ];
    }

    /**
     * @return HasMany<PieceDiffusion, $this>
     */
    public function pieces(): HasMany
    {
        return $this->hasMany(PieceDiffusion::class)->orderBy('id');
    }

    /**
     * @return HasMany<DestinataireDiffusion, $this>
     */
    public function destinataires(): HasMany
    {
        return $this->hasMany(DestinataireDiffusion::class);
    }

    /**
     * @return BelongsTo<Seance, $this>
     */
    public function seance(): BelongsTo
    {
        return $this->belongsTo(Seance::class);
    }

    /**
     * @return BelongsTo<EquipeAccueil, $this>
     */
    public function equipeAccueil(): BelongsTo
    {
        return $this->belongsTo(EquipeAccueil::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par');
    }

    /**
     * Nombre de personnes, d'envois faits et d'échecs (pour `withCount` et `loadCount`).
     *
     * @return array<int|string, mixed>
     */
    public static function suivi(): array
    {
        return [
            'destinataires',
            'destinataires as emails_count' => fn (Builder $d) => $d->whereNotNull('statut'),
            'destinataires as envoyes_count' => fn (Builder $d) => $d->where('statut', StatutEnvoi::Envoye->value),
            'destinataires as echecs_count' => fn (Builder $d) => $d->where('statut', StatutEnvoi::Echec->value),
            'destinataires as sms_count' => fn (Builder $d) => $d->whereNotNull('statut_sms'),
            'destinataires as sms_envoyes_count' => fn (Builder $d) => $d->where('statut_sms', StatutEnvoi::Envoye->value),
            'destinataires as sms_echecs_count' => fn (Builder $d) => $d->where('statut_sms', StatutEnvoi::Echec->value),
        ];
    }

    public function estBrouillon(): bool
    {
        return $this->statut === StatutDiffusion::Brouillon;
    }

    /** Le message en texte simple, sur une ligne */
    public function texte(): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(Courriel::enTexte((string) $this->contenu), ENT_QUOTES | ENT_HTML5)));
    }

    /**
     * Ce qui manque avant l'envoi, par champ du formulaire.
     *
     * @return array<string, string>
     */
    public function manques(): array
    {
        return array_filter([
            'canal' => $this->canal->parSms() && ! Sms::disponible() ? 'Les SMS ne sont pas encore configurés : voyez Paramètres, SMS.' : null,
            'texte_sms' => $this->canal->parSms() && blank(trim((string) $this->texte_sms)) ? 'Écrivez le texte du SMS.' : null,
            'objet' => $this->canal->parEmail() && blank($this->objet) ? 'Indiquez l\'objet de l\'e-mail.' : null,
            'contenu' => $this->canal->parEmail() && $this->texte() === '' ? 'Écrivez le message.' : null,
            'seance_id' => $this->sujet === SujetDiffusion::Seance && $this->seance_id === null ? 'Choisissez la séance concernée.' : null,
            'personnes' => $this->cible === CibleDiffusion::Personnes && blank($this->personnes) ? 'Ajoutez au moins une personne.' : null,
        ]);
    }

    /**
     * « En lien avec » : le sujet et, pour une séance, sa date et son lieu. Vide pour une information générale.
     *
     * @return array<string, ?string>
     */
    public function details(): array
    {
        if ($this->sujet === SujetDiffusion::Information) {
            return [];
        }

        if ($this->sujet !== SujetDiffusion::Seance || $this->seance === null) {
            return ['Concerne' => $this->sujet->libelle()];
        }

        return [
            'Concerne' => $this->seance->intitule(),
            'Date' => Courriel::date($this->seance->date),
            'Heure' => $this->seance->commencement()->format('H:i'),
            'Lieu' => $this->seance->lieu,
        ];
    }
}
