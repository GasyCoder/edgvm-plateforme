<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Personnes à qui un e-mail de l'École est envoyé, avec le résultat de chaque envoi. Le nom et l'adresse sont ceux du jour de l'envoi.
     */
    public function up(): void
    {
        Schema::create('diffusion_destinataires', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('diffusion_id')->constrained('diffusions')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20);
            $table->string('nom', 190);
            $table->string('email', 190);
            $table->string('statut', 20)->default('en_attente');
            $table->string('erreur', 190)->nullable();
            $table->timestamp('envoye_le')->nullable();
            $table->timestamps();
            $table->unique(['diffusion_id', 'email']);
            $table->index(['diffusion_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diffusion_destinataires');
    }
};
