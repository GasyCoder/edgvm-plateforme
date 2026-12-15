<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rang d'un modérateur (ou d'un membre du jury) dans son passage, choisi par la scolarité et suivi à l'impression.
     * 0 partout au départ : l'ordre par nom reste celui d'avant.
     */
    public function up(): void
    {
        Schema::table('intervenants_passage', function (Blueprint $table) {
            $table->unsignedSmallInteger('ordre')->default(0)->after('role');
        });
    }

    public function down(): void
    {
        Schema::table('intervenants_passage', function (Blueprint $table) {
            $table->dropColumn('ordre');
        });
    }
};
