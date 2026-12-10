<?php

namespace App\Enums;

/**
 * Problèmes qu'un dossier doctorant peut présenter. Les trois premiers se réparent sans choix humain ;
 * les trois derniers viennent d'un import (comparaison avec un fichier).
 */
enum TypeAnomalie: string
{
    case ValeurTableur = 'valeur_tableur';
    case MiseEnForme = 'mise_en_forme';
    case TypeInscription = 'type_inscription';
    case PrenomManquant = 'prenom_manquant';
    case TheseIncomplete = 'these_incomplete';
    case DoublonProbable = 'doublon_probable';
    case DerogationProbable = 'derogation_probable';
    case EcartImport = 'ecart_import';
    case CarteEnDoubleImport = 'carte_en_double_import';
    case IntrouvableImport = 'introuvable_import';

    public function libelle(): string
    {
        return match ($this) {
            self::ValeurTableur => 'Valeur d\'erreur du tableur',
            self::MiseEnForme => 'Espaces en trop',
            self::TypeInscription => 'Type d\'inscription incohérent',
            self::PrenomManquant => 'Prénom manquant',
            self::TheseIncomplete => 'Thèse incomplète',
            self::DoublonProbable => 'Doublon probable',
            self::DerogationProbable => 'Dérogation probable',
            self::EcartImport => 'Écart avec un fichier',
            self::CarteEnDoubleImport => 'Carte en double',
            self::IntrouvableImport => 'Personne introuvable',
        };
    }

    public function estAutomatique(): bool
    {
        return in_array($this, [self::ValeurTableur, self::MiseEnForme, self::TypeInscription], true);
    }

    public function estImport(): bool
    {
        return in_array($this, [self::EcartImport, self::CarteEnDoubleImport, self::IntrouvableImport], true);
    }

    /**
     * @return array<int, self>
     */
    public static function automatiques(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type) => $type->estAutomatique()));
    }
}
