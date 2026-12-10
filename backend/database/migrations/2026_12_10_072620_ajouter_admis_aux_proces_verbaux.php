<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Case « ADMIS : Oui / Non » de la fiche d'évaluation (vide tant que le comité ne s'est pas prononcé).
     */
    public function up(): void
    {
        Schema::table('proces_verbaux', function (Blueprint $table): void {
            $table->boolean('admis')->nullable()->after('derogation_a_deposer');
        });
    }

    public function down(): void
    {
        Schema::table('proces_verbaux', function (Blueprint $table): void {
            $table->dropColumn('admis');
        });
    }
};
