<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Texte d'un SMS. Un SMS porte 160 caractères de l'alphabet des téléphones (GSM) ; un seul caractère hors de cet
 * alphabet (ê, ç, ’) le ramène à 70, donc plus cher : ces caractères sont remplacés par le plus proche.
 * Les mêmes règles sont dans « utils/sms.ts » pour le compteur de l'interface.
 */
final class TexteSms
{
    /** Longueur d'un message, au plus : trois SMS */
    public const LONGUEUR_MAX = 459;

    private const GSM = '@£$¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà'."\n\r";

    /** Comptent double */
    private const GSM_ETENDU = '^{}\\[~]|€';

    /** Texte prêt à partir : signé « EDGVM : » s'il ne nomme pas déjà l'École, caractères coûteux remplacés. */
    public static function preparer(string $texte): string
    {
        $texte = trim((string) preg_replace('/[^\S\n]+/u', ' ', str_replace(['’', '‘', '“', '”', '«', '»', '…', '–', '—', "\u{00A0}", "\u{202F}"], ["'", "'", '"', '"', '"', '"', '...', '-', '-', ' ', ' '], $texte)));
        $signature = ReglagesApplication::texte('app.nom');

        if ($signature !== '' && ! str_contains(mb_strtolower($texte), mb_strtolower($signature))) {
            $texte = "{$signature} : {$texte}";
        }

        return collect(mb_str_split($texte))->map(fn (string $c): string => self::estGsm($c) ? $c : Str::ascii($c))->implode('');
    }

    /** Nombre de SMS facturés pour ce texte, déjà préparé. */
    public static function nombre(string $texte): int
    {
        $caracteres = mb_str_split($texte);
        $longueur = count($caracteres) + count(array_filter($caracteres, fn (string $c): bool => mb_strpos(self::GSM_ETENDU, $c) !== false));

        return match (true) {
            $longueur === 0 => 0,
            $longueur <= 160 => 1,
            default => (int) ceil($longueur / 153),
        };
    }

    private static function estGsm(string $c): bool
    {
        return mb_strpos(self::GSM, $c) !== false || mb_strpos(self::GSM_ETENDU, $c) !== false;
    }
}
