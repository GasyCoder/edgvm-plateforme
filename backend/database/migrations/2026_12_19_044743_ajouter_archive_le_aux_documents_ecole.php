<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Document de l'École qui ne sert plus : rangé dans les archives, encore lisible. Vide : en cours.
     */
    public function up(): void
    {
        Schema::table('documents_ecole', function (Blueprint $table): void {
            $table->timestamp('archive_le')->nullable()->after('visible_doctorants');
        });
    }

    public function down(): void
    {
        Schema::table('documents_ecole', function (Blueprint $table): void {
            $table->dropColumn('archive_le');
        });
    }
};
