<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Soutenances de thèse (séances de type « soutenance ») : annonce aux doctorants, résultat du jury
     * (mention, corrections demandées, validation des corrections) ; dépôt du livre de thèse par le doctorant.
     */
    public function up(): void
    {
        Schema::table('doctorants', function (Blueprint $table) {
            $table->date('livre_depose_le')->nullable()->after('co_encadrant');
        });

        Schema::table('seances', function (Blueprint $table) {
            $table->timestamp('annoncee_le')->nullable()->after('convocations_envoyees_le');
        });

        Schema::table('passages', function (Blueprint $table) {
            $table->string('mention', 40)->nullable()->after('decision_notifiee_le');
            $table->string('corrections', 20)->nullable()->after('mention');
            $table->date('corrections_validees_le')->nullable()->after('corrections');
        });
    }

    public function down(): void
    {
        Schema::table('passages', function (Blueprint $table) {
            $table->dropColumn(['mention', 'corrections', 'corrections_validees_le']);
        });

        Schema::table('seances', function (Blueprint $table) {
            $table->dropColumn('annoncee_le');
        });

        Schema::table('doctorants', function (Blueprint $table) {
            $table->dropColumn('livre_depose_le');
        });
    }
};
