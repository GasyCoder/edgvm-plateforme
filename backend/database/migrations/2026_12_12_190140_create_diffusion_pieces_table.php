<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pièces jointes des e-mails de l'École (disque privé).
     */
    public function up(): void
    {
        Schema::create('diffusion_pieces', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('diffusion_id')->constrained('diffusions')->cascadeOnDelete();
            $table->string('chemin');
            $table->string('nom_original');
            $table->string('type_mime', 120);
            $table->unsignedBigInteger('taille');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diffusion_pieces');
    }
};
