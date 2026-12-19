<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * « Adresse complète » demandée par le formulaire de composition du comité de suivi de thèse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membres_equipe', function (Blueprint $table) {
            $table->string('adresse')->nullable()->after('etablissement');
        });
    }

    public function down(): void
    {
        Schema::table('membres_equipe', function (Blueprint $table) {
            $table->dropColumn('adresse');
        });
    }
};
