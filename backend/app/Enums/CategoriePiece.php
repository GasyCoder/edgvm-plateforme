<?php

namespace App\Enums;

enum CategoriePiece: string
{
    case Diplome = 'diplome';
    case PieceIdentite = 'piece_identite';
    case Attestation = 'attestation';
    case Publication = 'publication';
    case DemandeDerogation = 'demande_derogation';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Diplome => 'Diplôme',
            self::PieceIdentite => "Pièce d'identité",
            self::Attestation => 'Attestation',
            self::Publication => 'Publication',
            self::DemandeDerogation => 'Demande de dérogation',
            self::Autre => 'Autre document',
        };
    }

    /**
     * Pièces d'identité et demandes de dérogation (motifs personnels) : visibles par l'administration et le doctorant seulement.
     */
    public function estPersonnelle(): bool
    {
        return in_array($this, [self::PieceIdentite, self::DemandeDerogation], true);
    }
}
