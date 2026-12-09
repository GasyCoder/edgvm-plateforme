<?php

use App\Models\ModeleActe;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * La fiche d'évaluation de candidature n'est plus proposée à la délivrance : les fiches d'évaluation
     * à remettre au comité se génèrent vierges (module des PV). Le modèle reste dans Actes > Modèles et peut être réactivé.
     */
    public function up(): void
    {
        ModeleActe::query()->where('code', 'fiche-evaluation-candidature')->update(['actif' => false]);
    }

    public function down(): void
    {
        ModeleActe::query()->where('code', 'fiche-evaluation-candidature')->update(['actif' => true]);
    }
};
