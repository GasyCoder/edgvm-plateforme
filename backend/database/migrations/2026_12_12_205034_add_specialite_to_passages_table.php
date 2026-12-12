<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Spécialité de la thèse, imprimée sur l'avis de soutenance.
     */
    public function up(): void
    {
        Schema::table('passages', function (Blueprint $table): void {
            $table->string('specialite', 190)->nullable()->after('sujet');
        });
    }

    public function down(): void
    {
        Schema::table('passages', function (Blueprint $table): void {
            $table->dropColumn('specialite');
        });
    }
};
