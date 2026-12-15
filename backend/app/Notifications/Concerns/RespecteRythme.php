<?php

namespace App\Notifications\Concerns;

use App\Jobs\Middleware\RythmeCourriel;
use Illuminate\Support\Carbon;

/**
 * Notification par e-mail qui respecte le rythme de la messagerie (`RythmeEnvoi`). Envoyée en nombre, elle se programme avec
 * `->delay(['mail' => RythmeEnvoi::prochain()])` ; sans délai, c'est un e-mail isolé, qui passe devant.
 */
trait RespecteRythme
{
    /** Abandon après trois vraies erreurs ; attendre son tour n'en est pas une */
    public int $maxExceptions = 3;

    /**
     * Un e-mail attend son tour un jour au plus.
     */
    public function retryUntil(): Carbon
    {
        return now()->addDay();
    }

    /**
     * @return array<int, object>
     */
    public function middleware(object $notifiable, string $canal): array
    {
        return $canal === 'mail' ? [new RythmeCourriel(enNombre: isset($this->delay['mail']))] : [];
    }
}
