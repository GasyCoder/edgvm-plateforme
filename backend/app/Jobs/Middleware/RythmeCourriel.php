<?php

namespace App\Jobs\Middleware;

use App\Support\RythmeEnvoi;
use Closure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Fait respecter le rythme de la messagerie au moment où un e-mail part de la file d'attente. Un e-mail qui arrive trop tôt
 * reprend une place plus loin ; si la messagerie refuse le compte d'envoi, tout attend la fin de la pause, sans compter d'échec.
 */
class RythmeCourriel
{
    /** Petit décalage du programme de la file : mieux vaut attendre sur place que reprendre une place à la fin */
    private const PATIENCE_SECONDES = 10;

    public function __construct(public bool $enNombre = false) {}

    public function handle(object $tache, Closure $suite): void
    {
        /* File « sync » : l'e-mail part dans la requête, il ne peut pas être remis à plus tard */
        if (isset($tache->job) && $tache->job->getConnectionName() === 'sync') {
            $suite($tache);

            return;
        }

        $attente = RythmeEnvoi::attente($this->enNombre);
        if ($attente > 0 && $attente <= self::PATIENCE_SECONDES) {
            Sleep::for($attente)->seconds();
            $attente = RythmeEnvoi::attente($this->enNombre);
        }
        if ($attente > 0) {
            $tache->release($this->enNombre ? max($attente, RythmeEnvoi::prochain()) : $attente);

            return;
        }

        try {
            $suite($tache);
        } catch (Throwable $exception) {
            if (! RythmeEnvoi::messagerieIndisponible($exception)) {
                throw $exception;
            }
            RythmeEnvoi::suspendre();
            Log::error('Messagerie de l\'École indisponible, envois en pause '.(RythmeEnvoi::PAUSE_SECONDES / 60).' min : '.$exception->getMessage());
            $tache->release(RythmeEnvoi::prochain());
        }
    }
}
