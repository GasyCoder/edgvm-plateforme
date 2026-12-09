<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Membres de la commission de lecture d'un doctorant (personnes du répertoire des membres d'équipe),
 * avec la date à laquelle la scolarité les a informés du dépôt du livre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_lecture', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctorant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membre_equipe_id')->constrained('membres_equipe')->restrictOnDelete();
            $table->timestamp('informe_le')->nullable();
            $table->timestamps();
            $table->unique(['doctorant_id', 'membre_equipe_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_lecture');
    }
};
