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
    /** Styles d'une feuille « document », après les quatre styles des listes : police, fond, bordure, alignement */
    private const STYLES_DOCUMENT = [
        'institution' => [4, 0, 0, 'center'],
        'grand' => [3, 0, 0, 'center'],
        'information' => [5, 0, 0, 'center'],
        'avis' => [6, 0, 0, 'center'],
        'entete' => [1, 2, 1, 'center'],
        'texte' => [0, 0, 1, 'left'],
        'gras' => [2, 0, 1, 'left'],
        'centre' => [0, 0, 1, 'center'],
        'pause' => [7, 3, 1, 'left'],
        'pause_centre' => [7, 3, 1, 'center'],
        'note' => [8, 0, 0, 'center'],
    ];

    /** Hauteur d'une ligne de texte, en points, quand elle n'est pas celle du tableau (16) */
    private const HAUTEURS = ['institution' => 21, 'grand' => 30, 'information' => 19, 'avis' => 21];

    /** Unités de dessin (EMU) : une colonne compte 7 pixels par caractère, un pixel 9 525 unités */
    private const UNITES_PAR_CARACTERE = 7 * 9525;

    private const UNITES_PAR_CENTIMETRE = 360_000;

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
     * prennent le séparateur de milliers.
     * Une feuille avec « titres » est un document à lire et à imprimer : voir feuilleDocument().
     *
     * @param  array<int, array{nom: string, lignes: array<int, array<int, mixed>>, entete?: ?int, gras?: array<int, int>, filtre?: bool, milliers?: bool}|array{nom: string, titres: array<int, array{style: string, texte: string, libelle?: string}>, colonnes: array<int, array{titre: string, largeur: int, centre?: bool, gras?: bool}>, rangees: array<int, array{valeurs: array<int, mixed>, gris?: bool}>, note?: array{texte: string, adresse: string}, images?: array<int, array{contenu: ?string, gauche?: float, droite?: float, hauteur: float}>, plusieurs_pages?: bool}>  $feuilles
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
        $nomsDefinis = '';

        foreach (array_values($feuilles) as $index => $feuille) {
            $numero = $index + 1;
            $types .= '<Override PartName="/xl/worksheets/sheet'.$numero.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $relations .= '<Relationship Id="rId'.$numero.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$numero.'.xml"/>';
            $nom = self::nomFeuille($feuille['nom'], $nomsPris);
            $declarations .= '<sheet name="'.self::texte($nom).'" sheetId="'.$numero.'" r:id="rId'.$numero.'"/>';
            if (($feuille['images'] ?? []) !== []) {
                $types .= self::ajouterImages($archive, $numero, $feuille['images'], array_column($feuille['colonnes'], 'largeur'));
            }
            if ($feuille['plusieurs_pages'] ?? false) {
                $entete = '$'.(count($feuille['titres']) + 2);
                $nomsDefinis .= '<definedName name="_xlnm.Print_Titles" localSheetId="'.$index.'">'.self::texte("'".str_replace("'", "''", $nom)."'!{$entete}:{$entete}").'</definedName>';
            }
            $archive->addFromString('xl/worksheets/sheet'.$numero.'.xml', isset($feuille['titres']) ? self::feuilleDocument($feuille) : self::feuille($feuille));
        }

        $archive->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Default Extension="png" ContentType="image/png"/><Default Extension="jpeg" ContentType="image/jpeg"/><Default Extension="gif" ContentType="image/gif"/>'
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
            .($nomsDefinis === '' ? '' : '<definedNames>'.$nomsDefinis.'</definedNames>')
            .'</workbook>');
        $archive->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$relations
            .'<Relationship Id="rId'.(count($feuilles) + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $archive->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="9"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="20"/><color rgb="FF0F5132"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font><font><sz val="12"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="12"/><color rgb="FFA33A00"/><name val="Calibri"/></font><font><i/><sz val="11"/><color rgb="FF444444"/><name val="Calibri"/></font><font><u/><sz val="10"/><color rgb="FF0F5132"/><name val="Calibri"/></font></fonts>'
            .'<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0F5132"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF2F4F3"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"><color rgb="FFB9C2BD"/></left><right style="thin"><color rgb="FFB9C2BD"/></right><top style="thin"><color rgb="FFB9C2BD"/></top><bottom style="thin"><color rgb="FFB9C2BD"/></bottom><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="'.(4 + count(self::STYLES_DOCUMENT)).'">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .implode('', array_map(fn (array $style): string => sprintf('<xf numFmtId="0" fontId="%d" fillId="%d" borderId="%d" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="%s" vertical="center" wrapText="1"%s/></xf>', $style[0], $style[1], $style[2], $style[3], $style[3] === 'left' ? ' indent="1"' : ''), array_values(self::STYLES_DOCUMENT)))
            .'</cellXfs>'
            .'</styleSheet>');

        $archive->close();

        return $chemin;
    }

    /**
     * @param  array{nom: string, lignes: array<int, array<int, mixed>>, entete?: ?int, gras?: array<int, int>, filtre?: bool, milliers?: bool}  $feuille
     */
    private static function feuille(array $feuille): string
    {
        $entete = $feuille['entete'] ?? null;
        $gras = $feuille['gras'] ?? [];
        $milliers = $feuille['milliers'] ?? true;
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
                default => 0,
            };
            $rangees[] = self::rangee($numero, array_values($valeurs), $largeurs, $style, $milliers);
            $derniere = max($derniere, $numero);
            $colonnesMax = max($colonnesMax, count($valeurs));
        }

        $colonnes = self::colonnes(array_map(fn (int $largeur): int => min(max($largeur + 2, 8), 60), $largeurs));
        $vue = $entete !== null
            ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="'.$entete.'" topLeftCell="A'.($entete + 1).'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            : '';
        $filtre = $entete !== null && ($feuille['filtre'] ?? false)
            ? '<autoFilter ref="A'.$entete.':'.self::colonne(max(count($lignes[$entete] ?? []), 1)).max($derniere, $entete).'"/>'
            : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$vue
            .($colonnes !== '' ? '<cols>'.$colonnes.'</cols>' : '')
            .'<sheetData>'.implode('', $rangees).'</sheetData>'
            .$filtre
            .'</worksheet>';
    }

    /**
     * Feuille à lire et à imprimer (A4 paysage, toutes les colonnes sur la page) : titres centrés sur la largeur du tableau,
     * tableau bordé où les textes longs passent à la ligne, rien de figé, et une note avec un lien en dessous.
     *
     * @param  array{nom: string, titres: array<int, array{style: string, texte: string, libelle?: string}>, colonnes: array<int, array{titre: string, largeur: int, centre?: bool, gras?: bool}>, rangees: array<int, array{valeurs: array<int, mixed>, gris?: bool}>, note?: array{texte: string, adresse: string}}  $feuille
     */
    private static function feuilleDocument(array $feuille): string
    {
        $colonnes = $feuille['colonnes'];
        $largeurs = array_column($colonnes, 'largeur');
        $fin = self::colonne(count($colonnes));
        $rangees = '';
        $fusions = [];
        $numero = 0;

        foreach ($feuille['titres'] as $titre) {
            $numero++;
            $texte = self::texte($titre['texte']);
            $contenu = isset($titre['libelle'])
                ? '<r><rPr><sz val="12"/><color rgb="FF555555"/><rFont val="Calibri"/></rPr><t xml:space="preserve">'.self::texte($titre['libelle']).' : </t></r><r><rPr><b/><sz val="12"/><rFont val="Calibri"/></rPr><t xml:space="preserve">'.$texte.'</t></r>'
                : '<t xml:space="preserve">'.$texte.'</t>';
            /* Une police plus grande que celle du tableau tient moins de caractères sur la même largeur. */
            $hauteur = self::HAUTEURS[$titre['style']] * self::lignesDeTexte($titre['texte'], (int) (array_sum($largeurs) * 0.6));
            $rangees .= self::ligneHaute($numero, $hauteur, '<c r="A'.$numero.'" s="'.self::styleDocument($titre['style']).'" t="inlineStr"><is>'.$contenu.'</is></c>');
            $fusions[] = 'A'.$numero.':'.$fin.$numero;
        }

        $numero += 2;
        $rangees .= self::ligneHaute($numero, 24, implode('', array_map(fn (array $colonne, int $index): string => self::celluleDocument($index, $numero, $colonne['titre'], 'entete'), $colonnes, array_keys($colonnes))));

        foreach ($feuille['rangees'] as $rangee) {
            $numero++;
            $cellules = '';
            $hauteur = 1;
            foreach (array_values($rangee['valeurs']) as $index => $valeur) {
                $centre = $colonnes[$index]['centre'] ?? false;
                $style = ($rangee['gris'] ?? false) ? ($centre ? 'pause_centre' : 'pause') : ($centre ? 'centre' : (($colonnes[$index]['gras'] ?? false) ? 'gras' : 'texte'));
                $cellules .= self::celluleDocument($index, $numero, $valeur, $style);
                $hauteur = max($hauteur, self::lignesDeTexte((string) $valeur, $largeurs[$index] - 4));
            }
            $rangees .= self::ligneHaute($numero, 16 * $hauteur + 10, $cellules);
        }

        if (isset($feuille['note'])) {
            $numero += 2;
            $note = $feuille['note'];
            $formule = 'HYPERLINK("'.str_replace('"', '""', $note['adresse']).'","'.str_replace('"', '""', $note['texte']).'")';
            $rangees .= self::ligneHaute($numero, 18, '<c r="A'.$numero.'" s="'.self::styleDocument('note').'" t="str"><f>'.self::texte($formule).'</f><v>'.self::texte($note['texte']).'</v></c>');
            $fusions[] = 'A'.$numero.':'.$fin.$numero;
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<sheetViews><sheetView showGridLines="0" workbookViewId="0"/></sheetViews>'
            .'<cols>'.self::colonnes($largeurs).'</cols>'
            .'<sheetData>'.$rangees.'</sheetData>'
            .'<mergeCells count="'.count($fusions).'">'.implode('', array_map(fn (string $zone): string => '<mergeCell ref="'.$zone.'"/>', $fusions)).'</mergeCells>'
            .'<printOptions horizontalCentered="1"/>'
            .'<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            .(($feuille['plusieurs_pages'] ?? false) ? '<headerFooter><oddFooter>&amp;RPage &amp;P sur &amp;N</oddFooter></headerFooter>' : '')
            .(($feuille['images'] ?? []) !== [] ? '<drawing r:id="rId1"/>' : '')
            .'</worksheet>';
    }

    /**
     * Place les images d'une feuille « document » au-dessus de son tableau, à « gauche » ou à « droite » (distance au bord,
     * en centimètres), et renvoie la déclaration du dessin. Une image illisible ou d'un autre format est laissée de côté.
     *
     * @param  array<int, array{contenu: ?string, gauche?: float, droite?: float, hauteur: float}>  $images
     * @param  array<int, int>  $largeurs  largeurs des colonnes, en caractères
     */
    private static function ajouterImages(ZipArchive $archive, int $feuille, array $images, array $largeurs): string
    {
        $colonnes = array_map(fn (int $largeur): int => $largeur * self::UNITES_PAR_CARACTERE, $largeurs);
        $dessins = '';
        $relations = '';
        $rang = 0;

        foreach ($images as $image) {
            $taille = $image['contenu'] === null ? false : @getimagesizefromstring($image['contenu']);
            $extension = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpeg', IMAGETYPE_GIF => 'gif'][$taille[2] ?? 0] ?? null;
            if ($extension === null) {
                continue;
            }

            $rang++;
            $hauteur = (int) ($image['hauteur'] * self::UNITES_PAR_CENTIMETRE);
            $largeur = (int) ($hauteur * $taille[0] / $taille[1]);
            $position = isset($image['droite'])
                ? max(0, array_sum($colonnes) - $largeur - (int) ($image['droite'] * self::UNITES_PAR_CENTIMETRE))
                : (int) ($image['gauche'] * self::UNITES_PAR_CENTIMETRE);
            $colonne = 0;
            while ($colonne < count($colonnes) - 1 && $position >= $colonnes[$colonne]) {
                $position -= $colonnes[$colonne++];
            }

            $archive->addFromString("xl/media/image{$feuille}-{$rang}.{$extension}", $image['contenu']);
            $relations .= '<Relationship Id="rId'.$rang.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/image'.$feuille.'-'.$rang.'.'.$extension.'"/>';
            $dessins .= '<xdr:oneCellAnchor><xdr:from><xdr:col>'.$colonne.'</xdr:col><xdr:colOff>'.$position.'</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>60000</xdr:rowOff></xdr:from>'
                .'<xdr:ext cx="'.$largeur.'" cy="'.$hauteur.'"/>'
                .'<xdr:pic><xdr:nvPicPr><xdr:cNvPr id="'.($rang + 1).'" name="Image '.$rang.'"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr>'
                .'<xdr:blipFill><a:blip r:embed="rId'.$rang.'"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
                .'<xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$largeur.'" cy="'.$hauteur.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:oneCellAnchor>';
        }

        $declaration = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $paquet = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $archive->addFromString("xl/drawings/drawing{$feuille}.xml", $declaration
            .'<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'.$dessins.'</xdr:wsDr>');
        $archive->addFromString("xl/drawings/_rels/drawing{$feuille}.xml.rels", $declaration.'<Relationships xmlns="'.$paquet.'">'.$relations.'</Relationships>');
        $archive->addFromString("xl/worksheets/_rels/sheet{$feuille}.xml.rels", $declaration.'<Relationships xmlns="'.$paquet.'"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing'.$feuille.'.xml"/></Relationships>');

        return '<Override PartName="/xl/drawings/drawing'.$feuille.'.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>';
    }

    private static function celluleDocument(int $index, int $numero, mixed $valeur, string $style): string
    {
        $debut = '<c r="'.self::colonne($index + 1).$numero.'" s="'.self::styleDocument($style).'"';

        return $debut.match (true) {
            $valeur === null, $valeur === '' => '/>',
            is_int($valeur) => '><v>'.$valeur.'</v></c>',
            default => ' t="inlineStr"><is><t xml:space="preserve">'.self::texte((string) $valeur).'</t></is></c>',
        };
    }

    private static function styleDocument(string $nom): int
    {
        return 4 + (int) array_search($nom, array_keys(self::STYLES_DOCUMENT), true);
    }

    /** Ligne dont la hauteur est écrite : tous les tableurs ne la calculent pas à l'ouverture. */
    private static function ligneHaute(int $numero, int $hauteur, string $cellules): string
    {
        return '<row r="'.$numero.'" ht="'.$hauteur.'" customHeight="1">'.$cellules.'</row>';
    }

    /** Nombre de lignes qu'occupe un texte dans une colonne de cette largeur */
    private static function lignesDeTexte(string $texte, int $largeur): int
    {
        return count(explode("\n", wordwrap(Str::ascii($texte), max($largeur, 1), "\n", true)));
    }

    /**
     * @param  array<int, int>  $largeurs
     */
    private static function colonnes(array $largeurs): string
    {
        return collect($largeurs)->map(fn (int $largeur, int $index): string => sprintf('<col min="%1$d" max="%1$d" width="%2$d" customWidth="1"/>', $index + 1, $largeur))->implode('');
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
