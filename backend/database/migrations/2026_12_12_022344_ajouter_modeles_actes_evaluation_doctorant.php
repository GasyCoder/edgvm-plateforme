<?php

use Database\Seeders\ModelesActesSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Ajoute « Fiche d'évaluation du doctorant » et « Admission en année supérieure » aux plateformes déjà en service.
     * Le seeder ne crée que les modèles absents : un modèle déjà modifié reste tel quel.
     */
    public function up(): void
    {
        (new ModelesActesSeeder)->run();
    }

    public function down(): void
    {
        //
    }
};
