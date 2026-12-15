<?php

namespace App\Support;

/**
 * Compte bancaire où les doctorants versent leurs frais (Paramètres > Application). Le numéro n'est jamais écrit dans le code,
 * ni donné sans connexion : seulement au doctorant, dans « Mes paiements », et à l'administration.
 */
final class CompteVersement
{
    /**
     * @return ?array{banque: string, titulaire: string, numero: string} null tant que l'École n'a pas saisi de numéro
     */
    public static function donnees(): ?array
    {
        $numero = self::chiffres(ReglagesApplication::texte('paiement.compte'));

        return $numero === '' ? null : [
            'banque' => ReglagesApplication::texte('paiement.banque'),
            'titulaire' => ReglagesApplication::texte('paiement.titulaire'),
            'numero' => self::afficher($numero),
        ];
    }

    /** « 00005 00018 37216... » : banque, agence, compte et clé séparés, comme sur un chèque. */
    public static function afficher(string $numero): string
    {
        return trim((string) preg_replace('/^(\d{5})(\d{5})(\d{11})(\d{2})$/', '$1 $2 $3 $4', self::chiffres($numero)));
    }

    /** 23 chiffres dont la clé correspond : une faute de frappe enverrait l'argent ailleurs. */
    public static function valide(string $numero): bool
    {
        if (preg_match('/^(\d{5})(\d{5})(\d{11})(\d{2})$/D', self::chiffres($numero), $m) !== 1 || (int) $m[3] === 0) {
            return false;
        }

        return 97 - ((89 * (int) $m[1] + 15 * (int) $m[2] + 3 * (int) $m[3]) % 97) === (int) $m[4];
    }

    public static function chiffres(string $numero): string
    {
        return (string) preg_replace('/[\s.\-]+/u', '', $numero);
    }
}
