<?php

namespace App\Enums;

/**
 * Suivi d'une demande de document. PDF : en attente puis délivrée. Papier : en attente, prête à retirer, remise.
 * Refusée par la scolarité (motif) ou annulée par le doctorant tant qu'elle est en attente.
 */
enum StatutDemande: string
{
    case EnAttente = 'en_attente';
    case Prete = 'prete';
    case Delivree = 'delivree';
    case Remise = 'remise';
    case Refusee = 'refusee';
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Prete => 'Prête à retirer',
            self::Delivree => 'Délivrée',
            self::Remise => 'Remise',
            self::Refusee => 'Refusée',
            self::Annulee => 'Annulée',
        };
    }

    /**
     * Demandes encore à traiter (ni terminées, ni refusées, ni annulées).
     *
     * @return array<int, self>
     */
    public static function ouvertes(): array
    {
        return [self::EnAttente, self::Prete];
    }
}
