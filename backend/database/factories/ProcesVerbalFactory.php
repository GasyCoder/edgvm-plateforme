<?php

namespace Database\Factories;

use App\Enums\AvisEvaluation;
use App\Enums\VersionFicheEvaluation;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProcesVerbal>
 */
class ProcesVerbalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'passage_id' => Passage::factory(),
            'doctorant_id' => fn (array $attributs) => Passage::query()->find($attributs['passage_id'])->doctorant_id,
            'version' => VersionFicheEvaluation::These,
            'niveau' => 'D2',
            'est_derogation' => false,
            'avis_rapport' => AvisEvaluation::Valide,
            'credits_accordes' => 120,
            'articles_publies' => 1,
            'avis_document' => AvisEvaluation::Valide,
            'formations_suivies' => 2,
            'avis_comite' => AvisEvaluation::Valide,
            'remarques_generales' => fake()->sentence(),
            'derogation_a_deposer' => false,
            'evalue_le' => now()->toDateString(),
        ];
    }

    public function avis(AvisEvaluation $avis): static
    {
        return $this->state(['avis_comite' => $avis]);
    }

    /** Résultat envoyé au doctorant : il le voit. */
    public function notifie(): static
    {
        return $this->state(['resultat_notifie_le' => now()]);
    }

    public function pour(Passage $passage): static
    {
        return $this->state(['passage_id' => $passage->id, 'doctorant_id' => $passage->doctorant_id]);
    }
}
