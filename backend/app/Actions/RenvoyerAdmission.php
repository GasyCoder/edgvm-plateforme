<?php

namespace App\Actions;

use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\FraisDoctorant;
use App\Models\Passage;
use App\Models\User;
use App\Notifications\AdmissionPrononcee;

/**
 * Renvoie l'e-mail d'admission à un candidat devenu doctorant : attestation d'admission et fiche d'évaluation
 * valides, documents de l'École, droits d'inscription restant à payer. Nouveau lien d'accès s'il ne s'est jamais connecté.
 * La fiche d'évaluation qui n'avait pas pu être délivrée à l'admission (examinateurs saisis après) l'est au renvoi.
 */
class RenvoyerAdmission
{
    public function __construct(private EnvoyerInvitation $envoyerInvitation, private AdmettreCandidat $admettre) {}

    public function __invoke(Passage $passage, User $par): void
    {
        $doctorant = $passage->doctorant->loadMissing(['user', 'equipeAccueil']);

        $actes = Acte::query()
            ->with(['modele', 'anneeUniversitaire'])
            ->where('doctorant_id', $doctorant->id)
            ->whereNull('annule_le')
            ->whereHas('modele', fn ($modele) => $modele->whereIn('code', [AdmettreCandidat::MODELE_ADMISSION, AdmettreCandidat::MODELE_FICHE]))
            ->orderByDesc('delivre_le')
            ->orderByDesc('id')
            ->get();
        $acte = $actes->first(fn (Acte $a) => $a->modele->code === AdmettreCandidat::MODELE_ADMISSION);
        $fiche = $actes->first(fn (Acte $a) => $a->modele->code === AdmettreCandidat::MODELE_FICHE);
        $annee = $acte?->anneeUniversitaire ?? AnneeUniversitaire::courante();
        if ($fiche === null && $annee !== null) {
            $fiche = $this->admettre->delivrerFiche($doctorant, $annee, $passage->loadMissing('seance'), $par);
        }

        $inscriptionId = $acte?->inscription_id ?? $doctorant->inscriptions()->orderBy('id')->value('id');
        $reste = $inscriptionId === null ? 0 : FraisDoctorant::query()
            ->where('doctorant_id', $doctorant->id)
            ->where('inscription_id', $inscriptionId)
            ->get()
            ->sum(fn (FraisDoctorant $frais) => $frais->reste());

        $jamaisConnecte = $doctorant->user->derniere_connexion_le === null;
        if ($jamaisConnecte) {
            ($this->envoyerInvitation)($doctorant->user);
        }

        $doctorant->user->notify(new AdmissionPrononcee($doctorant, $acte, (int) $reste, $fiche, $jamaisConnecte));
        $passage->update(['decision_notifiee_le' => now()]);
    }
}
