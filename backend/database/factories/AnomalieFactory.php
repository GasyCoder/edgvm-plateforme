<?php

namespace Database\Factories;

use App\Enums\StatutAnomalie;
use App\Enums\TypeAnomalie;
use App\Models\Anomalie;
use App\Models\Doctorant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Anomalie>
 */
class AnomalieFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => TypeAnomalie::PrenomManquant,
            'doctorant_id' => Doctorant::factory(),
            'cle' => 'test:'.fake()->unique()->uuid(),
            'details' => [],
            'origine' => Anomalie::ORIGINE_CONTROLE,
            'statut' => StatutAnomalie::ATraiter,
            'detectee_le' => now(),
        ];
    }
}
