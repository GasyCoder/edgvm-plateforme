<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dernier diplôme obtenu avant le doctorat et université qui l'a délivré.
     */
    public function up(): void
    {
        Schema::table('doctorants', function (Blueprint $table): void {
            $table->string('diplome', 190)->nullable()->after('bac_serie');
            $table->string('universite_diplome', 190)->nullable()->after('diplome');
        });
    }

    public function down(): void
    {
        Schema::table('doctorants', function (Blueprint $table): void {
            $table->dropColumn(['diplome', 'universite_diplome']);
        });
    }
};
