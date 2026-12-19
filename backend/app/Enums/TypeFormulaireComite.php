<?php

namespace App\Enums;

use App\Models\Inscription;

/**
 * Formulaires du comité de suivi de thèse : sa composition, proposée en première année, puis son rapport à chaque rendez-vous.
 */
enum TypeFormulaireComite: string
{
    case Proposition = 'proposition';
    case RendezVous1 = 'rdv1';
    case RendezVous2 = 'rdv2';
    case RendezVous3 = 'rdv3';

    /**
     * Formulaire attendu d'un doctorant : le rapport accompagne la réinscription, il est donc le même juste avant (encore en D1) et
     * juste après (inscrit en D2). Au-delà de la troisième année, c'est la demande de prolongation.
     *
     * @param  bool  $inscritCetteAnnee  inscription de l'année en cours, sinon la dernière connue
     */
    public static function pour(Inscription $inscription, bool $inscritCetteAnnee): self
    {
        $rang = $inscription->est_derogation ? 4 : (int) substr($inscription->niveau->value, 1);

        return match ($inscritCetteAnnee ? $rang : $rang + 1) {
            1 => self::Proposition,
            2 => self::RendezVous1,
            3 => self::RendezVous2,
            default => self::RendezVous3,
        };
    }

    /**
     * Niveaux concernés (« D1 »... ou « derogation »), selon que le doctorant est déjà inscrit cette année ou pas encore : l'inverse de `pour()`.
     *
     * @return array{nouveau: list<string>, ancien: list<string>}
     */
    public function niveaux(): array
    {
        return match ($this) {
            self::Proposition => ['nouveau' => ['D1'], 'ancien' => []],
            self::RendezVous1 => ['nouveau' => ['D2'], 'ancien' => ['D1']],
            self::RendezVous2 => ['nouveau' => ['D3'], 'ancien' => ['D2']],
            self::RendezVous3 => ['nouveau' => ['derogation'], 'ancien' => ['D3', 'derogation']],
        };
    }

    public function estRapport(): bool
    {
        return $this !== self::Proposition;
    }

    /** Nom du document, sans le rendez-vous : le troisième dirait une demande de prolongation. */
    public function document(): string
    {
        return $this->estRapport() ? 'Rapport du comité de thèse' : 'Proposition du comité de suivi de thèse';
    }

    public function court(): string
    {
        return match ($this) {
            self::Proposition => 'Proposition',
            self::RendezVous1 => 'RDV 1',
            self::RendezVous2 => 'RDV 2',
            self::RendezVous3 => 'RDV 3',
        };
    }

    public function moment(): string
    {
        return match ($this) {
            self::Proposition => 'première année',
            self::RendezVous1 => 'avant la réinscription en 2e année',
            self::RendezVous2 => 'avant la réinscription en 3e année',
            self::RendezVous3 => 'demande de prolongation, à joindre impérativement',
        };
    }

    public function pages(): int
    {
        return $this->estRapport() ? 4 : 2;
    }
}
