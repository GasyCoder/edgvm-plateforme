<?php

namespace App\Models;

use App\Anomalies\ControleAnomalies;
use App\Enums\CodeRedoublement;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutInscription;
use App\Enums\TypeInscription;
use Database\Factories\InscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Inscription annuelle d'un doctorant. D1 à D3 en durée normale ; au delà, c'est une dérogation.
 */
#[Fillable([
    'doctorant_id', 'annee_universitaire_id', 'niveau', 'type', 'code_redoublement', 'est_derogation', 'motif_derogation',
    'duree_derogation_mois', 'demande_derogation_id', 'decision_derogation', 'date_decision_derogation', 'statut', 'date_inscription',
])]
class Inscription extends Model
{
    /** @use HasFactory<InscriptionFactory> */
    use HasFactory;

    /**
     * Une inscription enregistrée ou supprimée relance les contrôles de son dossier.
     */
    protected static function booted(): void
    {
        $recontroler = fn (Inscription $inscription) => ControleAnomalies::apresEnregistrement(Doctorant::query()->find($inscription->doctorant_id));
        static::saved($recontroler);
        static::deleted($recontroler);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'niveau' => NiveauDoctorat::class,
            'type' => TypeInscription::class,
            'code_redoublement' => CodeRedoublement::class,
            'statut' => StatutInscription::class,
            'est_derogation' => 'boolean',
            'duree_derogation_mois' => 'integer',
            'date_decision_derogation' => 'date',
            'date_inscription' => 'date',
        ];
    }

    /**
     * Raison pour laquelle cette inscription ne peut pas passer en dérogation, ou null si elle le peut :
     * D3 de l'année en cours, non annulée, pas déjà en dérogation.
     */
    public function refusBasculeDerogation(): ?string
    {
        return match (true) {
            $this->statut === StatutInscription::Annulee => 'Cette inscription est annulée.',
            $this->est_derogation => 'Cette inscription est déjà une dérogation.',
            $this->niveau !== NiveauDoctorat::D3 => 'Seule une inscription en D3 peut passer en dérogation.',
            ! $this->anneeUniversitaire?->est_courante => 'Seule l\'inscription de l\'année en cours peut passer en dérogation.',
            default => null,
        };
    }

    /**
     * Lettre de demande jointe lors de la bascule en dérogation.
     *
     * @return BelongsTo<PieceJointe, $this>
     */
    public function demandeDerogation(): BelongsTo
    {
        return $this->belongsTo(PieceJointe::class, 'demande_derogation_id');
    }

    /**
     * @return BelongsTo<Doctorant, $this>
     */
    public function doctorant(): BelongsTo
    {
        return $this->belongsTo(Doctorant::class);
    }

    /**
     * Frais créés pour cette inscription (droits d'inscription...).
     *
     * @return HasMany<FraisDoctorant, $this>
     */
    public function frais(): HasMany
    {
        return $this->hasMany(FraisDoctorant::class);
    }

    /**
     * @return BelongsTo<AnneeUniversitaire, $this>
     */
    public function anneeUniversitaire(): BelongsTo
    {
        return $this->belongsTo(AnneeUniversitaire::class);
    }

    /**
     * Une dérogation n'est complète qu'avec la décision qui l'autorise.
     */
    public function derogationEnAttenteDeDecision(): bool
    {
        return $this->est_derogation && blank($this->decision_derogation);
    }

    /**
     * Libellé du niveau : « D2 », ou « Dérogation 1 » pour la première année au delà de D3.
     */
    public function niveauAffiche(?int $rangDerogation = null): string
    {
        if (! $this->est_derogation) {
            return $this->niveau->value;
        }

        return $rangDerogation ? "Dérogation {$rangDerogation}" : 'Dérogation';
    }
}
