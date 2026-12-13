<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Code du QR imprimé sur la carte de doctorat, créé à la première carte téléchargée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctorants', function (Blueprint $table): void {
            $table->string('code_carte', 40)->nullable()->unique()->after('matricule');
        });
    }

    public function down(): void
    {
        Schema::table('doctorants', function (Blueprint $table): void {
            $table->dropUnique(['code_carte']);
            $table->dropColumn('code_carte');
        });
    }
};
