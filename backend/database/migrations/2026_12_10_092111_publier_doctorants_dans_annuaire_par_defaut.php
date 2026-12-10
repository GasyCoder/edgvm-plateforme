<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Décision de l'École (10/12/2026) : les doctorants figurent dans l'annuaire du site vitrine par défaut ;
     * la scolarité décoche ceux qui refusent. Les dossiers existants sont publiés.
     */
    public function up(): void
    {
        Schema::table('doctorants', function (Blueprint $table): void {
            $table->boolean('visible_annuaire')->default(true)->change();
        });

        DB::table('doctorants')->update(['visible_annuaire' => true]);
    }

    /**
     * Revient au défaut « non visible » sans retirer les accords déjà donnés.
     */
    public function down(): void
    {
        Schema::table('doctorants', function (Blueprint $table): void {
            $table->boolean('visible_annuaire')->default(false)->change();
        });
    }
};
