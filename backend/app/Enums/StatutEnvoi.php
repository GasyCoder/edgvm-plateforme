<?php

namespace App\Enums;

/**
 * Résultat de l'envoi à une personne.
 */
enum StatutEnvoi: string
{
    case EnAttente = 'en_attente';
    case Envoye = 'envoye';
    case Echec = 'echec';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Envoye => 'Envoyé',
            self::Echec => 'Échec',
        };
    }
}
