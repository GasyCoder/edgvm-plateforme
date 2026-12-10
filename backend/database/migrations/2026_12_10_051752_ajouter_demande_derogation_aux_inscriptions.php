<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bascule d'une inscription D3 en dérogation : période demandée (3, 6, 9 ou 12 mois)
     * et lettre de demande, rangée dans les pièces jointes du doctorant.
     */
    public function up(): void
    {
        Schema::table('inscriptions', function (Blueprint $table): void {
            $table->unsignedTinyInteger('duree_derogation_mois')->nullable()->after('motif_derogation');
            $table->foreignId('demande_derogation_id')->nullable()->after('duree_derogation_mois')
                ->constrained('pieces_jointes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inscriptions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('demande_derogation_id');
            $table->dropColumn('duree_derogation_mois');
        });
    }
};
