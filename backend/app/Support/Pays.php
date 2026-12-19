<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Pays d'un doctorant ou d'un candidat, et la nationalité qui va avec. Le pays décide des droits d'inscription :
 * Madagascar, le tarif des nationaux ; un autre pays, celui des étrangers (`TypeFrais::montantPour()`).
 */
class Pays
{
    public const NATIONAL = 'Madagascar';

    /** Pays => nationalité, telle que l'École l'écrit dans ses dossiers ; les plus fréquents en premier */
    public const LISTE = [
        self::NATIONAL => 'Malagasy',
        'Comores' => 'Comorien',
        'Congo (RDC)' => 'Congolais (RDC)',

        'Afrique du Sud' => 'Sud-Africain',
        'Algérie' => 'Algérien',
        'Allemagne' => 'Allemand',
        'Angola' => 'Angolais',
        'Belgique' => 'Belge',
        'Bénin' => 'Béninois',
        'Botswana' => 'Botswanais',
        'Burkina Faso' => 'Burkinabé',
        'Burundi' => 'Burundais',
        'Cameroun' => 'Camerounais',
        'Canada' => 'Canadien',
        'Cap-Vert' => 'Cap-Verdien',
        'Centrafrique' => 'Centrafricain',
        'Chine' => 'Chinois',
        'Congo (Brazzaville)' => 'Congolais (Brazzaville)',
        "Côte d'Ivoire" => 'Ivoirien',
        'Djibouti' => 'Djiboutien',
        'Égypte' => 'Égyptien',
        'Érythrée' => 'Érythréen',
        'Espagne' => 'Espagnol',
        'Eswatini' => 'Swazi',
        'États-Unis' => 'Américain',
        'Éthiopie' => 'Éthiopien',
        'France' => 'Français',
        'Gabon' => 'Gabonais',
        'Gambie' => 'Gambien',
        'Ghana' => 'Ghanéen',
        'Guinée' => 'Guinéen',
        'Guinée-Bissau' => 'Bissau-Guinéen',
        'Guinée équatoriale' => 'Équato-Guinéen',
        'Haïti' => 'Haïtien',
        'Inde' => 'Indien',
        'Indonésie' => 'Indonésien',
        'Italie' => 'Italien',
        'Japon' => 'Japonais',
        'Kenya' => 'Kényan',
        'Lesotho' => 'Lésothien',
        'Liberia' => 'Libérien',
        'Libye' => 'Libyen',
        'Malawi' => 'Malawite',
        'Mali' => 'Malien',
        'Maroc' => 'Marocain',
        'Maurice' => 'Mauricien',
        'Mauritanie' => 'Mauritanien',
        'Mozambique' => 'Mozambicain',
        'Namibie' => 'Namibien',
        'Niger' => 'Nigérien',
        'Nigeria' => 'Nigérian',
        'Ouganda' => 'Ougandais',
        'Pakistan' => 'Pakistanais',
        'Royaume-Uni' => 'Britannique',
        'Russie' => 'Russe',
        'Rwanda' => 'Rwandais',
        'Sao Tomé-et-Principe' => 'Santoméen',
        'Sénégal' => 'Sénégalais',
        'Seychelles' => 'Seychellois',
        'Sierra Leone' => 'Sierra-Léonais',
        'Somalie' => 'Somalien',
        'Soudan' => 'Soudanais',
        'Soudan du Sud' => 'Sud-Soudanais',
        'Suisse' => 'Suisse',
        'Tanzanie' => 'Tanzanien',
        'Tchad' => 'Tchadien',
        'Togo' => 'Togolais',
        'Tunisie' => 'Tunisien',
        'Zambie' => 'Zambien',
        'Zimbabwe' => 'Zimbabwéen',

        /* Nationalité à écrire soi-même */
        'Autre pays' => '',
    ];

    /**
     * Pays d'une nationalité écrite librement (« malgache », « Comorienne », « CONGO (RDC) ») ; null si elle n'est pas reconnue.
     */
    public static function deNationalite(?string $nationalite): ?string
    {
        $cle = self::cle((string) $nationalite);
        if ($cle === '') {
            return null;
        }
        if (Str::startsWith($cle, ['malagas', 'malgach', 'madagas'])) {
            return self::NATIONAL;
        }

        foreach (self::LISTE as $pays => $habitant) {
            $masculin = self::cle($habitant);
            if ($masculin !== '' && in_array($cle, [self::cle($pays), $masculin, "{$masculin}e", "{$masculin}ne"], true)) {
                return $pays;
            }
        }

        return null;
    }

    /**
     * @return list<array{nom: string, nationalite: string}>
     */
    public static function choix(): array
    {
        return array_map(fn (string $nom, string $nationalite): array => ['nom' => $nom, 'nationalite' => $nationalite], array_keys(self::LISTE), array_values(self::LISTE));
    }

    private static function cle(string $texte): string
    {
        return Str::squish(Str::lower(Str::ascii($texte)));
    }
}
