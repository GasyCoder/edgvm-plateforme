<?php

namespace App\Support;

use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Classeur Excel (.xlsx), d'une ou plusieurs feuilles, écrit sans dépendance : en-tête en gras et figée,
 * filtre automatique, nombres alignés avec séparateur de milliers, largeurs de colonnes ajustées.
 */
class FichierExcel
{
    /**
     * @param  array<int, string>  $entetes
     * @param  iterable<array<int, mixed>>  $lignes
     */
    public static function telecharger(string $nomFichier, array $entetes, iterable $lignes, string $nomFeuille = 'Feuille 1'): StreamedResponse
    {
        return self::envoyer(self::ecrire($entetes, $lignes, $nomFeuille), $nomFichier);
    }

    /**
     * Envoie un classeur déjà écrit, puis efface le fichier temporaire.
     */
    public static function envoyer(string $chemin, string $nomFichier): StreamedResponse
    {
        return response()->streamDownload(function () use ($chemin): void {
            readfile($chemin);
            @unlink($chemin);
        }, $nomFichier, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Écrit le classeur dans un fichier temporaire et renvoie son chemin.
     *
     * @param  array<int, string>  $entetes
     * @param  iterable<array<int, mixed>>  $lignes
     */
    public static function ecrire(array $entetes, iterable $lignes, string $nomFeuille = 'Feuille 1'): string
    {
        $rangees = [1 => $entetes];
        foreach ($lignes as $ligne) {
            $rangees[] = array_values($ligne);
        }

        return self::ecrireClasseur([['nom' => $nomFeuille, 'lignes' => $rangees, 'entete' => 1, 'filtre' => true]]);
    }

    /**
     * Classeur de plusieurs feuilles. Chaque feuille donne ses lignes indexées par numéro de ligne Excel (des lignes
     * peuvent manquer), la ligne d'en-tête (en gras sur fond vert, figée), les lignes en gras, et si les nombres
     * prennent le séparateur de milliers. « libres » : lignes de titre, sans effet sur la largeur des colonnes.
     * « a_imprimer » : A4 paysage, toutes les colonnes sur la page, cellules bordées où les textes longs passent à la ligne.
     *
     * @param  array<int, array{nom: string, lignes: array<int, array<int, mixed>>, entete?: ?int, gras?: array<int, int>, filtre?: bool, milliers?: bool, libres?: array<int, int>, a_imprimer?: bool}>  $feuilles
     */
    public static function ecrireClasseur(array $feuilles): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'xlsx');
        $archive = new ZipArchive;

        if ($chemin === false || $archive->open($chemin, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de préparer le fichier Excel.');
        }

        $types = '';
        $relations = '';
        $declarations = '';
        $nomsPris = [];

        foreach (array_values($feuilles) as $index => $feuille) {
            $numero = $index + 1;
            $types .= '<Override PartName="/xl/worksheets/sheet'.$numero.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $relations .= '<Relationship Id="rId'.$numero.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$numero.'.xml"/>';
            $declarations .= '<sheet name="'.self::texte(self::nomFeuille($feuille['nom'], $nomsPris)).'" sheetId="'.$numero.'" r:id="rId'.$numero.'"/>';
            $archive->addFromString('xl/worksheets/sheet'.$numero.'.xml', self::feuille($feuille));
        }

        $archive->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .$types
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');
        $archive->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $archive->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$declarations.'</sheets>'
            .'</workbook>');
        $archive->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$relations
            .'<Relationship Id="rId'.(count($feuilles) + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $archive->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0F5132"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"><color rgb="FFB9C2BD"/></left><right style="thin"><color rgb="FFB9C2BD"/></right><top style="thin"><color rgb="FFB9C2BD"/></top><bottom style="thin"><color rgb="FFB9C2BD"/></bottom><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="5">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf>'
            .'</cellXfs>'
            .'</styleSheet>');

        $archive->close();

        return $chemin;
    }

