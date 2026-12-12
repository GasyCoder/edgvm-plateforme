<?php

namespace App\Support;

use App\Http\Controllers\Api\ActivationCompteController;
use Illuminate\Support\Facades\Log;

/**
 * Journal des événements de sécurité (storage/logs/securite-AAAA-MM-JJ.log, gardé 90 jours) : connexions, refus, changements
 * de droits. Jamais de mot de passe, de code ni de jeton ; les adresses e-mail saisies sont masquées.
 */
class JournalSecurite
{
    public const CANAL = 'securite';

    /**
     * @param  array<string, mixed>  $contexte
     */
    public static function noter(string $evenement, array $contexte = [], string $niveau = 'notice'): void
    {
        $request = request();

        /* Un journal impossible à écrire (disque plein) ne doit pas empêcher de se connecter. */
        rescue(fn () => Log::channel(self::CANAL)->log($niveau, $evenement, [
            'ip' => $request->ip(),
            'utilisateur' => $request->user()?->getKey(),
            'route' => $request->route()?->getName(),
            ...$contexte,
        ]), report: false);
    }

    public static function masquer(?string $email): ?string
    {
        return $email === null || ! str_contains($email, '@') ? null : ActivationCompteController::masquerEmail(mb_substr($email, 0, 190));
    }
}
