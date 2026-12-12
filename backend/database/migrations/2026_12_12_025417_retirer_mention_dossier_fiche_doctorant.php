<?php

use App\Models\ModeleActe;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * La fiche d'évaluation du doctorant ne porte plus « (Cette fiche sera jointe au dossier du Doctorant) ».
     * Les actes déjà délivrés gardent leur texte.
     */
    public function up(): void
    {
        $modele = ModeleActe::query()->where('code', 'fiche-evaluation-doctorant')->first();

        $modele?->update(['corps' => trim(preg_replace('#<p[^>]*>\(Cette fiche sera jointe au dossier du Doctorant\)</p>\s*#u', '', $modele->corps))]);
    }

    public function down(): void
    {
        //
    }
};
