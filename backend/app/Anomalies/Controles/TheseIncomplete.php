<?php

namespace App\Anomalies\Controles;

use App\Anomalies\AnomalieDetectee;
use App\Anomalies\Controle;
use App\Enums\StatutDoctorant;
use App\Enums\TypeAnomalie;
use App\Models\Doctorant;

/**
 * Un doctorant actif doit avoir un sujet et un directeur de thèse.
 */
class TheseIncomplete implements Controle
{
    public function detecter(Doctorant $doctorant): array
    {
        if ($doctorant->statut !== StatutDoctorant::Actif) {
            return [];
        }

        $manque = array_values(array_filter(['sujet_these', 'directeur_these'], fn (string $champ) => blank($doctorant->getAttribute($champ))));

        return $manque === [] ? [] : [new AnomalieDetectee(TypeAnomalie::TheseIncomplete, "these_incomplete:{$doctorant->id}", ['manque' => $manque])];
    }
}
