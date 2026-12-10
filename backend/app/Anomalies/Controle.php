<?php

namespace App\Anomalies;

use App\Models\Doctorant;

/**
 * Un contrôle examine un dossier et renvoie les anomalies qu'il y trouve (aucune si tout va bien).
 */
interface Controle
{
    /**
     * @return array<int, AnomalieDetectee>
     */
    public function detecter(Doctorant $doctorant): array;
}
