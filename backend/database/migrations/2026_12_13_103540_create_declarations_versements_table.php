<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Versements déclarés par les doctorants (bordereau de banque, Mobile Money...), à vérifier par la scolarité.
     */
    public function up(): void
    {
        Schema::create('declarations_versements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctorant_id')->constrained('doctorants')->cascadeOnDelete();
            $table->json('frais');
            $table->string('autre_motif', 190)->nullable();
            $table->unsignedBigInteger('montant');
            $table->date('date_versement');
            $table->string('mode', 20);
            $table->string('numero_recu', 50)->nullable()->index();
            $table->string('reference', 50)->index();
            $table->string('nom_payeur', 150);
            $table->text('message')->nullable();
            $table->string('justificatif_chemin');
            $table->string('justificatif_nom');
            $table->string('justificatif_type', 120);
            $table->unsignedBigInteger('justificatif_taille');
            $table->string('statut', 20)->default('en_attente')->index();
            $table->text('motif_refus')->nullable();
            $table->foreignId('paiement_id')->nullable()->constrained('paiements')->nullOnDelete();
            $table->timestamp('traitee_le')->nullable();
            $table->foreignId('traitee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('declarations_versements');
    }
};
