<?php

use App\Models\ModeleActe;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const LIGNE_RAPPORT = "<p>Évaluation du rapport d'avancement : <strong>{{evaluation_rapport}}</strong></p>";

    private const LIGNE_DOCUMENT = "\n<p>Évaluation du document de la thèse : <strong>{{evaluation_document}}</strong></p>";

    private const CHAMP = ['cle' => 'evaluation_document', 'libelle' => 'Évaluation du document de la thèse', 'type' => 'texte_long', 'obligatoire' => false];

    /**
     * Fiche d'évaluation d'un doctorant : l'avis sur le document de la thèse après celui du rapport (demandé par l'utilisateur).
     * Un texte revu par l'École ne change pas, ni les actes délivrés.
     */
    public function up(): void
    {
        $modele = $this->modele();
        if ($modele === null || substr_count($modele->corps, self::LIGNE_RAPPORT) !== 1 || str_contains($modele->corps, '{{evaluation_document}}')) {
            return;
        }

        $champs = $this->sansChamp($modele);
        $rang = array_search('evaluation_rapport', array_column($champs, 'cle'), true);
        array_splice($champs, $rang === false ? count($champs) : $rang + 1, 0, [self::CHAMP]);

        $modele->update(['corps' => str_replace(self::LIGNE_RAPPORT, self::LIGNE_RAPPORT.self::LIGNE_DOCUMENT, $modele->corps), 'champs' => $champs]);
    }

    public function down(): void
    {
        $modele = $this->modele();
        $modele?->update(['corps' => str_replace(self::LIGNE_DOCUMENT, '', $modele->corps), 'champs' => $this->sansChamp($modele)]);
    }

    private function modele(): ?ModeleActe
    {
        return ModeleActe::query()->where('code', 'fiche-evaluation-doctorant')->first();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function sansChamp(ModeleActe $modele): array
    {
        return array_values(array_filter($modele->champs ?? [], fn (array $champ): bool => ($champ['cle'] ?? null) !== self::CHAMP['cle']));
    }
};
