<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Problèmes détectés dans les dossiers (contrôles permanents et imports), avec leur traitement.
     */
    public function up(): void
    {
        Schema::create('anomalies', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->foreignId('doctorant_id')->nullable()->constrained('doctorants')->cascadeOnDelete();
            $table->foreignId('doctorant_lie_id')->nullable()->constrained('doctorants')->cascadeOnDelete();
            $table->string('cle', 190)->unique();
            $table->json('details')->nullable();
            $table->string('origine', 20)->default('controle');
            $table->string('statut', 20)->default('a_traiter');
            $table->string('motif', 500)->nullable();
            $table->string('action', 30)->nullable();
            $table->json('avant')->nullable();
            $table->foreignId('traitee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('traitee_le')->nullable();
            $table->timestamp('detectee_le')->nullable();
            $table->timestamps();
            $table->index(['statut', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anomalies');
    }
};
