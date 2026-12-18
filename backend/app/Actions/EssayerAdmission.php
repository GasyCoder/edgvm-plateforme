<?php

namespace App\Actions;

use App\Enums\DecisionCandidature;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Enums\TypeInscription;
use App\Exceptions\AdmissionImpossible;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\ModeleActe;
use App\Notifications\AdmissionPrononcee;
use App\Support\NumeroMatricule;
use Illuminate\Support\Facades\Notification;

/**
 * « M'envoyer un essai » de l'e-mail d'admission (demandé par l'utilisateur) : l'e-mail tel que le candidat le recevra,
 * avec la lettre marquée « APERÇU » et la liste signée des admis, à l'adresse de la scolarité seulement.
 * Le matricule, l'inscription et les droits sont calculés sur des copies en mémoire : rien n'est enregistré, le candidat
 * reste à admettre et ne reçoit rien.
 */
class EssayerAdmission
{
    public function __construct(private DelivrerActe $delivrerActe, private AppliquerFraisInscription $appliquerFrais) {}

    /**
     * @throws AdmissionImpossible
     */
    public function __invoke(Doctorant $candidat, string $adresse): void
    {
        $annee = AdmettreCandidat::verifier($candidat);

        $doctorant = clone $candidat->loadMissing(['user', 'equipeAccueil']);
        $doctorant->forceFill([
            'statut' => StatutDoctorant::Actif,
            'matricule' => NumeroMatricule::estProvisoire($candidat->matricule) ? NumeroMatricule::suivant() : $candidat->matricule,
        ]);
        $doctorant->setRelation('user', (clone $candidat->user)->forceFill(['actif' => true]));

        $inscription = (new Inscription)->forceFill([
            'doctorant_id' => $doctorant->id,
            'annee_universitaire_id' => $annee->id,
            'niveau' => NiveauDoctorat::D1,
            'type' => TypeInscription::Premiere,
            'statut' => StatutInscription::Validee,
            'est_derogation' => false,
            'date_inscription' => now()->toDateString(),
        ])->setRelation('anneeUniversitaire', $annee)->setRelation('doctorant', $doctorant);
        $doctorant->setRelation('inscriptionCourante', $inscription);

        $modele = ModeleActe::query()->where('code', AdmettreCandidat::MODELE_ADMISSION)->where('actif', true)->first();
        $passage = $candidat->passages()->with('seance')->where('decision', DecisionCandidature::Admis->value)->latest('debut')->first();
        $lettre = $modele ? $this->delivrerActe->apercuSansControle($modele, $doctorant, $annee, $inscription, AdmettreCandidat::champsLettre($modele, $passage)) : null;

        Notification::route('mail', $adresse)
            ->notifyNow(new AdmissionPrononcee($doctorant, $lettre, $this->appliquerFrais->prevoir($inscription), essai: true));
    }
}
