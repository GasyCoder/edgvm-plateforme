<?php

use App\Models\ModeleActe;
use Database\Seeders\ModelesActesSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Parcours de la thèse : dépôt du livre, commission de lecture (corrections demandées puis validées),
     * dépôt du livre final, puis soutenance. Les corrections relèvent de la commission de lecture,
     * pas du jury de soutenance : elles quittent les passages pour le dossier du doctorant.
     */
    public function up(): void
    {
        Schema::table('doctorants', function (Blueprint $table) {
            $table->date('lecture_le')->nullable()->after('livre_depose_le');
            $table->string('lecture_corrections', 20)->nullable()->after('lecture_le');
            $table->text('lecture_observation')->nullable()->after('lecture_corrections');
            $table->date('corrections_validees_le')->nullable()->after('lecture_observation');
            $table->date('livre_final_depose_le')->nullable()->after('corrections_validees_le');
        });

        Schema::table('passages', function (Blueprint $table) {
            $table->dropColumn(['corrections', 'corrections_validees_le']);
        });

        /* Attestation de correction : nouveau texte (commission de lecture), sauf si le modèle a déjà servi ou a été réécrit. */
        $modele = ModeleActe::query()->where('code', 'attestation-correction')->first();
        if ($modele !== null && str_contains($modele->corps, '{{president_jury}}') && ! $modele->actes()->exists()) {
            $nouveau = ModelesActesSeeder::modeles()['attestation-correction'];
            $modele->update(['titre' => $nouveau['titre'], 'corps' => $nouveau['corps']]);
        }
    }

    public function down(): void
    {
        Schema::table('passages', function (Blueprint $table) {
            $table->string('corrections', 20)->nullable()->after('mention');
            $table->date('corrections_validees_le')->nullable()->after('corrections');
        });

        Schema::table('doctorants', function (Blueprint $table) {
            $table->dropColumn(['lecture_le', 'lecture_corrections', 'lecture_observation', 'corrections_validees_le', 'livre_final_depose_le']);
        });
    }
};
