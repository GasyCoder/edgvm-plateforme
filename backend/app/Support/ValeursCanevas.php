<?php

namespace App\Support;

use App\Anomalies\Controles\ValeurTableur;
use App\Enums\CodeRedoublement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Lecture des valeurs du canevas du Ministère telles qu'Excel les écrit : dates sous toutes leurs formes
 * (« 30/05/2008 », « 25 fev-09 », numéro de série), taux de bourse en fraction ou en pourcentage, code de redoublement.
 * Une valeur illisible donne null : l'appelant la signale, rien n'est deviné.
 */
class ValeursCanevas
{
    /** Préfixes des mois (français et anglais), du plus long au plus court pour que « juin » ne soit pas lu « jui... ». */
    private const MOIS = [
        'juin' => 6, 'juil' => 7, 'jun' => 6, 'jul' => 7,
        'jan' => 1, 'fev' => 2, 'feb' => 2, 'mar' => 3, 'avr' => 4, 'apr' => 4, 'mai' => 5, 'may' => 5,
        'aou' => 8, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    /** Champs du canevas et dernier diplôme, importés tels quels (texte) */
    public const TEXTES = ['nom_mere', 'piece_delivree_a', 'bac_serie', 'diplome', 'universite_diplome', 'bourse_reference'];

    /** Champs date du canevas et leur nom dans les messages */
    public const DATES = ['piece_delivree_le' => 'Date de délivrance', 'bourse_demandee_le' => 'Date de demande de bourse'];

    public static function date(string $valeur): ?string
    {
        $valeur = trim($valeur);

        if ($valeur === '' || ValeurTableur::estErreur($valeur)) {
            return null;
        }

        if (preg_match('/^\d{5}$/', $valeur) && (int) $valeur >= 20000 && (int) $valeur <= 80000) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $valeur)->toDateString();
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $valeur, $m)) {
            return self::construire((int) $m[3], (int) $m[2], $m[1]);
        }

        if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2}|\d{4})$/', $valeur, $m)) {
            return self::construire((int) $m[1], (int) $m[2], $m[3]);
        }

        $texte = Str::of($valeur)->ascii()->lower()->toString();
        if (preg_match('/^(\d{1,2})[\s.\-]*([a-z]+)\.?[\s.\-]*(\d{2}|\d{4})$/', $texte, $m)) {
            foreach (self::MOIS as $prefixe => $mois) {
                if (str_starts_with($m[2], $prefixe)) {
                    return self::construire((int) $m[1], $mois, $m[3]);
                }
            }
        }

        return null;
    }

    /**
     * Taux en pourcentage entier : « 0.25 », « 0,25 », « 25 % » et « 25 » donnent 25 ; « 1 » donne 100 (fraction du canevas).
     */
    public static function taux(string $valeur): ?int
    {
        $nombre = str_replace([' ', '%', ','], ['', '', '.'], trim($valeur));

        if (! is_numeric($nombre) || (float) $nombre < 0) {
            return null;
        }

        $taux = (float) $nombre <= 1 ? (float) $nombre * 100 : (float) $nombre;

        return $taux <= 100 ? (int) round($taux) : null;
    }

    public static function codeRedoublement(string $valeur): ?CodeRedoublement
    {
        return match (Str::of($valeur)->ascii()->upper()->trim()->substr(0, 1)->toString()) {
            'N' => CodeRedoublement::Nouveau,
            'R' => CodeRedoublement::Redoublant,
            'T' => CodeRedoublement::Triplant,
            default => null,
        };
    }

    /**
     * Convertit les colonnes du canevas d'une ligne (texte, dates, année du bac, taux) au format des règles du dossier.
     *
     * @param  array<string, string>  $valeurs
     * @return array{0: array<string, mixed>, 1: array<int, string>, 2: array<int, string>} données, erreurs, champs déjà signalés
     */
    public static function convertir(array $valeurs): array
    {
        $donnees = collect($valeurs)->only(self::TEXTES)->all();
        $erreurs = [];
        $signales = [];

        foreach (self::DATES as $champ => $nom) {
            if (! isset($valeurs[$champ])) {
                continue;
            }
            $date = self::date($valeurs[$champ]);
            if ($date) {
                $donnees[$champ] = $date;
            } else {
                $erreurs[] = "{$nom} illisible : « {$valeurs[$champ]} » (format attendu : 25/03/2009).";
                $signales[] = $champ;
            }
        }

        if (isset($valeurs['bac_annee'])) {
            $donnees['bac_annee'] = ctype_digit($valeurs['bac_annee']) ? (int) $valeurs['bac_annee'] : $valeurs['bac_annee'];
        }

        if (isset($valeurs['taux_bourse'])) {
            $taux = self::taux($valeurs['taux_bourse']);
            if ($taux === null) {
                $erreurs[] = "Taux de bourse illisible : « {$valeurs['taux_bourse']} » (0, 0.25, 1 ou 25 %).";
                $signales[] = 'taux_bourse';
            } else {
                $donnees['taux_bourse'] = $taux;
            }
        }

        return [$donnees, $erreurs, $signales];
    }

    private static function construire(int $jour, int $mois, string $annee): ?string
    {
        if (strlen($annee) === 2) {
            $siecle = (int) $annee <= (int) now()->format('y') ? 2000 : 1900;
            $annee = (string) ($siecle + (int) $annee);
        }

        return checkdate($mois, $jour, (int) $annee) ? sprintf('%04d-%02d-%02d', (int) $annee, $mois, $jour) : null;
    }
}
