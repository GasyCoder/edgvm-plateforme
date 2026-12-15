<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Une séance peut commencer à la fin d'une autre du même jour (`suit_seance_id`, `ecart_suite` minutes après) ;
 * `pauses` nomme les pauses de la journée (« 12:00 » => « Déjeuner »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seances', function (Blueprint $table) {
            $table->foreignId('suit_seance_id')->nullable()->unique()->after('pause')->constrained('seances')->nullOnDelete();
            $table->unsignedSmallInteger('ecart_suite')->default(10)->after('suit_seance_id');
            $table->json('pauses')->nullable()->after('ecart_suite');
        });
    }

    public function down(): void
    {
        Schema::table('seances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('suit_seance_id');
            $table->dropColumn(['ecart_suite', 'pauses']);
        });
    }
};
