<?php

namespace App\Models;

use App\Enums\CibleDiffusion;
use App\Enums\StatutDiffusion;
use App\Enums\StatutEnvoi;
use App\Enums\SujetDiffusion;
use App\Support\Courriel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * E-mail écrit par l'École pour les doctorants, les membres d'équipe ou les deux : d'abord un brouillon, puis envoyé
 * une seule fois (il ne se modifie plus, l'historique est gardé).
 */
#[Table('diffusions')]
#[Fillable(['objet', 'contenu', 'sujet', 'seance_id', 'cible', 'equipe_accueil_id', 'niveau', 'personnes', 'statut', 'cree_par', 'envoyee_le'])]
class Diffusion extends Model
{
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
            'destinataires as envoyes_count' => fn (Builder $d) => $d->where('statut', StatutEnvoi::Envoye->value),
            'destinataires as echecs_count' => fn (Builder $d) => $d->where('statut', StatutEnvoi::Echec->value),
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
            'objet' => blank($this->objet) ? 'Indiquez l\'objet de l\'e-mail.' : null,
            'contenu' => $this->texte() === '' ? 'Écrivez le message.' : null,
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
