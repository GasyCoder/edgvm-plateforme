<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Évaluation du projet de thèse d'un candidat (pertinence, originalité, faisabilité), comme sur la fiche d'évaluation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('passages', function (Blueprint $table): void {
            $table->string('avis_projet', 30)->nullable()->after('decision');
            $table->text('remarques_projet')->nullable()->after('avis_projet');
        });
    }

    public function down(): void
    {
        Schema::table('passages', function (Blueprint $table): void {
            $table->dropColumn(['avis_projet', 'remarques_projet']);
        });
    }
};
