<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PV de soutenance signé par le jury (scan, disque privé), joint au résultat.
     */
    public function up(): void
    {
        Schema::table('passages', function (Blueprint $table): void {
            $table->string('pv_soutenance_chemin')->nullable()->after('mention');
            $table->string('pv_soutenance_nom')->nullable()->after('pv_soutenance_chemin');
            $table->string('pv_soutenance_type', 120)->nullable()->after('pv_soutenance_nom');
        });
    }

    public function down(): void
    {
        Schema::table('passages', function (Blueprint $table): void {
            $table->dropColumn(['pv_soutenance_chemin', 'pv_soutenance_nom', 'pv_soutenance_type']);
        });
    }
};
