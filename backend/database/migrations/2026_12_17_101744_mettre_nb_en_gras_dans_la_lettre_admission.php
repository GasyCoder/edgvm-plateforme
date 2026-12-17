<?php

use App\Models\ModeleActe;
use Illuminate\Database\Migrations\Migration;

/**
 * « NB : » en gras dans la lettre d'admission en première année (demandé par l'utilisateur).
 * Seul le texte de départ change : une lettre déjà réécrite par l'École dans Actes > Modèles est laissée telle quelle.
 */
return new class extends Migration
{
    private const AVANT = '>NB&nbsp;: Tout dossier';

    private const APRES = '><strong>NB&nbsp;:</strong> Tout dossier';

    public function up(): void
    {
        $this->remplacer(self::AVANT, self::APRES);
    }

    public function down(): void
    {
        $this->remplacer(self::APRES, self::AVANT);
    }

    private function remplacer(string $avant, string $apres): void
    {
        $modele = ModeleActe::query()->where('code', 'admission-doctorat')->first();
        if ($modele === null || ! str_contains((string) $modele->corps, $avant)) {
            return;
        }

        $modele->update(['corps' => str_replace($avant, $apres, (string) $modele->corps)]);
    }
};
