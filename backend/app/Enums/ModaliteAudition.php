<?php

namespace App\Enums;

use App\Models\Seance;
use Illuminate\Support\Str;

/**
 * « L'audition s'est déroulée en PRESENTIEL » ou « en VISIOCONFÉRENCE » (fiches d'évaluation, comme le modèle de l'École).
 * Choisie dans l'évaluation (demandé par l'utilisateur) ; sinon déduite du lieu de la séance.
 */
enum ModaliteAudition: string
{
    case Presentiel = 'presentiel';
    case Visioconference = 'visioconference';

    public function libelle(): string
    {
        return match ($this) {
            self::Presentiel => 'PRESENTIEL',
            self::Visioconference => 'VISIOCONFÉRENCE',
        };
    }

    /** Proposée d'après le lieu : « en ligne », « visio » ou « distance », sinon présentiel. */
    public static function deduite(?Seance $seance): self
    {
        $lieu = Str::lower(Str::ascii((string) $seance?->lieu));

        return Str::contains($lieu, ['en ligne', 'visio', 'distance']) ? self::Visioconference : self::Presentiel;
    }
}
