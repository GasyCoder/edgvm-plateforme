<?php

namespace App\Anomalies\Controles;

use App\Anomalies\AnomalieDetectee;
use App\Anomalies\Controle;
use App\Enums\TypeAnomalie;
use App\Models\Doctorant;

/**
 * Erreur de formule recopiée depuis Excel (« #REF! », « #N/A »...) dans un champ du dossier.
 */
class ValeurTableur implements Controle
{
    public const ERREURS = ['#REF!', '#N/A', '#VALUE!', '#DIV/0!', '#NAME?', '#NUM!', '#NULL!'];

    public const CHAMPS = [
        'nom', 'prenoms', 'lieu_naissance', 'nationalite', 'numero_piece', 'adresse',
        'sujet_these', 'directeur_these', 'co_directeur', 'co_encadrant',
        'nom_mere', 'piece_delivree_a', 'bac_serie', 'diplome', 'universite_diplome', 'bourse_reference',
    ];

    public function detecter(Doctorant $doctorant): array
    {
        $trouvees = [];

        foreach (self::CHAMPS as $champ) {
            $valeur = $doctorant->getAttribute($champ);
            if (is_string($valeur) && self::estErreur($valeur)) {
                $trouvees[] = new AnomalieDetectee(
                    TypeAnomalie::ValeurTableur,
                    "valeur_tableur:{$doctorant->id}:{$champ}",
                    ['champ' => $champ, 'valeur' => $valeur],
                );
            }
        }

        return $trouvees;
    }

    public static function estErreur(string $valeur): bool
    {
        return in_array(mb_strtoupper(trim($valeur)), self::ERREURS, true);
    }
}
