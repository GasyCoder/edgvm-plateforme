<?php

namespace App\Support;

/**
 * Numéros de téléphone au format international E.164 (+261...), utilisés par les SMS et WhatsApp.
 */
class Telephone
{
    /**
     * « 034 12 345 67 », « 261341234567 » ou « +261 34 12 345 67 » deviennent « +261341234567 ».
     * Renvoie null pour une valeur vide ; la valeur nettoyée telle quelle si elle n'est pas reconnue.
     */
    public static function normaliser(?string $numero): ?string
    {
        if (blank($numero)) {
            return null;
        }

        $chiffres = preg_replace('/\D+/', '', $numero);

        if (str_starts_with(trim($numero), '+')) {
            return '+'.$chiffres;
        }

        if (str_starts_with($chiffres, '00')) {
            return '+'.substr($chiffres, 2);
        }

        if (str_starts_with($chiffres, '261')) {
            return '+'.$chiffres;
        }

        if (str_starts_with($chiffres, '0') && strlen($chiffres) === 10) {
            return '+261'.substr($chiffres, 1);
        }

        return $chiffres;
    }

    /**
     * Mobile malgache au format E.164, le seul joignable par SMS ; null sinon.
     */
    public static function mobile(?string $numero): ?string
    {
        $numero = self::normaliser($numero);

        return $numero !== null && preg_match('/^\+2613\d{8}$/', $numero) === 1 ? $numero : null;
    }

    /** « +261341234567 » devient « 0341234567 », la forme attendue par mAPI. */
    public static function mobileLocal(?string $numero): ?string
    {
        $mobile = self::mobile($numero);

        return $mobile === null ? null : '0'.substr($mobile, 4);
    }

    /** « +261341234567 » devient « 034 12 345 67 » sur une liste ; un autre numéro reste tel quel. */
    public static function lisible(?string $numero): ?string
    {
        $local = self::mobileLocal($numero);

        return $local === null ? $numero : preg_replace('/^(\d{3})(\d{2})(\d{3})(\d{2})$/', '$1 $2 $3 $4', $local);
    }

    public const FORMAT = '/^\+[1-9]\d{7,14}$/';
}
