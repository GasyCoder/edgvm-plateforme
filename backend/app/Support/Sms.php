<?php

namespace App\Support;

use App\Models\Reglage;

/**
 * État du canal SMS et envois automatiques choisis par l'École (Paramètres > SMS), tous éteints au départ : ils sont payants.
 */
final class Sms
{
    public const AUTOMATIQUES = [
        'convocation' => ['libelle' => 'Convocation ou programme d\'une séance', 'aide' => 'Au doctorant ou au candidat : date, heure et lieu de son passage.'],
        'rappel_paiement' => ['libelle' => 'Rappel de paiement', 'aide' => 'Au doctorant en retard, au plus une fois par semaine. Sans montant.'],
        'document_pret' => ['libelle' => 'Document prêt', 'aide' => 'Au doctorant qui a demandé un document : délivré, ou à retirer à la scolarité.'],
    ];

    public static function configure(): bool
    {
        return config('services.sms.pilote') === 'mapi' && filled(config('services.sms.cle'));
    }

    /** En local, le pilote « log » simule les envois : la fonction reste utilisable. En production, il faut la clé. */
    public static function simulation(): bool
    {
        return config('services.sms.pilote') !== 'mapi' && ! app()->isProduction();
    }

    public static function disponible(): bool
    {
        return self::configure() || self::simulation();
    }

    public static function automatique(string $cle): bool
    {
        return self::disponible() && Reglage::valeur("sms.auto.{$cle}", '0') === '1';
    }
}
