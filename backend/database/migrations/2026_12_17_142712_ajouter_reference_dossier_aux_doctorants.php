<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Référence du dossier de candidature donnée par la scolarité (« D001/26 »), gardée après l'admission.
     */
    public function up(): void
    {
        Schema::table('doctorants', function (Blueprint $table): void {
            $table->string('reference_dossier', 20)->nullable()->unique()->after('matricule');
        });
    }

    public function down(): void
    {
        Schema::table('doctorants', function (Blueprint $table): void {
            $table->dropUnique(['reference_dossier']);
            $table->dropColumn('reference_dossier');
        });
    }
};
