<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Doctorant déjà inscrit qui présente son avancement lors d'une présentation de projet de thèse. Noté sur le passage :
     * un candidat admis devient lui aussi doctorant, son statut ne suffit donc pas à les distinguer ensuite.
     */
    public function up(): void
    {
        Schema::table('passages', function (Blueprint $table): void {
            $table->boolean('cas_special')->default(false)->after('doctorant_id');
        });
    }

    public function down(): void
    {
        Schema::table('passages', function (Blueprint $table): void {
            $table->dropColumn('cas_special');
        });
    }
};
