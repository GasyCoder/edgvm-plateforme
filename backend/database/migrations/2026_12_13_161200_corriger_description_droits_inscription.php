<?php

use App\Models\TypeFrais;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const ANCIENNE = 'Appliqués à chaque inscription annuelle, selon le niveau.';

    private const NOUVELLE = "Inscription ou réinscription pour l'année universitaire.";

    /**
     * Les doctorants lisent maintenant cette description, et le tarif ne dépend pas toujours du niveau.
     * Un texte déjà modifié par l'École n'est pas touché.
     */
    public function up(): void
    {
        TypeFrais::query()->where('code', 'droits-inscription')->where('description', self::ANCIENNE)->update(['description' => self::NOUVELLE]);
    }

    public function down(): void
    {
        TypeFrais::query()->where('code', 'droits-inscription')->where('description', self::NOUVELLE)->update(['description' => self::ANCIENNE]);
    }
};
