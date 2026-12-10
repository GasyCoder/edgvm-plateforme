<?php

namespace App\Anomalies;

use App\Enums\TypeAnomalie;

/**
 * Anomalie trouvée par un contrôle, avant enregistrement. « doctorantId » remplace le dossier contrôlé
 * quand la paire doit être rangée autrement (doublon : le plus petit identifiant d'abord).
 */
final readonly class AnomalieDetectee
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public TypeAnomalie $type,
        public string $cle,
        public array $details = [],
        public ?int $doctorantLieId = null,
        public ?int $doctorantId = null,
    ) {}
}
