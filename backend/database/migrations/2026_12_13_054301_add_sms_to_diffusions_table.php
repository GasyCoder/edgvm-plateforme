<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Canal d'un message de l'École (e-mail, SMS ou les deux) et texte du SMS.
     */
    public function up(): void
    {
        Schema::table('diffusions', function (Blueprint $table): void {
            $table->string('canal', 10)->default('email')->after('id');
            $table->string('texte_sms', 500)->nullable()->after('contenu');
        });
    }

    public function down(): void
    {
        Schema::table('diffusions', function (Blueprint $table): void {
            $table->dropColumn(['canal', 'texte_sms']);
        });
    }
};
