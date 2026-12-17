<?php

use App\Models\ModeleActe;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Fiches d'évaluation délivrées : date, heure et modalité de l'audition sur trois lignes (demandé par l'utilisateur).
     * Seule la ligne jamais retouchée par l'École est remplacée ; les actes délivrés ne changent pas.
     */
    public function up(): void
    {
        $this->remplacer('fiche-evaluation-candidature', self::ANCIENNE_LIGNE_CANDIDATURE, self::TROIS_LIGNES);
        $this->remplacer('fiche-evaluation-doctorant', self::ANCIENNE_LIGNE_DOCTORANT, self::TROIS_LIGNES, function (array $champs): array {
            return $this->remplacerChamp($champs, 'audition', self::CHAMPS_AUDITION_DOCTORANT);
        });
    }

    public function down(): void
    {
        $this->remplacer('fiche-evaluation-candidature', self::TROIS_LIGNES, self::ANCIENNE_LIGNE_CANDIDATURE);
        $this->remplacer('fiche-evaluation-doctorant', self::TROIS_LIGNES, self::ANCIENNE_LIGNE_DOCTORANT, function (array $champs): array {
            $champs = array_values(array_filter($champs, fn (array $champ): bool => ! in_array($champ['cle'] ?? null, ['heure_audition', 'modalite_audition'], true)));

            return $this->remplacerChamp($champs, 'date_audition', [self::ANCIEN_CHAMP_DOCTORANT]);
        });
    }

    /**
     * @param  (callable(array<int, array<string, mixed>>): array<int, array<string, mixed>>)|null  $champs
     */
    private function remplacer(string $code, string $avant, string $apres, ?callable $champs = null): void
    {
        $modele = ModeleActe::query()->where('code', $code)->first();

        if ($modele === null || substr_count($modele->corps, $avant) !== 1) {
            return;
        }

        $modele->update(array_filter([
            'corps' => str_replace($avant, $apres, $modele->corps),
            'champs' => $champs ? $champs($modele->champs ?? []) : null,
        ], fn (mixed $valeur): bool => $valeur !== null));
    }

    /**
     * @param  array<int, array<string, mixed>>  $champs
     * @param  array<int, array<string, mixed>>  $nouveaux
     * @return array<int, array<string, mixed>>
     */
    private function remplacerChamp(array $champs, string $cle, array $nouveaux): array
    {
        $rang = array_search($cle, array_column($champs, 'cle'), true);

        if ($rang === false) {
            return $champs;
        }

        array_splice($champs, $rang, 1, $nouveaux);

        return $champs;
    }

    private const ANCIENNE_LIGNE_CANDIDATURE = "<p>Date d'audition : {{date_audition}}, heure d'audition : {{heure_audition}} et l'audition s'est déroulée en {{modalite_audition}}</p>";

    private const ANCIENNE_LIGNE_DOCTORANT = "<p>Date d'audition : {{audition}}</p>";

    private const TROIS_LIGNES = "<p>Date d'audition : {{date_audition}}</p>\n<p>Heure d'audition : {{heure_audition}}</p>\n<p>L'audition s'est déroulée en {{modalite_audition}}</p>";

    private const ANCIEN_CHAMP_DOCTORANT = ['cle' => 'audition', 'libelle' => "Date d'audition (avec l'heure et la modalité)", 'type' => 'texte', 'obligatoire' => true];

    private const CHAMPS_AUDITION_DOCTORANT = [
        ['cle' => 'date_audition', 'libelle' => "Date d'audition", 'type' => 'date', 'obligatoire' => true],
        ['cle' => 'heure_audition', 'libelle' => "Heure d'audition", 'type' => 'heure', 'obligatoire' => false],
        ['cle' => 'modalite_audition', 'libelle' => "Modalité de l'audition", 'type' => 'choix', 'options' => ['PRESENTIEL', 'VISIOCONFÉRENCE'], 'obligatoire' => false],
    ];
};
