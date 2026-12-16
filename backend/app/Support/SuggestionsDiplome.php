<?php

namespace App\Support;

use App\Anomalies\Controles\MiseEnForme;
use App\Anomalies\Controles\ValeurTableur;
use App\Models\Doctorant;
use Illuminate\Support\Str;

/**
 * Diplômes et universités proposés dans le formulaire d'un dossier : tout ce qui a déjà été saisi,
 * pour un doctorant comme pour un candidat, puis une liste de départ. Rien n'est à gérer à part :
 * une valeur nouvelle est proposée dès que son dossier est enregistré.
 */
class SuggestionsDiplome
{
    /** Liste de départ, tant que les dossiers ne sont pas remplis */
    private const DEPART = [
        'diplome' => ['Master 2', 'Master recherche', 'Master professionnel', 'DEA', "Diplôme d'ingénieur", 'Doctorat en médecine'],
        'universite_diplome' => [
            'Université de Mahajanga', "Université d'Antananarivo", "Université d'Antsiranana",
            'Université de Fianarantsoa', 'Université de Toamasina', 'Université de Toliara',
        ],
    ];

    /**
     * @return array{diplome: array<int, string>, universite_diplome: array<int, string>}
     */
    public static function toutes(): array
    {
        return [
            'diplome' => self::pour('diplome'),
            'universite_diplome' => self::pour('universite_diplome'),
        ];
    }

    /**
     * Une même valeur écrite de plusieurs façons (majuscules, accents, espaces) n'est proposée qu'une fois,
     * sous l'écriture la plus utilisée. Compté ici et non en SQL : MySQL confondrait ces écritures et en garderait une au hasard.
     *
     * @return array<int, string>
     */
    private static function pour(string $champ): array
    {
        return Doctorant::query()
            ->whereNotNull($champ)->where($champ, '!=', '')
            ->toBase()->pluck($champ)
            ->reject(fn (string $valeur): bool => ValeurTableur::estErreur($valeur))
            ->countBy(fn (string $valeur): string => MiseEnForme::nettoyer($valeur))
            ->sortDesc()->keys()
            ->map(fn (int|string $valeur): string => (string) $valeur)
            ->concat(self::DEPART[$champ])
            ->unique(fn (string $valeur): string => Str::of($valeur)->ascii()->lower()->toString())
            ->sortBy(fn (string $valeur): string => Str::of($valeur)->ascii()->lower()->toString())
            ->values()->all();
    }
}
