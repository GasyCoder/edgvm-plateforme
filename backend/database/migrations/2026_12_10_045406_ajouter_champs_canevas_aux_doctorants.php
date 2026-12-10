<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Colonnes du canevas du Ministère : mère, délivrance de la pièce, baccalauréat, bourse ;
 * code de redoublement sur l'inscription de l'année.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctorants', function (Blueprint $table): void {
            $table->string('nom_mere', 190)->nullable()->after('numero_piece');
            $table->date('piece_delivree_le')->nullable()->after('nom_mere');
            $table->string('piece_delivree_a', 120)->nullable()->after('piece_delivree_le');
            $table->unsignedSmallInteger('bac_annee')->nullable()->after('piece_delivree_a');
            $table->string('bac_serie', 40)->nullable()->after('bac_annee');
            $table->unsignedTinyInteger('taux_bourse')->nullable()->after('est_boursier');
            $table->date('bourse_demandee_le')->nullable()->after('taux_bourse');
            $table->string('bourse_reference', 60)->nullable()->after('bourse_demandee_le');
        });

        Schema::table('inscriptions', function (Blueprint $table): void {
            $table->string('code_redoublement', 20)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('inscriptions', function (Blueprint $table): void {
            $table->dropColumn('code_redoublement');
        });

        Schema::table('doctorants', function (Blueprint $table): void {
            $table->dropColumn(['nom_mere', 'piece_delivree_le', 'piece_delivree_a', 'bac_annee', 'bac_serie', 'taux_bourse', 'bourse_demandee_le', 'bourse_reference']);
        });
    }
};
