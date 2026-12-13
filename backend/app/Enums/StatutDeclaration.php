<?php

namespace App\Enums;

/**
 * Suivi d'un versement déclaré par un doctorant : vérifié par la scolarité (validé ou refusé avec un motif),
 * ou annulé par le doctorant tant qu'il n'est pas vérifié.
 */
enum StatutDeclaration: string
{
    case EnAttente = 'en_attente';
    case Validee = 'validee';
    case Refusee = 'refusee';
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En cours de vérification',
            self::Validee => 'Validé',
            self::Refusee => 'Refusé',
            self::Annulee => 'Annulé',
        };
    }
}
