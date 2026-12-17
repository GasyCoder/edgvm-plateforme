<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Décision du Conseil de l'École Doctorale (demandé par l'utilisateur) : admis, non admis ou ajourné(e),
     * et un texte libre imprimé sur la fiche à la place de la phrase calculée.
     */
    public function up(): void
    {
        Schema::table('proces_verbaux', function (Blueprint $table) {
            $table->boolean('ajourne')->default(false)->after('admis');
            $table->string('decision_texte', 255)->nullable()->after('ajourne');
        });
    }

    public function down(): void
    {
        Schema::table('proces_verbaux', function (Blueprint $table) {
            $table->dropColumn(['ajourne', 'decision_texte']);
        });
    }
};
