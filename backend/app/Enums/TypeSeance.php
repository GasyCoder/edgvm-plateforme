<?php

namespace App\Enums;

enum TypeSeance: string
{
    case Seminaire = 'seminaire';
    case EtatAvancement = 'etat_avancement';
    case PresentationProjet = 'presentation_projet';
    case Soutenance = 'soutenance';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Seminaire => 'Séminaire doctoral',
            self::EtatAvancement => "État d'avancement",
            self::PresentationProjet => 'Présentation de projet de thèse',
            self::Soutenance => 'Soutenance de thèse',
            self::Autre => 'Autre communication',
        };
    }

    /**
     * Une présentation de projet (candidats) ou une soutenance convoque ; les séances de communication
     * (séminaire, état d'avancement, autre) envoient le programme détaillé de l'événement.
     */
    public function convoque(): bool
    {
        return in_array($this, [self::PresentationProjet, self::Soutenance], true);
    }

    /** « Convocation » ou « Programme détaillé », en tête de l'e-mail et de la cloche */
    public function libelleEnvoi(): string
    {
        return $this->convoque() ? 'Convocation' : 'Programme détaillé';
    }
}
