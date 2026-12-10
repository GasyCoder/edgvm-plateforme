<?php

namespace App\Anomalies\Controles;

use App\Anomalies\AnomalieDetectee;
use App\Anomalies\Controle;
use App\Enums\NiveauDoctorat;
use App\Enums\TypeAnomalie;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;

/**
 * Un D3 de l'année en cours dont la première année remonte à plus de 3 ans devrait être en dérogation.
 * Première année : la plus ancienne inscription, sinon l'année du numéro de carte (« 025-18 » : 2017-2018).
 */
class DerogationProbable implements Controle
{
    public const DUREE_NORMALE = 3;

    public function detecter(Doctorant $doctorant): array
    {
        $courante = AnneeUniversitaire::courante();
        $inscription = $courante ? $doctorant->inscriptions->firstWhere('annee_universitaire_id', $courante->id) : null;

        if (! $inscription || $inscription->niveau !== NiveauDoctorat::D3 || $inscription->est_derogation) {
            return [];
        }

        $premiere = self::premiereRentree($doctorant);
        if ($premiere === null || $courante->debut->year - $premiere <= self::DUREE_NORMALE) {
            return [];
        }

        return [new AnomalieDetectee(
            TypeAnomalie::DerogationProbable,
            "derogation_probable:{$doctorant->id}:{$courante->id}",
            ['premiere_annee' => $premiere.'-'.($premiere + 1), 'annee' => $courante->libelle, 'inscription_id' => $inscription->id],
        )];
    }

    public static function premiereRentree(Doctorant $doctorant): ?int
    {
        return $doctorant->premiereRentree();
    }
}
