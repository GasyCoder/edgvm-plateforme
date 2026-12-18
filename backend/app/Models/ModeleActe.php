<?php

namespace App\Models;

use App\Actions\AdmettreCandidat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modèle d'acte : titre et texte avec variables, champs complémentaires remplis à la délivrance.
 *
 * @property array<int, array{cle: string, libelle: string, type: string, options?: array<int, string>, obligatoire?: bool}>|null $champs
 */
#[Table('modeles_actes')]
#[Fillable(['code', 'nom', 'titre', 'corps', 'champs', 'exige_inscription', 'inclure_signature', 'actif', 'ordre'])]
class ModeleActe extends Model
{
    public const TYPES_CHAMPS = ['texte', 'texte_long', 'date', 'heure', 'choix', 'membre'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'champs' => 'array',
            'exige_inscription' => 'boolean',
            'inclure_signature' => 'boolean',
            'actif' => 'boolean',
        ];
    }

    /**
     * Modèles gardés par l'École (demandé par l'utilisateur) : la fiche d'évaluation de candidature est délivrée au dossier,
     * mais le doctorant ne la voit pas, ne la télécharge pas et ne peut pas la demander.
     */
    public const RESERVES_ECOLE = [AdmettreCandidat::MODELE_FICHE];

    public function estReserveEcole(): bool
    {
        return in_array($this->code, self::RESERVES_ECOLE, true);
    }

    /**
     * Modèles qu'un doctorant peut voir et demander.
     *
     * @param  Builder<ModeleActe>  $query
     */
    public function scopePourDoctorants(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('code')->orWhereNotIn('code', self::RESERVES_ECOLE));
    }

    /**
     * @return HasMany<Acte, $this>
     */
    public function actes(): HasMany
    {
        return $this->hasMany(Acte::class);
    }
}
