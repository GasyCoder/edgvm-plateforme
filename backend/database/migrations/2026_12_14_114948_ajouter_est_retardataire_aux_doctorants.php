<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Doctorant signalé « retardataire » par l'École : filtre de la liste et liste à imprimer.
     */
    public function up(): void
    {
        Schema::table('doctorants', function (Blueprint $table): void {
            $table->boolean('est_retardataire')->default(false)->index()->after('est_boursier');
        });
    }

    public function down(): void
    {
        Schema::table('doctorants', function (Blueprint $table): void {
            $table->dropColumn('est_retardataire');
        });
    }
};
