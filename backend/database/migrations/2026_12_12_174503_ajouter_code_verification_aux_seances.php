<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Code du QR imprimé sur la fiche de programme, créé à la première fiche téléchargée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seances', function (Blueprint $table): void {
            $table->string('code_verification', 40)->nullable()->unique()->after('annoncee_le');
        });
    }

    public function down(): void
    {
        Schema::table('seances', function (Blueprint $table): void {
            $table->dropUnique(['code_verification']);
            $table->dropColumn('code_verification');
        });
    }
};
