<?php

use App\Models\ModeleActe;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private const MENTION = '<p style="text-align: center">(Cette fiche sera jointe au dossier du Doctorant)</p>';

    /**
     * Les fiches d'évaluation (doctorant et candidature) portent de nouveau la mention sous leur titre, toujours,
     * demandé par l'utilisateur. Le reste du texte, même retouché, est gardé ; les actes déjà délivrés ne changent pas.
     */
    public function up(): void
    {
        ModeleActe::query()->whereIn('code', ['fiche-evaluation-doctorant', 'fiche-evaluation-candidature'])->get()
            ->reject(fn (ModeleActe $modele): bool => str_contains($modele->corps, 'Cette fiche sera jointe au dossier'))
            ->each(fn (ModeleActe $modele) => $modele->update(['corps' => self::MENTION."\n".$modele->corps]));
    }

    public function down(): void
    {
        ModeleActe::query()->whereIn('code', ['fiche-evaluation-doctorant', 'fiche-evaluation-candidature'])->get()
            ->each(fn (ModeleActe $modele) => $modele->update(['corps' => str_replace([self::MENTION."\n", self::MENTION], '', $modele->corps)]));
    }
};
