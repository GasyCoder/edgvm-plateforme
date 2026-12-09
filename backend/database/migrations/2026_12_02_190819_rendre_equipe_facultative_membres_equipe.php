<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membres d'équipe gérés comme un répertoire réutilisable : une personne extérieure (jury d'une autre université)
     * peut n'appartenir à aucune équipe, et supprimer une équipe ne supprime plus ses personnes.
     */
    public function up(): void
    {
        Schema::table('membres_equipe', function (Blueprint $table) {
            $table->dropForeign(['equipe_accueil_id']);
        });

        Schema::table('membres_equipe', function (Blueprint $table) {
            $table->foreignId('equipe_accueil_id')->nullable()->change();
            $table->foreign('equipe_accueil_id')->references('id')->on('equipes_accueil')->nullOnDelete();
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::table('membres_equipe', function (Blueprint $table) {
            $table->dropIndex(['email']);
            $table->dropForeign(['equipe_accueil_id']);
        });

        Schema::table('membres_equipe', function (Blueprint $table) {
            $table->foreignId('equipe_accueil_id')->nullable(false)->change();
            $table->foreign('equipe_accueil_id')->references('id')->on('equipes_accueil')->cascadeOnDelete();
        });
    }
};
