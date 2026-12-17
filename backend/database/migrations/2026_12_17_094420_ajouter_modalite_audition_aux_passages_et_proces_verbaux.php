<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modalité de l'audition choisie dans l'évaluation (présentiel ou visioconférence) ; vide : déduite du lieu de la séance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('passages', function (Blueprint $table): void {
            $table->string('modalite_audition', 20)->nullable()->after('remarques_projet');
        });
        Schema::table('proces_verbaux', function (Blueprint $table): void {
            $table->string('modalite_audition', 20)->nullable()->after('evalue_le');
        });
    }

    public function down(): void
    {
        Schema::table('passages', fn (Blueprint $table) => $table->dropColumn('modalite_audition'));
        Schema::table('proces_verbaux', fn (Blueprint $table) => $table->dropColumn('modalite_audition'));
    }
};
