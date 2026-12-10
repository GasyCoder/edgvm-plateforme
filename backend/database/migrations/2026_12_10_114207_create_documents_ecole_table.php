<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Documents de l'École (charte de thèse, fiche d'inscription, formulaires...) : joints à l'e-mail d'admission
     * s'ils sont cochés, téléchargeables par les doctorants s'ils sont visibles.
     */
    public function up(): void
    {
        Schema::create('documents_ecole', function (Blueprint $table): void {
            $table->id();
            $table->string('titre', 190);
            $table->text('description')->nullable();
            $table->string('chemin');
            $table->string('nom_original');
            $table->string('type_mime', 120);
            $table->unsignedBigInteger('taille');
            $table->boolean('joindre_admission')->default(false);
            $table->boolean('visible_doctorants')->default(true);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->foreignId('ajoute_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents_ecole');
    }
};
