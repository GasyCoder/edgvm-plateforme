<?php

namespace App\Enums;

/**
 * Mention décernée par le jury à l'issue de la soutenance de thèse.
 */
enum MentionSoutenance: string
{
    case Honorable = 'honorable';
    case TresHonorable = 'tres_honorable';
    case TresHonorableFelicitations = 'tres_honorable_felicitations';

    public function libelle(): string
    {
        return match ($this) {
            self::Honorable => 'Honorable',
            self::TresHonorable => 'Très honorable',
            self::TresHonorableFelicitations => 'Très honorable avec les félicitations du jury',
        };
    }
}
