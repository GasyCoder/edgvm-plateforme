<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Minutes de questions et réponses comprises dans la durée d'un passage (null : partage non précisé).
     */
    public function up(): void
    {
        Schema::table('seances', function (Blueprint $table): void {
            $table->unsignedSmallInteger('duree_questions')->nullable()->after('duree_passage');
        });
    }

    public function down(): void
    {
        Schema::table('seances', function (Blueprint $table): void {
            $table->dropColumn('duree_questions');
        });
    }
};
