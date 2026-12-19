<?php

use App\Support\Pays;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pays du doctorant, déduit de sa nationalité quand elle est connue, et tarif des étrangers parmi les frais
 * (il était dans le contenu de la fiche d'inscription). Les frais déjà dus ne changent pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctorants', function (Blueprint $table): void {
            $table->string('pays', 60)->nullable()->after('nationalite');
        });
        Schema::table('types_frais', function (Blueprint $table): void {
            $table->unsignedBigInteger('montant_etrangers')->nullable()->after('montants_niveaux');
        });

        foreach (DB::table('doctorants')->whereNotNull('nationalite')->distinct()->pluck('nationalite') as $nationalite) {
            $pays = Pays::deNationalite($nationalite);
            if ($pays !== null) {
                DB::table('doctorants')->where('nationalite', $nationalite)->update(['pays' => $pays, 'nationalite' => Pays::LISTE[$pays]]);
            }
        }

        $droits = DB::table('reglages')->where('cle', 'fiche_inscription.droits_etrangers')->value('valeur');
        DB::table('types_frais')->where('code', 'droits-inscription')->update(['montant_etrangers' => (int) ($droits ?? 1_400_000)]);
        DB::table('reglages')->where('cle', 'fiche_inscription.droits_etrangers')->delete();
    }

    public function down(): void
    {
        Schema::table('types_frais', fn (Blueprint $table) => $table->dropColumn('montant_etrangers'));
        Schema::table('doctorants', fn (Blueprint $table) => $table->dropColumn('pays'));
    }
};
