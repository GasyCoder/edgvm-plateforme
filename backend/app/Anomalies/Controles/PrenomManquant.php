<?php

namespace App\Anomalies\Controles;

use App\Anomalies\AnomalieDetectee;
use App\Anomalies\Controle;
use App\Enums\TypeAnomalie;
use App\Models\Doctorant;

class PrenomManquant implements Controle
{
    public function detecter(Doctorant $doctorant): array
    {
        if (filled($doctorant->prenoms)) {
            return [];
        }

        return [new AnomalieDetectee(TypeAnomalie::PrenomManquant, "prenom_manquant:{$doctorant->id}")];
    }
}
