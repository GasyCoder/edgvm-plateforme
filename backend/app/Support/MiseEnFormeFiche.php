<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Mise en page d'une fiche (fiche d'évaluation...) dans le PDF : les lignes « Libellé : valeur » deviennent un tableau
 * à deux colonnes, les lignes sans valeur sont masquées, et un libellé en gras seul (« Examinateurs : ») devient
 * un intertitre. Le texte de l'acte n'est pas modifié : seule sa présentation change.
 */
class MiseEnFormeFiche
{
    /** Longueur maximale d'un libellé, pour ne pas prendre une phrase contenant « : » pour un champ */
    private const LIBELLE_MAX = 80;

    /**
     * Une fiche écrite comme le modèle de l'École (encadrants et examinateurs en listes à puces) garde ses paragraphes :
     * le tableau ne sert qu'aux fiches d'avant, écrites ligne à ligne.
     */
    public static function suitLeModele(string $html): bool
    {
        return stripos($html, '<li') !== false;
    }

    public static function tableau(string $html): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $erreurs = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($erreurs);

        $racine = $dom->getElementsByTagName('div')->item(0);
        if ($racine === null) {
            return $html;
        }

        $sortie = '';
        $lignes = [];
        foreach (iterator_to_array($racine->childNodes) as $noeud) {
            $ligne = self::ligne($dom, $noeud);

            if ($ligne !== null) {
                if ($ligne !== '') {
                    $lignes[] = $ligne;
                }

                continue;
            }

            $sortie .= self::fermer($lignes).$dom->saveHTML($noeud);
        }

        return $sortie.self::fermer($lignes);
    }

    /**
     * Ligne de tableau d'un paragraphe « Libellé : valeur » ; '' pour un champ vide (masqué) ; null si ce n'est pas un champ.
     */
    private static function ligne(DOMDocument $dom, DOMNode $noeud): ?string
    {
        if (! $noeud instanceof DOMElement || $noeud->tagName !== 'p' || $noeud->getAttribute('style') !== '') {
            return null;
        }

        $interieur = '';
        foreach ($noeud->childNodes as $enfant) {
            $interieur .= $dom->saveHTML($enfant);
        }
        $interieur = trim($interieur);
        $libelleSeul = '/^([^:]{1,'.self::LIBELLE_MAX.'}?)\s*:\s*$/u';

        if (preg_match($libelleSeul, trim($noeud->textContent), $m) === 1) {
            return str_starts_with($interieur, '<strong>') ? '<tr class="section"><th colspan="2">'.e(trim($m[1])).'</th></tr>' : '';
        }

        if (preg_match('/^([^<:]{1,'.self::LIBELLE_MAX.'}?)\s*:\s*(.+)$/su', $interieur, $m) === 1) {
            return '<tr><th>'.trim($m[1]).'</th><td>'.trim($m[2]).'</td></tr>';
        }

        return null;
    }

    /**
     * @param  array<int, string>  $lignes  vidé après usage
     */
    private static function fermer(array &$lignes): string
    {
        if ($lignes === []) {
            return '';
        }

        $tableau = '<table class="champs">'.implode('', $lignes).'</table>';
        $lignes = [];

        return $tableau;
    }
}
