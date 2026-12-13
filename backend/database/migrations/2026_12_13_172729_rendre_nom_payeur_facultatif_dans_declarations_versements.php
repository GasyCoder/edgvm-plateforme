<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Le nom du payeur se lit sur le reçu joint : il n'est plus demandé au doctorant. */
    public function up(): void
    {
        Schema::table('declarations_versements', function (Blueprint $table): void {
            $table->string('nom_payeur', 150)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('declarations_versements')->whereNull('nom_payeur')->update(['nom_payeur' => '']);

        Schema::table('declarations_versements', function (Blueprint $table): void {
            $table->string('nom_payeur', 150)->nullable(false)->change();
        });
    }
};