    /**
     * @param  array{nom: string, lignes: array<int, array<int, mixed>>, entete?: ?int, gras?: array<int, int>, filtre?: bool, milliers?: bool, libres?: array<int, int>, a_imprimer?: bool}  $feuille
     */
    private static function feuille(array $feuille): string
    {
        $entete = $feuille['entete'] ?? null;
        $gras = $feuille['gras'] ?? [];
        $aImprimer = $feuille['a_imprimer'] ?? false;
        $milliers = ! $aImprimer && ($feuille['milliers'] ?? true);
        $libres = $feuille['libres'] ?? [];
        $lignes = $feuille['lignes'];
        ksort($lignes);

        $largeurs = $entete !== null ? array_map(fn (mixed $titre): int => mb_strlen((string) $titre), $lignes[$entete] ?? []) : [];
        $rangees = [];
        $derniere = 1;
        $colonnesMax = 1;

        foreach ($lignes as $numero => $valeurs) {
            $style = match (true) {
                $numero === $entete => 1,
                in_array($numero, $gras, true) => 3,
                $aImprimer && ! in_array($numero, $libres, true) => 4,
                default => 0,
            };
            $mesurees = $largeurs;
            $rangees[] = self::rangee($numero, array_values($valeurs), $largeurs, $style, $milliers);
            if (in_array($numero, $libres, true)) {
                $largeurs = $mesurees;
            }
            $derniere = max($derniere, $numero);
            $colonnesMax = max($colonnesMax, count($valeurs));
        }

        $largeurs = array_map(fn (int $largeur): int => $aImprimer ? min(max($largeur + 2, 5), 48) : min(max($largeur + 2, 8), 60), $largeurs);
        $colonnes = collect($largeurs)->map(fn (int $largeur, int $index) => sprintf('<col min="%1$d" max="%1$d" width="%2$d" customWidth="1"/>', $index + 1, $largeur))->implode('');
        if ($aImprimer) {
            $rangees = self::ajusterHauteurs($rangees, $lignes, $largeurs, [$entete, ...$libres]);
        }
        $vue = $entete !== null
            ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="'.$entete.'" topLeftCell="A'.($entete + 1).'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            : '';
        $filtre = $entete !== null && ($feuille['filtre'] ?? false)
            ? '<autoFilter ref="A'.$entete.':'.self::colonne(max(count($lignes[$entete] ?? []), 1)).max($derniere, $entete).'"/>'
            : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .($aImprimer ? '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>' : '')
            .$vue
            .($colonnes !== '' ? '<cols>'.$colonnes.'</cols>' : '')
            .'<sheetData>'.implode('', $rangees).'</sheetData>'
            .$filtre
            .($aImprimer ? '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>' : '')
            .'</worksheet>';
    }

    /**
     * Hauteur de chaque ligne d'après son texte le plus long : tous les tableurs ne la calculent pas à l'ouverture.
     *
     * @param  array<int, string>  $rangees
     * @param  array<int, array<int, mixed>>  $lignes
     * @param  array<int, int>  $largeurs
     * @param  array<int, ?int>  $exceptions
     * @return array<int, string>
     */
    private static function ajusterHauteurs(array $rangees, array $lignes, array $largeurs, array $exceptions): array
    {
        foreach (array_keys($lignes) as $rang => $numero) {
            if (in_array($numero, $exceptions, true)) {
                continue;
            }
            $hauteur = collect(array_values($lignes[$numero]))->map(fn (mixed $valeur, int $index): int => count(explode("\n", wordwrap(Str::ascii((string) $valeur), max($largeurs[$index] - 3, 1), "\n", true))))->max();
            $rangees[$rang] = str_replace('<row r="'.$numero.'">', '<row r="'.$numero.'" ht="'.(15 * $hauteur + 3).'" customHeight="1">', $rangees[$rang]);
        }

        return $rangees;
    }

    /**
     * Nom de feuille accepté par Excel : sans caractère interdit, 31 caractères au plus, unique dans le classeur.
     *
     * @param  array<int, string>  $pris
     */
    private static function nomFeuille(string $nom, array &$pris): string
    {
        $base = trim(mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $nom), 0, 31)) ?: 'Feuille';
        $candidat = $base;
        $rang = 2;
        while (in_array(mb_strtolower($candidat), $pris, true)) {
            $suffixe = ' ('.$rang++.')';
            $candidat = mb_substr($base, 0, 31 - mb_strlen($suffixe)).$suffixe;
        }
        $pris[] = mb_strtolower($candidat);

        return $candidat;
    }

    /**
     * @param  array<int, mixed>  $valeurs
     * @param  array<int, int>  $largeurs
     */
    private static function rangee(int $numero, array $valeurs, array &$largeurs, int $style = 0, bool $milliers = true): string
    {
        $cellules = '';

        foreach ($valeurs as $index => $valeur) {
            $reference = self::colonne($index + 1).$numero;
            $largeurs[$index] = max($largeurs[$index] ?? 0, mb_strlen((string) $valeur) + (is_int($valeur) || is_float($valeur) ? 3 : 0));

            if ($valeur === null || $valeur === '') {
                $cellules .= $style === 4 ? '<c r="'.$reference.'" s="4"/>' : '';

                continue;
            }

            $cellules .= match (true) {
                $style === 1 => '<c r="'.$reference.'" s="1" t="inlineStr"><is><t>'.self::texte((string) $valeur).'</t></is></c>',
                is_int($valeur), is_float($valeur) => '<c r="'.$reference.'"'.($milliers ? ' s="2"' : ($style ? ' s="'.$style.'"' : '')).'><v>'.$valeur.'</v></c>',
                default => '<c r="'.$reference.'"'.($style ? ' s="'.$style.'"' : '').' t="inlineStr"><is><t xml:space="preserve">'.self::texte((string) $valeur).'</t></is></c>',
            };
        }

        return '<row r="'.$numero.'">'.$cellules.'</row>';
    }

    /** 1 donne A, 27 donne AA */
    private static function colonne(int $numero): string
    {
        $lettres = '';

        while ($numero > 0) {
            $reste = ($numero - 1) % 26;
            $lettres = chr(65 + $reste).$lettres;
            $numero = intdiv($numero - 1, 26);
        }

        return $lettres;
    }

    private static function texte(string $valeur): string
    {
        return htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $valeur), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
