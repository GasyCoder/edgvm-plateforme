<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Demandes de documents faites par les doctorants : version électronique ou original papier tamponné.
     */
    public function up(): void
    {
        Schema::create('demandes_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctorant_id')->constrained('doctorants')->cascadeOnDelete();
            $table->foreignId('modele_acte_id')->nullable()->constrained('modeles_actes')->nullOnDelete();
            $table->string('libelle_libre', 190)->nullable();
            $table->string('format', 10);
            $table->unsignedTinyInteger('exemplaires')->default(1);
            $table->text('message')->nullable();
            $table->string('statut', 20)->default('en_attente')->index();
            $table->foreignId('acte_id')->nullable()->constrained('actes')->nullOnDelete();
            $table->text('motif_refus')->nullable();
            $table->timestamp('prete_le')->nullable();
            $table->timestamp('remise_le')->nullable();
            $table->timestamp('traitee_le')->nullable();
            $table->foreignId('traitee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_documents');
    }
};
