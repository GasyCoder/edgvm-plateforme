<?php

namespace App\Models;

use App\Enums\StatutAnomalie;
use App\Enums\TypeAnomalie;
use Database\Factories\AnomalieFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Problème détecté dans un dossier (contrôle permanent ou import) et son traitement : réparé, ignoré avec un motif ou à traiter.
 */
#[Table('anomalies')]
#[Fillable([
    'type', 'doctorant_id', 'doctorant_lie_id', 'cle', 'details', 'origine', 'statut', 'motif', 'action', 'avant',
    'traitee_par', 'traitee_le', 'detectee_le',
])]
class Anomalie extends Model
{
    /** @use HasFactory<AnomalieFactory> */
    use HasFactory;

    public const ORIGINE_CONTROLE = 'controle';

    public const ORIGINE_IMPORT = 'import';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TypeAnomalie::class,
            'statut' => StatutAnomalie::class,
            'details' => 'array',
            'avant' => 'array',
            'traitee_le' => 'datetime',
            'detectee_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Doctorant, $this>
     */
    public function doctorant(): BelongsTo
    {
        return $this->belongsTo(Doctorant::class);
    }

    /**
     * @return BelongsTo<Doctorant, $this>
     */
    public function doctorantLie(): BelongsTo
    {
        return $this->belongsTo(Doctorant::class, 'doctorant_lie_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function traiteePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traitee_par');
    }

    /**
     * @param  Builder<Anomalie>  $requete
     */
    public function scopeATraiter(Builder $requete): void
    {
        $requete->where('statut', StatutAnomalie::ATraiter);
    }

    /**
     * Clôt l'anomalie (réparée) en gardant la trace de l'action, de son auteur et de l'ancienne valeur.
     *
     * @param  array<string, mixed>  $avant
     */
    public function marquerTraitee(string $action, ?User $par, array $avant = []): void
    {
        $this->update([
            'statut' => StatutAnomalie::Reparee,
            'action' => $action,
            'avant' => $avant === [] ? $this->avant : $avant,
            'traitee_par' => $par?->id,
            'traitee_le' => $par ? now() : $this->traitee_le,
        ]);
    }
}
