<?php

use App\Models\ModeleActe;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const ANCIEN = "FICHE D'EVALUATION DU DOCTORANT";

    private const NOUVEAU = "FICHE D'ÉVALUATION DU RAPPORT DE L'ÉTAT D'AVANCEMENT";

    /**
     * La fiche envoyée à un doctorant (D1, D2, D3) porte le titre du modèle de l'École, comme la fiche exportée.
     * Un titre retouché dans l'interface est gardé ; les actes déjà délivrés ne changent pas.
     */
    public function up(): void
    {
        ModeleActe::query()->where('code', 'fiche-evaluation-doctorant')->where('titre', self::ANCIEN)->update(['titre' => self::NOUVEAU]);
    }

    public function down(): void
    {
        ModeleActe::query()->where('code', 'fiche-evaluation-doctorant')->where('titre', self::NOUVEAU)->update(['titre' => self::ANCIEN]);
    }
};
