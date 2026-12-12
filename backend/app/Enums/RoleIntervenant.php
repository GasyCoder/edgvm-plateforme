<?php

namespace App\Enums;

/**
 * Rôle d'une personne lors d'un passage : modérateur ou jury pour une séance de communication,
 * président, rapporteurs (interne, externe), examinateur, directeur, co-directeur ou co-encadrant pour une soutenance.
 */
enum RoleIntervenant: string
{
    case Moderateur = 'moderateur';
    case Jury = 'jury';
    case President = 'president';
    case RapporteurInterne = 'rapporteur_interne';
    case RapporteurExterne = 'rapporteur_externe';
    case Rapporteur = 'rapporteur';
    case Examinateur = 'examinateur';
    case Directeur = 'directeur';
    case CoDirecteur = 'co_directeur';
    case CoEncadrant = 'co_encadrant';

    public function libelle(): string
    {
        return match ($this) {
            self::Moderateur => 'Modérateur',
            self::Jury => 'Jury',
            self::President => 'Président du jury',
            self::RapporteurInterne => 'Rapporteur interne',
            self::RapporteurExterne => 'Rapporteur externe',
            self::Rapporteur => 'Rapporteur',
            self::Examinateur => 'Examinateur',
            self::Directeur => 'Directeur de thèse',
            self::CoDirecteur => 'Co-directeur de thèse',
            self::CoEncadrant => 'Co-encadrant',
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
            ? [self::President, self::RapporteurInterne, self::RapporteurExterne, self::Rapporteur, self::Examinateur, self::Directeur, self::CoDirecteur, self::CoEncadrant]
            : [self::Moderateur, self::Jury];
    }

    /**
     * Rapporteurs, qu'ils soient internes, externes ou sans précision.
     *
     * @return array<int, self>
     */
    public static function rapporteurs(): array
    {
        return [self::RapporteurInterne, self::RapporteurExterne, self::Rapporteur];
    }

    /** Membre du jury (tout rôle sauf modérateur) */
    public function estJury(): bool
    {
        return $this !== self::Moderateur;
    }
}
