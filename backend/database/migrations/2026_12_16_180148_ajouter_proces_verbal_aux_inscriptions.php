<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PV dont l'admission a créé l'inscription : elle reste cachée au doctorant jusqu'à la notification du résultat.
     * Les inscriptions déjà créées par un PV pas encore notifié lui sont rattachées.
     */
    public function up(): void
    {
        Schema::table('inscriptions', function (Blueprint $table): void {
            $table->foreignId('proces_verbal_id')->nullable()->after('statut')->constrained('proces_verbaux')->nullOnDelete();
        });

        DB::table('proces_verbaux')->whereNull('resultat_notifie_le')->where('est_derogation', false)->whereIn('niveau', ['D1', 'D2'])->orderBy('id')
            ->each(fn (object $pv) => DB::table('inscriptions')
                ->where('doctorant_id', $pv->doctorant_id)
                ->where('niveau', $pv->niveau === 'D1' ? 'D2' : 'D3')
                ->where('type', 'reinscription')
                ->where('statut', 'en_attente')
                ->where('created_at', '>=', $pv->created_at)
                ->whereNull('proces_verbal_id')
                ->update(['proces_verbal_id' => $pv->id]));
    }

    public function down(): void
    {
        Schema::table('inscriptions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('proces_verbal_id');
        });
    }
};
