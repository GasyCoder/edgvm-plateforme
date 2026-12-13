<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tarif montré ou non aux doctorants dans « Mes paiements ». Un tarif sans montant n'est jamais montré.
     */
    public function up(): void
    {
        Schema::table('types_frais', function (Blueprint $table) {
            $table->boolean('visible_doctorants')->default(true)->after('actif');
        });
    }

    public function down(): void
    {
        Schema::table('types_frais', function (Blueprint $table) {
            $table->dropColumn('visible_doctorants');
        });
    }
};
