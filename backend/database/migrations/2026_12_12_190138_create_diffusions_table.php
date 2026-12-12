<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * E-mails de l'École aux doctorants, aux membres des équipes d'accueil, ou aux deux.
     */
    public function up(): void
    {
        Schema::create('diffusions', function (Blueprint $table): void {
            $table->id();
            $table->string('objet', 190)->nullable();
            $table->text('contenu')->nullable();
            $table->string('sujet', 30);
            $table->foreignId('seance_id')->nullable()->constrained('seances')->nullOnDelete();
            $table->string('cible', 20);
            $table->foreignId('equipe_accueil_id')->nullable()->constrained('equipes_accueil')->nullOnDelete();
            $table->string('niveau', 20)->nullable();
            $table->string('statut', 20)->default('brouillon')->index();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('envoyee_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diffusions');
    }
};
