<?php

namespace App\Enums;

/**
 * Ce que concerne un e-mail de l'École.
 */
enum SujetDiffusion: string
{
    case Information = 'information';
    case Inscription = 'inscription';
    case Paiement = 'paiement';
    case Seance = 'seance';
    case Evaluation = 'evaluation';
    case These = 'these';
    case Acte = 'acte';
    case Document = 'document';

    public function libelle(): string
    {
        return match ($this) {
            self::Information => 'Information générale',
            self::Inscription => 'Inscriptions et réinscriptions',
            self::Paiement => 'Frais et paiements',
            self::Seance => 'Séance ou soutenance',
            self::Evaluation => 'Évaluations',
            self::These => 'Thèse et comité de suivi',
            self::Acte => 'Attestations et actes',
            self::Document => 'Documents de l\'École',
        };
    }
}
