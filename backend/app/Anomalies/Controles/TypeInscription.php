<?php

namespace App\Anomalies\Controles;

use App\Anomalies\AnomalieDetectee;
use App\Anomalies\Controle;
use App\Enums\NiveauDoctorat;
use App\Enums\TypeAnomalie;
use App\Enums\TypeInscription as Type;
use App\Models\Doctorant;
use App\Models\Inscription;

/**
 * Une inscription en D2, D3 ou en dérogation ne peut pas être une première inscription.
 */
class TypeInscription implements Controle
{
    public function detecter(Doctorant $doctorant): array
    {
        return $doctorant->inscriptions
            ->filter(fn (Inscription $inscription) => $inscription->type === Type::Premiere && $inscription->niveau !== NiveauDoctorat::D1)
            ->map(fn (Inscription $inscription) => new AnomalieDetectee(
                TypeAnomalie::TypeInscription,
                "type_inscription:{$inscription->id}",
                [
                    'inscription_id' => $inscription->id,
                    'annee' => $inscription->anneeUniversitaire?->libelle,
                    'niveau' => $inscription->niveau->value,
                ],
            ))
            ->values()
            ->all();
    }
}
