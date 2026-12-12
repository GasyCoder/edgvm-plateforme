<?php

use App\Models\ModeleActe;
use Database\Seeders\ModelesActesSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Empreinte du texte d'origine de la fiche de candidature (jamais retouché dans l'interface) */
    private const TEXTE_ORIGINE = '8a4a0555f53277c3bf7aa31681fb4dcd';

    /**
     * Fiche de candidature présentée comme celle des doctorants : sans « (Cette fiche sera jointe au dossier du Doctorant) »,
     * un examinateur par ligne et la modalité de l'audition en ligne « Libellé : valeur ». Un texte retouché par l'École
     * perd seulement la phrase. Les actes déjà délivrés gardent leur texte.
     */
    public function up(): void
    {
        $modele = ModeleActe::query()->where('code', 'fiche-evaluation-candidature')->first();
        if ($modele === null) {
            return;
        }

        $modele->update(['corps' => md5($modele->corps) === self::TEXTE_ORIGINE
            ? ModelesActesSeeder::modeles()['fiche-evaluation-candidature']['corps']
            : trim(preg_replace('#<p[^>]*>\(Cette fiche sera jointe au dossier du Doctorant\)</p>\s*#u', '', $modele->corps))]);
    }

    public function down(): void
    {
        //
    }
};
