<?php

namespace App\Support;

use Closure;
use Throwable;

/**
 * Rythme commun de tous les e-mails envoyés par la boîte de l'École. Sa messagerie accepte 180 e-mails par heure pour le domaine,
 * site vitrine compris : au-delà elle les accepte puis les jette sans erreur, et une rafale fait suspendre la boîte.
 * Un e-mail toutes les 30 secondes (120 par heure) laisse de la place aux codes d'accès et aux messages de contact.
 *
 * L'état est dans un fichier (`mail.rythme_fichier`), le même pour la plateforme et le site, qui ont la même boîte :
 *  - `plan` : première place libre pour un e-mail mis en file ;
 *  - `libre` : moment à partir duquel un e-mail en nombre peut partir, vérifié à l'envoi (un retard accumulé ne part pas en rafale) ;
 *  - `suspendu` : fin de la pause après un refus du compte d'envoi.
 */
class RythmeEnvoi
{
    public const INTERVALLE_SECONDES = 30;

    /** Pause de tous les envois quand la messagerie refuse le compte : insister prolonge la suspension */
    public const PAUSE_SECONDES = 900;

    /**
     * Délai en secondes avant la prochaine place libre, et la réserve.
     */
    public static function prochain(): int
    {
        return self::modifier(function (array &$etat, int $maintenant): int {
            $place = max($maintenant, $etat['plan']);
            $etat['plan'] = $place + self::INTERVALLE_SECONDES;

            return $place - $maintenant;
        });
    }

    /**
     * Secondes avant que tous les e-mails déjà programmés soient partis.
     */
    public static function restant(): int
    {
        return self::modifier(fn (array &$etat, int $maintenant): int => max(0, $etat['plan'] - $maintenant));
    }

    /**
     * Au moment d'envoyer : 0 si l'e-mail peut partir (le suivant attendra), sinon le nombre de secondes à attendre.
     * Un e-mail isolé (reçu, invitation) passe devant un envoi en nombre, qui attend un peu plus.
     */
    public static function attente(bool $enNombre): int
    {
        return self::modifier(function (array &$etat, int $maintenant) use ($enNombre): int {
            $possible = $enNombre ? max($etat['suspendu'], $etat['libre']) : $etat['suspendu'];
            if ($possible > $maintenant) {
                return $possible - $maintenant;
            }
            $etat['libre'] = max($maintenant, $etat['libre']) + self::INTERVALLE_SECONDES;

            return 0;
        });
    }

    /**
     * La messagerie refuse le compte d'envoi : plus aucun e-mail ne part avant la fin de la pause.
     */
    public static function suspendre(): void
    {
        self::modifier(function (array &$etat, int $maintenant): int {
            $etat['suspendu'] = $maintenant + self::PAUSE_SECONDES;
            $etat['plan'] = max($etat['plan'], $etat['suspendu']);

            return 0;
        });
    }

    /**
     * Le refus vient du compte d'envoi de l'École (envoi suspendu, connexion refusée), pas de l'adresse du destinataire.
     */
    public static function messagerieIndisponible(?Throwable $exception): bool
    {
        $message = (string) $exception?->getMessage();

        return $exception?->getCode() === 535 || str_contains($message, '535') || stripos($message, 'has been suspended') !== false
            || stripos($message, 'Failed to authenticate') !== false || stripos($message, 'Connection could not be established') !== false;
    }

    /**
     * Lit et modifie l'état partagé, un seul programme à la fois.
     *
     * @param  Closure(array{plan: int, libre: int, suspendu: int}, int): int  $changer
     */
    private static function modifier(Closure $changer): int
    {
        $fichier = fopen(config('mail.rythme_fichier'), 'c+');
        flock($fichier, LOCK_EX);

        try {
            $etat = [...['plan' => 0, 'libre' => 0, 'suspendu' => 0], ...(json_decode((string) stream_get_contents($fichier), true) ?: [])];
            $resultat = $changer($etat, now()->getTimestamp());
            rewind($fichier);
            ftruncate($fichier, 0);
            fwrite($fichier, (string) json_encode($etat));
            fflush($fichier);

            return $resultat;
        } finally {
            flock($fichier, LOCK_UN);
            fclose($fichier);
        }
    }
}
