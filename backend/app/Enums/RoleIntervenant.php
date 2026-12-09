<?php

namespace App\Enums;

/**
 * Rôle d'une personne lors d'un passage : modérateur ou jury pour une séance de communication,
 * président, rapporteur, examinateur ou directeur de thèse pour une soutenance.
 */
enum RoleIntervenant: string
{
    case Moderateur = 'moderateur';
    case Jury = 'jury';
    case President = 'president';
    case Rapporteur = 'rapporteur';
    case Examinateur = 'examinateur';
    case Directeur = 'directeur';

    public function libelle(): string
    {
        return match ($this) {
            self::Moderateur => 'Modérateur',
            self::Jury => 'Jury',
            self::President => 'Président du jury',
            self::Rapporteur => 'Rapporteur',
            self::Examinateur => 'Examinateur',
            self::Directeur => 'Directeur de thèse',
        };
    }

    /**
     * Rôles possibles selon le type de séance.
     *
     * @return array<int, self>
     */
    public static function pour(TypeSeance $type): array
    {
        return $type === TypeSeance::Soutenance
            ? [self::President, self::Rapporteur, self::Examinateur, self::Directeur]
            : [self::Moderateur, self::Jury];
    }

    /** Membre du jury (tout rôle sauf modérateur) */
    public function estJury(): bool
    {
        return $this !== self::Moderateur;
    }
}
