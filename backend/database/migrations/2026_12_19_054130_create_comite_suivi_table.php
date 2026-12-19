<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personnalités extérieures du comité de suivi de thèse d'un doctorant (deux au plus, dans l'ordre du formulaire),
 * prises dans le répertoire des membres d'équipe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comite_suivi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctorant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membre_equipe_id')->constrained('membres_equipe')->restrictOnDelete();
            $table->unsignedTinyInteger('ordre');
            $table->timestamps();
            $table->unique(['doctorant_id', 'membre_equipe_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comite_suivi');
    }
};
