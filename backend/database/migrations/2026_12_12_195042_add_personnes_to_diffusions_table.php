<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Personnes choisies une à une (« doctorant:12 », « membre:5 », « adresse:nom@exemple.mg ») quand l'e-mail ne vise pas un groupe.
     */
    public function up(): void
    {
        Schema::table('diffusions', function (Blueprint $table): void {
            $table->json('personnes')->nullable()->after('niveau');
        });
    }

    public function down(): void
    {
        Schema::table('diffusions', function (Blueprint $table): void {
            $table->dropColumn('personnes');
        });
    }
};
