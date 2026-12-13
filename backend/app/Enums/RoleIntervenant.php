<?php

namespace App\Enums;

/**
 * Rôle d'une personne lors d'un passage : modérateur pour une séance de communication (ses modérateurs l'évaluent),
 * président, rapporteurs (interne, externe), examinateur, directeur, co-directeur ou co-encadrant pour une soutenance.
 * « Jury » n'est plus proposé : il reste lisible pour les affectations anciennes.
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
            : [self::Moderateur];
    }

    /**
     * Rôles lus sur un passage déjà préparé : ceux proposés, plus le jury des anciennes séances de communication.
     *
     * @return array<int, self>
     */
    public static function lisibles(TypeSeance $type): array
    {
        return $type === TypeSeance::Soutenance ? self::pour($type) : [self::Moderateur, self::Jury];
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
