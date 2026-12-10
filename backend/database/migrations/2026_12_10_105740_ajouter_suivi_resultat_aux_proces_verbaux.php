<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Envoi du résultat d'une évaluation au doctorant : quand, par qui, directeur en copie ou non,
     * et « à renvoyer » si le résultat a changé depuis l'envoi.
     */
    public function up(): void
    {
        Schema::table('proces_verbaux', function (Blueprint $table): void {
            $table->timestamp('resultat_notifie_le')->nullable()->after('admis');
            $table->foreignId('resultat_notifie_par')->nullable()->after('resultat_notifie_le')->constrained('users')->nullOnDelete();
            $table->boolean('directeur_en_copie')->default(false)->after('resultat_notifie_par');
            $table->boolean('resultat_a_renvoyer')->default(false)->after('directeur_en_copie');
        });
    }

    public function down(): void
    {
        Schema::table('proces_verbaux', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('resultat_notifie_par');
            $table->dropColumn(['resultat_notifie_le', 'directeur_en_copie', 'resultat_a_renvoyer']);
        });
    }
};
