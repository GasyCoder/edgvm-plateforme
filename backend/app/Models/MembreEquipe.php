<?php

namespace App\Models;

use App\Enums\FonctionMembre;
use Database\Factories\MembreEquipeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Membre d'équipe : responsable, encadrant (directeur de thèse) ou membre d'une équipe d'accueil,
 * ou personne extérieure sans équipe. Répertoire réutilisé pour les modérateurs et les jurys.
 */
#[Table('membres_equipe')]
#[Fillable(['equipe_accueil_id', 'nom', 'titre', 'fonction', 'specialite', 'etablissement', 'adresse', 'email', 'telephone'])]
class MembreEquipe extends Model
{
    /** @use HasFactory<MembreEquipeFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<EquipeAccueil, $this>
     */
    public function equipeAccueil(): BelongsTo
    {
        return $this->belongsTo(EquipeAccueil::class);
    }

    /**
     * Passages de séance où la personne est modératrice ou membre du jury.
     *
     * @return BelongsToMany<Passage, $this>
     */
    public function passages(): BelongsToMany
    {
        return $this->belongsToMany(Passage::class, 'intervenants_passage')->withPivot('role')->withTimestamps();
    }

    /**
     * Recherche sur le nom, le titre, l'e-mail ou la spécialité.
     *
     * @param  Builder<MembreEquipe>  $query
     */
    public function scopeRecherche(Builder $query, string $terme): void
    {
        $motif = '%'.mb_strtolower($terme).'%';
        $query->where(fn (Builder $q) => $q->whereRaw('lower(nom) like ?', [$motif])
            ->orWhereRaw('lower(titre) like ?', [$motif])
            ->orWhereRaw('lower(email) like ?', [$motif])
            ->orWhereRaw('lower(specialite) like ?', [$motif]));
    }

    /**
     * Doctorants dont la personne est une personnalité extérieure du comité de suivi.
     *
     * @return BelongsToMany<Doctorant, $this>
     */
    public function comitesSuivi(): BelongsToMany
    {
        return $this->belongsToMany(Doctorant::class, 'comite_suivi')->withPivot('ordre')->withTimestamps();
    }

    /**
     * Doctorants dont la personne est membre de la commission de lecture.
     *
     * @return BelongsToMany<Doctorant, $this>
     */
    public function commissionsLecture(): BelongsToMany
    {
        return $this->belongsToMany(Doctorant::class, 'commission_lecture')->withPivot('informe_le')->withTimestamps();
    }

    /**
     * Personne saisie librement (grade, nom, e-mail, équipe) : celle qui a déjà cette adresse, sinon une nouvelle.
     *
     * @param  array{titre: string, nom: string, email: string, equipe_accueil_id?: ?int}  $saisie
     */
    public static function reprendreOuCreer(array $saisie): self
    {
        return self::query()->whereRaw('lower(email) = ?', [mb_strtolower($saisie['email'])])->first()
            ?? self::query()->create([
                'equipe_accueil_id' => $saisie['equipe_accueil_id'] ?? null,
                'titre' => $saisie['titre'],
                'nom' => $saisie['nom'],
                'email' => $saisie['email'],
                'fonction' => FonctionMembre::Membre,
            ]);
    }

    /** « Pr RAKOTO Jean » : titre puis nom, tel qu'on l'écrit dans un acte. */
    public function nomAvecTitre(): string
    {
        return trim(($this->titre ? $this->titre.' ' : '').$this->nom);
    }

    /**
     * Place la personne dans une autre équipe (sans enregistrer). Un responsable l'était de son ancienne équipe :
     * il devient encadrant dans la nouvelle.
     */
    public function changerEquipe(?int $equipe): static
    {
        if ($this->equipe_accueil_id !== $equipe && $this->fonction === FonctionMembre::Responsable) {
            $this->fonction = FonctionMembre::Encadrant;
        }
        $this->equipe_accueil_id = $equipe;

        return $this;
    }

    protected function casts(): array
    {
        return ['fonction' => FonctionMembre::class];
    }

    /**
     * Personnes sans adresse e-mail : elles ne reçoivent ni les convocations ni les e-mails de l'École.
     *
     * @param  Builder<MembreEquipe>  $query
     */
    public function scopeSansEmail(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('email')->orWhere('email', ''));
    }
}
