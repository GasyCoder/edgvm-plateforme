<?php

use App\Models\ModeleActe;
use Illuminate\Database\Migrations\Migration;

/**
 * Fiche d'évaluation de candidature : les examinateurs se choisissent dans les membres d'équipe
 * (champ de type « membre », saisie libre toujours possible).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->changerType('texte', 'membre');
    }

    public function down(): void
    {
        $this->changerType('membre', 'texte');
    }

    private function changerType(string $avant, string $apres): void
    {
        $modele = ModeleActe::query()->where('code', 'fiche-evaluation-candidature')->first();

        if ($modele === null) {
            return;
        }

        $modele->update(['champs' => collect($modele->champs)->map(fn (array $champ) => str_starts_with($champ['cle'], 'examinateur_') && $champ['type'] === $avant
            ? [...$champ, 'type' => $apres]
            : $champ)->all()]);
    }
};
