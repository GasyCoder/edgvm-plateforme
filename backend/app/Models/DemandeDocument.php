<?php

namespace App\Models;

use App\Enums\FormatDemande;
use App\Enums\StatutDemande;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demande d'un document par un doctorant (modèle d'acte ou intitulé libre), en PDF ou en original papier tamponné.
 */
#[Table('demandes_documents')]
#[Fillable(['doctorant_id', 'modele_acte_id', 'libelle_libre', 'format', 'exemplaires', 'message', 'statut', 'acte_id', 'motif_refus', 'prete_le', 'remise_le', 'traitee_le', 'traitee_par'])]
class DemandeDocument extends Model
{
    /** Exemplaires d'un original papier, au plus */
    public const EXEMPLAIRES_MAX = 5;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'format' => FormatDemande::class,
            'statut' => StatutDemande::class,
            'exemplaires' => 'integer',
            'prete_le' => 'datetime',
            'remise_le' => 'datetime',
            'traitee_le' => 'datetime',
        ];
    }

    /**
     * @param  Builder<DemandeDocument>  $requete
     */
    public function scopeOuvertes(Builder $requete): void
    {
        $requete->whereIn('statut', StatutDemande::ouvertes());
    }

    /**
     * @return BelongsTo<Doctorant, $this>
     */
    public function doctorant(): BelongsTo
    {
        return $this->belongsTo(Doctorant::class);
    }

    /**
     * @return BelongsTo<ModeleActe, $this>
     */
    public function modele(): BelongsTo
    {
        return $this->belongsTo(ModeleActe::class, 'modele_acte_id');
    }

    /**
     * @return BelongsTo<Acte, $this>
     */
    public function acte(): BelongsTo
    {
        return $this->belongsTo(Acte::class);
    }

    /**
     * Par doctorant (nom, matricule, e-mail) ou par document demandé.
     *
     * @param  Builder<DemandeDocument>  $query
     */
    public function scopeRecherche(Builder $query, ?string $terme): void
    {
        if (blank($terme)) {
            return;
        }

        $query->where(fn (Builder $sous) => $sous
            ->where('libelle_libre', 'like', "%{$terme}%")
            ->orWhereHas('modele', fn (Builder $modele) => $modele->where('nom', 'like', "%{$terme}%"))
            ->orWhereHas('doctorant', fn (Builder $doctorant) => $doctorant->recherche($terme)));
    }

    /** Ce qui est demandé : le nom du modèle d'acte, sinon l'intitulé saisi */
    public function document(): string
    {
        return $this->modele?->nom ?? (string) $this->libelle_libre;
    }
}
