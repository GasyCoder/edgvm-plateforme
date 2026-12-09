<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PV d'évaluation d'un passage (séminaire, état d'avancement) : recopie de la fiche papier signée par le comité.
     */
    public function up(): void
    {
        Schema::create('proces_verbaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('passage_id')->unique()->constrained('passages')->restrictOnDelete();
            $table->foreignId('doctorant_id')->constrained('doctorants')->restrictOnDelete();
            $table->string('version', 20);
            $table->string('niveau', 5)->nullable();
            $table->boolean('est_derogation')->default(false);
            $table->string('avis_rapport', 25)->nullable();
            $table->text('remarques_rapport')->nullable();
            $table->unsignedSmallInteger('credits_accordes')->nullable();
            $table->unsignedTinyInteger('articles_publies')->nullable();
            $table->string('avis_document', 25)->nullable();
            $table->text('remarques_ecole')->nullable();
            $table->unsignedTinyInteger('formations_suivies')->nullable();
            $table->string('avis_comite', 25);
            $table->text('remarques_generales')->nullable();
            $table->text('observation_comite')->nullable();
            $table->boolean('derogation_a_deposer')->default(false);
            $table->date('evalue_le');
            $table->string('fiche_signee_chemin')->nullable();
            $table->string('fiche_signee_nom')->nullable();
            $table->string('fiche_signee_type', 120)->nullable();
            $table->unsignedBigInteger('fiche_signee_taille')->nullable();
            $table->foreignId('saisi_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['doctorant_id', 'evalue_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proces_verbaux');
    }
};
