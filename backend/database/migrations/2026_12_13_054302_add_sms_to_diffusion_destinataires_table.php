<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Envoi par SMS, suivi à part de l'e-mail. « statut » vide : pas d'e-mail pour cette personne ; « statut_sms » vide : pas de SMS.
     */
    public function up(): void
    {
        Schema::table('diffusion_destinataires', function (Blueprint $table): void {
            $table->string('email', 190)->nullable()->change();
            $table->string('statut', 20)->nullable()->default('en_attente')->change();
            $table->string('telephone', 20)->nullable()->after('email');
            $table->string('statut_sms', 20)->nullable()->after('envoye_le');
            $table->string('erreur_sms', 190)->nullable()->after('statut_sms');
            $table->timestamp('sms_envoye_le')->nullable()->after('erreur_sms');
        });
    }

    public function down(): void
    {
        Schema::table('diffusion_destinataires', function (Blueprint $table): void {
            $table->dropColumn(['telephone', 'statut_sms', 'erreur_sms', 'sms_envoye_le']);
        });
    }
};
