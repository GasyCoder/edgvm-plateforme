<?php

namespace App\Notifications\Canaux\Contrats;

use App\Notifications\Canaux\SmsImpossible;

/**
 * Envoi d'un SMS. Chaque SMS est payant : un pilote n'essaie jamais deux fois de lui-même.
 */
interface EnvoiSms
{
    /**
     * @throws SmsImpossible
     */
    public function envoyer(string $numeroE164, string $texte): void;

    /** SMS restants sur le compte, ou null si on ne peut pas le savoir. */
    public function solde(): ?int;
}
