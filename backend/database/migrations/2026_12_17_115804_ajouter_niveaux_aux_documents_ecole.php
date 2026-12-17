<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pièces d'inscription par niveau : « D1 » (nouveaux doctorants), « D2 », « D3 ». Vide : document pour tous.
     */
    public function up(): void
    {
        Schema::table('documents_ecole', function (Blueprint $table): void {
            $table->json('niveaux')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('documents_ecole', function (Blueprint $table): void {
            $table->dropColumn('niveaux');
        });
    }
};
