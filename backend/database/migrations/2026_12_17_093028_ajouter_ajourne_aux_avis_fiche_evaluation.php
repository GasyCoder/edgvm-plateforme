<?php

use App\Models\ModeleActe;
use Illuminate\Database\Migrations\Migration;

/**
 * « Ajourné(e) » parmi les avis du comité de la fiche d'évaluation d'un doctorant (demandé par l'utilisateur),
 * pour qu'une fiche délivrée à la main puisse le reprendre. Les autres champs du modèle ne changent pas.
 */
return new class extends Migration
{
    private const AJOURNE = 'Ajourné(e)';

    public function up(): void
    {
        $this->modifier(fn (array $options): array => in_array(self::AJOURNE, $options, true) ? $options : [...$options, self::AJOURNE]);
    }

    public function down(): void
    {
        $this->modifier(fn (array $options): array => array_values(array_filter($options, fn (string $option): bool => $option !== self::AJOURNE)));
    }

    /**
     * @param  callable(array<int, string>): array<int, string>  $changer
     */
    private function modifier(callable $changer): void
    {
        $modele = ModeleActe::query()->where('code', 'fiche-evaluation-doctorant')->first();
        if ($modele === null || ! is_array($modele->champs)) {
            return;
        }

        $modele->update(['champs' => array_map(
            fn (array $champ): array => $champ['cle'] === 'avis_comite' && ($champ['type'] ?? null) === 'choix'
                ? [...$champ, 'options' => $changer($champ['options'] ?? [])]
                : $champ,
            $modele->champs,
        )]);
    }
};
