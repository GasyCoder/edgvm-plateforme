<?php

namespace App\Support;

use App\Models\Reglage;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Verrou de l'envoi des résultats d'évaluation aux doctorants (« Notifier », « Renvoyer ») : posé par la scolarité
 * tant que les évaluations sont en cours de saisie, pour qu'aucun résultat ne parte avant la fin (demandé par l'utilisateur).
 */
class EnvoiResultats
{
    public const CLE = 'evaluations.envoi_bloque';

    public const MESSAGE = 'Envoi des résultats bloqué : les évaluations sont en cours. Autorisez l\'envoi dans Évaluations avant de notifier.';

    public static function estBloque(): bool
    {
        return Reglage::valeur(self::CLE) === '1';
    }

    /**
     * @return array{bloque: bool, le: ?string, par: ?string}
     */
    public static function etat(): array
    {
        $bloque = self::estBloque();

        return [
            'bloque' => $bloque,
            'le' => $bloque ? Reglage::valeur(self::CLE.'_le') : null,
            'par' => $bloque ? Reglage::valeur(self::CLE.'_par') : null,
        ];
    }

    public static function regler(bool $bloque, User $par): void
    {
        Reglage::definir(self::CLE, $bloque ? '1' : '0');
        Reglage::definir(self::CLE.'_le', $bloque ? CarbonImmutable::now()->toIso8601String() : null);
        Reglage::definir(self::CLE.'_par', $bloque ? $par->name : null);
        JournalSecurite::noter($bloque ? 'evaluations.envoi_bloque' : 'evaluations.envoi_autorise', ['compte' => $par->id]);
    }
}
