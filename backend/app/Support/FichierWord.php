<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Document Word (.docx) A4 écrit sans dépendance : des sections (une par page) de texte en Times New Roman, un en-tête commun
 * et un pied de page propre à chacune (QR code),
 * que la scolarité peut reprendre dans Word ou LibreOffice.
 */
class FichierWord
{
    public const TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    /** Unités de dessin (EMU) par centimètre */
    private const UNITES_PAR_CENTIMETRE = 360_000;

    private const ESPACES = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
        .' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
        .' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"'
        .' xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006" xmlns:w14="http://schemas.microsoft.com/office/word/2010/wordml" mc:Ignorable="w14"';

    /** Largeur et hauteur d'une feuille A4, en centimètres */
    private const FEUILLE = [21.0, 29.7];

    private const DECLARATION = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    /**
     * Écrit le document dans un fichier temporaire et renvoie son chemin.
     *
     * @param  array<int, array{corps: string, pied: string, images: array<int, array{extension: string, contenu: string}>, sans_entete?: bool, paysage?: bool, marges?: array{haut: float, bas: float, cotes: float}}>  $sections  corps et pied : paragraphes (voir paragraphe()) ; images du pied ; marges en centimètres
     * @param  string  $entete  contenu de l'en-tête ; ses images sont citées par leur rang : rId1, rId2...
     * @param  array<int, array{extension: string, contenu: string}>  $images
     */
    public static function ecrire(array $sections, string $entete, array $images, string $titre): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'docx');
        $archive = new ZipArchive;

        if ($chemin === false || $archive->open($chemin, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de préparer le document Word.');
        }

        $relations = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $types = 'application/vnd.openxmlformats-officedocument.wordprocessingml';

        $archive->addFromString('[Content_Types].xml', self::DECLARATION.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .'<Default Extension="png" ContentType="image/png"/><Default Extension="jpeg" ContentType="image/jpeg"/>'
            .'<Override PartName="/word/document.xml" ContentType="'.$types.'.document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="'.$types.'.styles+xml"/>'
            .'<Override PartName="/word/numbering.xml" ContentType="'.$types.'.numbering+xml"/>'
            .'<Override PartName="/word/header1.xml" ContentType="'.$types.'.header+xml"/><Override PartName="/word/header2.xml" ContentType="'.$types.'.header+xml"/>'
            .implode('', array_map(fn (int $rang): string => '<Override PartName="/word/footer'.($rang + 1).'.xml" ContentType="'.$types.'.footer+xml"/>', array_keys($sections)))
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>');
        $archive->addFromString('_rels/.rels', self::relations([
            [$relations.'/officeDocument', 'word/document.xml'],
            ['http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties', 'docProps/core.xml'],
        ]));
        $archive->addFromString('docProps/core.xml', self::DECLARATION.'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/">'
            .'<dc:title>'.self::texte($titre).'</dc:title><dc:creator>'.self::texte(ReglagesApplication::texte('ecole.nom')).'</dc:creator></cp:coreProperties>');
        $archive->addFromString('word/_rels/document.xml.rels', self::relations([
            [$relations.'/styles', 'styles.xml'], [$relations.'/header', 'header1.xml'],
            ...array_map(fn (int $rang): array => [$relations.'/footer', 'footer'.($rang + 1).'.xml'], array_keys($sections)),
            [$relations.'/numbering', 'numbering.xml'], [$relations.'/header', 'header2.xml'],
        ]));
        /* Une seule liste à puces (numId 1), comme celle de Word : un retour à la ligne dans Word continue la liste */
        $archive->addFromString('word/numbering.xml', self::DECLARATION.'<w:numbering '.self::ESPACES.'><w:abstractNum w:abstractNumId="0"><w:multiLevelType w:val="singleLevel"/>'
            .'<w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="bullet"/><w:lvlText w:val="•"/><w:lvlJc w:val="left"/><w:pPr><w:ind w:left="720" w:hanging="360"/></w:pPr>'
            .'<w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/></w:rPr></w:lvl></w:abstractNum>'
            .'<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num></w:numbering>');
        $archive->addFromString('word/styles.xml', self::DECLARATION.'<w:styles '.self::ESPACES.'><w:docDefaults>'
            .'<w:rPrDefault><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:eastAsia="Times New Roman" w:cs="Times New Roman"/><w:sz w:val="24"/><w:szCs w:val="24"/><w:lang w:val="fr-FR"/></w:rPr></w:rPrDefault>'
            .'<w:pPrDefault><w:pPr><w:spacing w:before="0" w:after="0"/></w:pPr></w:pPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style></w:styles>');
        $archive->addFromString('word/document.xml', self::DECLARATION.'<w:document '.self::ESPACES.'><w:body>'.self::sections($sections).'</w:body></w:document>');
        $archive->addFromString('word/header1.xml', self::DECLARATION.'<w:hdr '.self::ESPACES.'>'.$entete.'</w:hdr>');
        /* En-tête vide des sections « sans_entete » : sans lui, Word reprendrait celui de la section d'avant */
        $archive->addFromString('word/header2.xml', self::DECLARATION.'<w:hdr '.self::ESPACES.'>'.self::paragraphe('').'</w:hdr>');

        $joindre = function (string $partie, array $images) use ($archive, $relations): void {
            $liens = [];
            foreach (array_values($images) as $index => $image) {
                $nom = "media/{$partie}-".($index + 1).'.'.$image['extension'];
                $archive->addFromString('word/'.$nom, $image['contenu']);
                $liens[] = [$relations.'/image', $nom];
            }
            $archive->addFromString("word/_rels/{$partie}.xml.rels", self::relations($liens));
        };
        $joindre('header1', $images);
        foreach ($sections as $rang => $section) {
            $partie = 'footer'.($rang + 1);
            $archive->addFromString("word/{$partie}.xml", self::DECLARATION.'<w:ftr '.self::ESPACES.'>'.$section['pied'].'</w:ftr>');
            $joindre($partie, $section['images']);
        }
        $archive->close();

        return $chemin;
    }

    /**
     * Corps du document : chaque section porte ses réglages de page, sauf la dernière, dont les réglages ferment le document.
     *
     * @param  array<int, array{corps: string, pied: string, images: array<int, array{extension: string, contenu: string}>, sans_entete?: bool, paysage?: bool, marges?: array{haut: float, bas: float, cotes: float}}>  $sections
     */
    private static function sections(array $sections): string
    {
        $corps = '';
        foreach ($sections as $rang => $section) {
            /* rId1 : styles ; rId2 : en-tête ; puis un pied par section, la liste à puces et l'en-tête vide */
            $entete = ($section['sans_entete'] ?? false) ? count($sections) + 4 : 2;
            $reglages = '<w:sectPr><w:headerReference w:type="default" r:id="rId'.$entete.'"/><w:footerReference w:type="default" r:id="rId'.($rang + 3).'"/>'
                .self::miseEnPage($section['paysage'] ?? false, $section['marges'] ?? null).'</w:sectPr>';
            $corps .= $section['corps'].($rang === array_key_last($sections)
                ? $reglages
                : '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/>'.$reglages.'</w:pPr></w:p>');
        }

        return $corps;
    }

    /**
     * @param  array{haut: float, bas: float, cotes: float}|null  $marges
     */
    private static function miseEnPage(bool $paysage, ?array $marges): string
    {
        [$largeur, $hauteur] = $paysage ? array_reverse(self::FEUILLE) : self::FEUILLE;
        $cotes = $marges === null ? 1247 : self::twips($marges['cotes']);

        return '<w:pgSz w:w="'.self::twips($largeur).'" w:h="'.self::twips($hauteur).'"'.($paysage ? ' w:orient="landscape"' : '').'/>'
            .'<w:pgMar w:top="'.($marges === null ? 1134 : self::twips($marges['haut'])).'" w:right="'.$cotes.'" w:bottom="'.($marges === null ? 1871 : self::twips($marges['bas'])).'" w:left="'.$cotes.'"'
            .' w:header="'.($marges === null ? 567 : 340).'" w:footer="'.($marges === null ? 454 : 284).'" w:gutter="0"/>';
    }

    /**
     * Envoie un document déjà écrit, puis efface le fichier temporaire.
     */
    public static function envoyer(string $chemin, string $nomFichier): StreamedResponse
    {
        return response()->streamDownload(function () use ($chemin): void {
            readfile($chemin);
            @unlink($chemin);
        }, $nomFichier, ['Content-Type' => self::TYPE, 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Un paragraphe. Espaces en points, retrait à gauche, ou marges des deux côtés, en centimètres ; puce : paragraphe de la liste à puces ;
     * fond : couleur derrière la ligne ; points : arrêts de tabulation (centimètres) précédés de pointillés, pour écrire à la main.
     *
     * @param  string  $contenu  morceaux de texte (voir morceau()) ou image
     * @param  array{fond?: string, points?: array<int, float>, alignement?: 'left'|'center'|'right'|'both', avant?: float, apres?: float, interligne?: float, retrait?: float, suspendu?: float, marges?: float, solidaire?: bool, puce?: bool}  $options
     */
    public static function paragraphe(string $contenu, array $options = []): string
    {
        return '<w:p><w:pPr>'
            .(($options['solidaire'] ?? false) ? '<w:keepNext/>' : '')
            .(($options['puce'] ?? false) ? '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr>' : '')
            .(isset($options['fond']) ? '<w:shd w:val="clear" w:color="auto" w:fill="'.$options['fond'].'"/>' : '')
            .(($options['points'] ?? []) === [] ? '' : '<w:tabs>'.implode('', array_map(fn (float $cm): string => '<w:tab w:val="left" w:leader="dot" w:pos="'.self::twips($cm).'"/>', $options['points'])).'</w:tabs>')
            .'<w:spacing w:before="'.(int) round(($options['avant'] ?? 0) * 20).'" w:after="'.(int) round(($options['apres'] ?? 0) * 20).'" w:line="'.(int) round(($options['interligne'] ?? 1) * 240).'" w:lineRule="auto"/>'
            .(isset($options['retrait']) ? '<w:ind w:left="'.(int) round($options['retrait'] * 567).'"'.(isset($options['suspendu']) ? ' w:hanging="'.(int) round($options['suspendu'] * 567).'"' : '').'/>' : '')
            .(isset($options['marges']) ? '<w:ind w:left="'.(int) round($options['marges'] * 567).'" w:right="'.(int) round($options['marges'] * 567).'"/>' : '')
            .'<w:jc w:val="'.($options['alignement'] ?? 'left').'"/></w:pPr>'.$contenu.'</w:p>';
    }

    /** Tabulation : avec un retrait suspendu, le texte suivant part du bord du retrait. */
    public static function tabulation(): string
    {
        return '<w:r><w:tab/></w:r>';
    }

    /**
     * Un morceau de texte d'une même mise en forme ; les retours à la ligne sont gardés.
     *
     * @param  array{gras?: bool, italique?: bool, souligne?: bool, indice?: bool, taille?: float, police?: string, couleur?: string}  $options
     */
    public static function morceau(string $texte, array $options = []): string
    {
        $style = (isset($options['police']) ? '<w:rFonts w:ascii="'.$options['police'].'" w:hAnsi="'.$options['police'].'" w:cs="'.$options['police'].'"/>' : '')
            .(($options['gras'] ?? false) ? '<w:b/>' : '')
            .(($options['italique'] ?? false) ? '<w:i/>' : '')
            .(isset($options['couleur']) ? '<w:color w:val="'.$options['couleur'].'"/>' : '')
            .(isset($options['taille']) ? '<w:sz w:val="'.(int) round($options['taille'] * 2).'"/>' : '')
            .(($options['souligne'] ?? false) ? '<w:u w:val="single"/>' : '')
            .(($options['indice'] ?? false) ? '<w:vertAlign w:val="subscript"/>' : '');
        $lignes = preg_split('/\R/u', $texte) ?: [$texte];

        return '<w:r><w:rPr>'.$style.'</w:rPr>'
            .implode('<w:br/>', array_map(fn (string $ligne): string => '<w:t xml:space="preserve">'.self::texte($ligne).'</w:t>', $lignes)).'</w:r>';
    }

    /**
     * Texte avec des cases à cocher : « ☐ » et « ☒ » deviennent des cases que l'on coche d'un clic dans Word.
     *
     * @param  array{gras?: bool, italique?: bool, taille?: float, police?: string, couleur?: string}  $options
     */
    public static function morceauAvecCases(string $texte, array $options = []): string
    {
        return implode('', array_map(
            fn (string $partie): string => in_array($partie, ['☐', '☒'], true) ? self::caseACocher($partie === '☒', $options['taille'] ?? 10) : self::morceau($partie, $options),
            preg_split('/([☐☒])/u', $texte, flags: PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [],
        ));
    }

    private static function caseACocher(bool $cochee, float $taille): string
    {
        return '<w:sdt><w:sdtPr><w14:checkbox><w14:checked w14:val="'.($cochee ? 1 : 0).'"/><w14:checkedState w14:val="2612" w14:font="MS Gothic"/><w14:uncheckedState w14:val="2610" w14:font="MS Gothic"/></w14:checkbox></w:sdtPr>'
            .'<w:sdtContent><w:r><w:rPr><w:rFonts w:ascii="MS Gothic" w:hAnsi="MS Gothic" w:eastAsia="MS Gothic" w:hint="eastAsia"/><w:sz w:val="'.(int) round($taille * 2).'"/></w:rPr><w:t>'.($cochee ? '☒' : '☐').'</w:t></w:r></w:sdtContent></w:sdt>'
            .self::morceau(' ', ['taille' => $taille]);
    }

    /**
     * Une ligne de formulaire : chaque libellé est suivi de sa valeur en gras ou, sans valeur, de pointillés jusqu'à « fin »
     * (centimètres depuis la marge).
     *
     * @param  array<int, array{0: string, 1: string, 2: float}>  $champs  libellé (avec ses cases), valeur, fin
     * @param  array{taille?: float, police?: string, couleur?: string}  $style
     * @param  array{avant?: float, apres?: float, interligne?: float}  $options
     */
    public static function champs(array $champs, array $style = [], array $options = []): string
    {
        $contenu = '';
        foreach ($champs as $rang => [$libelle, $valeur]) {
            $contenu .= self::morceauAvecCases(($rang > 0 ? '   ' : '').$libelle.' ', $style).($valeur === '' ? self::tabulation() : self::morceau($valeur, [...$style, 'gras' => true]));
        }

        return self::paragraphe($contenu, [...$options, 'points' => array_column(array_filter($champs, fn (array $champ): bool => $champ[1] === ''), 2)]);
    }

    /**
     * Lien ouvert d'un clic.
     */
    public static function lien(string $adresse, string $contenu): string
    {
        return '<w:fldSimple w:instr="'.self::texte(' HYPERLINK "'.str_replace('"', '%22', $adresse).'" ').'">'.$contenu.'</w:fldSimple>';
    }

    /**
     * Une ligne de tableau sans bordure, sauf un filet dessous (en-tête) ou dessus (pied) ; largeurs des colonnes en centimètres.
     *
     * @param  array<int, array{largeur: float, contenu: string}>  $cellules
     */
    public static function bandeau(array $cellules, bool $pied = false): string
    {
        $largeur = fn (float $cm): int => (int) round($cm * 567);
        $total = $largeur(array_sum(array_column($cellules, 'largeur')));

        return '<w:tbl><w:tblPr><w:tblW w:w="'.$total.'" w:type="dxa"/><w:jc w:val="center"/><w:tblBorders>'.($pied ? '<w:top w:val="single" w:sz="4" w:space="0" w:color="999999"/>' : '<w:bottom w:val="single" w:sz="18" w:space="0" w:color="1B1B1B"/>').'</w:tblBorders><w:tblLayout w:type="fixed"/>'
            .'<w:tblCellMar><w:left w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            .'<w:tblGrid>'.implode('', array_map(fn (array $c): string => '<w:gridCol w:w="'.$largeur($c['largeur']).'"/>', $cellules)).'</w:tblGrid><w:tr>'
            .implode('', array_map(fn (array $c): string => '<w:tc><w:tcPr><w:tcW w:w="'.$largeur($c['largeur']).'" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>'.$c['contenu'].'</w:tc>', $cellules))
            .'</w:tr></w:tbl>';
    }

    /**
     * Tableau à filets, sur toute sa largeur (centimètres) : une ligne d'en-tête grisée, répétée en haut de chaque page, puis les lignes,
     * d'une hauteur minimale (centimètres) pour y écrire ou signer. Une ligne ne se coupe pas d'une page à l'autre ;
     * une cellule « solidaire » reste sur la même page que ce qui suit le tableau (la signature après le total).
     *
     * @param  array<int, float>  $largeurs
     * @param  array<int, array{texte: string, gras?: bool, alignement?: 'left'|'center'|'right', colonnes?: int, solidaire?: bool}>  $entete
     * @param  array<int, array<int, array{texte: string, gras?: bool, alignement?: 'left'|'center'|'right', colonnes?: int, solidaire?: bool}>>  $lignes
     */
    public static function tableau(array $largeurs, array $entete, array $lignes, float $hauteur = 0.9, float $taille = 11): string
    {
        $cellule = fn (array $c, bool $enTete): array => [
            'contenu' => self::paragraphe(self::morceau($c['texte'], ['gras' => $enTete || ($c['gras'] ?? false), 'taille' => $taille]), ['alignement' => $c['alignement'] ?? ($enTete ? 'center' : 'left'), 'solidaire' => $c['solidaire'] ?? false]),
            'colonnes' => $c['colonnes'] ?? 1,
            ...($enTete ? ['fond' => 'E7E9EE'] : []),
        ];

        return self::grille($largeurs, [
            ['cellules' => array_map(fn (array $c): array => $cellule($c, true), $entete), 'hauteur' => 0.75, 'entete' => true],
            ...array_map(fn (array $cellules): array => ['cellules' => array_map(fn (array $c): array => $cellule($c, false), $cellules), 'hauteur' => $hauteur], $lignes),
        ]);
    }

    /**
     * Tableau à filets dont chaque cellule contient des paragraphes ; largeurs et hauteurs minimales en centimètres.
     * Une ligne « entete » est répétée en haut de chaque page ; « fusion » réunit une cellule (restart) avec celle de dessous (continue).
     *
     * @param  array<int, float>  $largeurs
     * @param  array<int, array{cellules: array<int, array{contenu: string, colonnes?: int, fond?: string, haut?: bool, fusion?: 'restart'|'continue'}>, hauteur?: float, entete?: bool}>  $lignes
     * @param  string  $filets  couleur des filets
     * @param  float  $marge  entre un filet et le texte, à gauche et à droite
     */
    public static function grille(array $largeurs, array $lignes, string $filets = '000000', float $marge = 0.18): string
    {
        $xml = '<w:tbl><w:tblPr><w:tblW w:w="'.self::twips(array_sum($largeurs)).'" w:type="dxa"/><w:jc w:val="center"/><w:tblBorders>'
            .implode('', array_map(fn (string $cote): string => '<w:'.$cote.' w:val="single" w:sz="6" w:space="0" w:color="'.$filets.'"/>', ['top', 'left', 'bottom', 'right', 'insideH', 'insideV'])).'</w:tblBorders><w:tblLayout w:type="fixed"/>'
            .'<w:tblCellMar><w:left w:w="'.self::twips($marge).'" w:type="dxa"/><w:right w:w="'.self::twips($marge).'" w:type="dxa"/></w:tblCellMar></w:tblPr>'
            .'<w:tblGrid>'.implode('', array_map(fn (float $cm): string => '<w:gridCol w:w="'.self::twips($cm).'"/>', $largeurs)).'</w:tblGrid>';

        foreach ($lignes as $ligne) {
            $xml .= '<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val="'.self::twips($ligne['hauteur'] ?? 0.6).'" w:hRule="atLeast"/>'.(($ligne['entete'] ?? false) ? '<w:tblHeader/>' : '').'</w:trPr>';
            $colonne = 0;
            foreach ($ligne['cellules'] as $cellule) {
                $fusion = max(1, $cellule['colonnes'] ?? 1);
                $xml .= '<w:tc><w:tcPr><w:tcW w:w="'.self::twips(array_sum(array_slice($largeurs, $colonne, $fusion))).'" w:type="dxa"/>'.($fusion > 1 ? '<w:gridSpan w:val="'.$fusion.'"/>' : '')
                    .(isset($cellule['fusion']) ? '<w:vMerge w:val="'.$cellule['fusion'].'"/>' : '')
                    .(isset($cellule['fond']) ? '<w:shd w:val="clear" w:color="auto" w:fill="'.$cellule['fond'].'"/>' : '').'<w:vAlign w:val="'.(($cellule['haut'] ?? false) ? 'top' : 'center').'"/></w:tcPr>'
                    .$cellule['contenu'].'</w:tc>';
                $colonne += $fusion;
            }
            $xml .= '</w:tr>';
        }

        return $xml.'</w:tbl>';
    }

    private static function twips(float $centimetres): int
    {
        return (int) round($centimetres * 567);
    }

    /**
     * Image dans le texte, à la hauteur voulue (centimètres), proportions gardées.
     *
     * @param  array{extension: string, contenu: string}  $image
     */
    public static function dessin(array $image, int $rang, float $hauteur): string
    {
        [$largeurPx, $hauteurPx] = getimagesizefromstring($image['contenu']) ?: [1, 1];
        $cy = (int) round($hauteur * self::UNITES_PAR_CENTIMETRE);
        $cx = (int) round($cy * $largeurPx / max($hauteurPx, 1));

        return '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="'.$cx.'" cy="'.$cy.'"/><wp:docPr id="'.$rang.'" name="Logo '.$rang.'"/>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic>'
            .'<pic:nvPicPr><pic:cNvPr id="'.$rang.'" name="Logo '.$rang.'"/><pic:cNvPicPr/></pic:nvPicPr>'
            .'<pic:blipFill><a:blip r:embed="rId'.$rang.'"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            .'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            .'</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';
    }

    /**
     * Image lisible par Word (PNG ou JPEG) à partir d'un « data URI » ; un autre format est converti en PNG.
     *
     * @return array{extension: string, contenu: string}|null
     */
    public static function image(?string $dataUri): ?array
    {
        if ($dataUri === null || preg_match('#^data:([^;]+);base64,(.+)$#s', $dataUri, $m) !== 1) {
            return null;
        }
        $contenu = (string) base64_decode($m[2], true);
        $extension = match ($m[1]) {
            'image/png' => 'png',
            'image/jpeg' => 'jpeg',
            default => null,
        };

        if ($extension !== null) {
            return ['extension' => $extension, 'contenu' => $contenu];
        }

        $image = @imagecreatefromstring($contenu);
        if ($image === false) {
            return null;
        }
        imagesavealpha($image, true);
        ob_start();
        imagepng($image);

        return ['extension' => 'png', 'contenu' => (string) ob_get_clean()];
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $liens  type et cible
     */
    private static function relations(array $liens): string
    {
        $lignes = array_map(fn (int $i, array $lien): string => '<Relationship Id="rId'.($i + 1).'" Type="'.$lien[0].'" Target="'.$lien[1].'"/>', array_keys($liens), $liens);

        return self::DECLARATION.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.implode('', $lignes).'</Relationships>';
    }

    /** Texte échappé, sans les caractères de contrôle interdits en XML */
    private static function texte(string $texte): string
    {
        return htmlspecialchars((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $texte), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
