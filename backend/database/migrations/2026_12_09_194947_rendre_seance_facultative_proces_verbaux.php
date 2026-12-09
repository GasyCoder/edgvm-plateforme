<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Un PV peut être saisi hors séance enregistrée (depuis le dossier du doctorant) : le passage devient facultatif.
     */
    public function up(): void
    {
        Schema::table('proces_verbaux', function (Blueprint $table) {
            $table->foreignId('passage_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('proces_verbaux', function (Blueprint $table) {
            $table->foreignId('passage_id')->nullable(false)->change();
        });
    }
};
