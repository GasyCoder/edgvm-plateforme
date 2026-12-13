<?php

namespace App\Notifications\Canaux\Pilotes;

use App\Notifications\Canaux\Contrats\EnvoiSms;
use Illuminate\Support\Facades\Log;

/**
 * Pilote local et de test : rien n'est envoyé, le SMS est écrit dans le journal de l'application.
 */
class SmsJournal implements EnvoiSms
{
    public function envoyer(string $numeroE164, string $texte): void
    {
        Log::info('SMS (non envoyé, pilote « log »)', ['numero' => $numeroE164, 'texte' => $texte]);
    }

    public function solde(): ?int
    {
        return null;
    }
}
