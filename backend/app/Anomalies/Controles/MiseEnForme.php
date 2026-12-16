<?php

namespace App\Anomalies\Controles;

use App\Anomalies\AnomalieDetectee;
use App\Anomalies\Controle;
use App\Enums\TypeAnomalie;
use App\Models\Doctorant;

/**
 * Espaces en trop (début, fin ou doublés) dans l'identité ou la thèse.
 */
class MiseEnForme implements Controle
{
    public const CHAMPS = ['nom', 'prenoms', 'sujet_these', 'directeur_these', 'co_directeur', 'co_encadrant', 'nom_mere', 'piece_delivree_a', 'bac_serie', 'diplome', 'universite_diplome'];

    public function detecter(Doctorant $doctorant): array
    {
        $trouvees = [];

        foreach (self::CHAMPS as $champ) {
            $valeur = $doctorant->getAttribute($champ);
            if (is_string($valeur) && $valeur !== self::nettoyer($valeur) && ! ValeurTableur::estErreur($valeur)) {
                $trouvees[] = new AnomalieDetectee(
                    TypeAnomalie::MiseEnForme,
                    "mise_en_forme:{$doctorant->id}:{$champ}",
                    ['champ' => $champ, 'valeur' => $valeur, 'propose' => self::nettoyer($valeur)],
                );
            }
        }

        return $trouvees;
    }

    public static function nettoyer(string $valeur): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $valeur));
    }
}
