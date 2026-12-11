<?php

namespace App\Actions;

use App\Models\Acte;
use App\Models\FraisDoctorant;
use App\Models\Passage;
use App\Notifications\AdmissionPrononcee;

/**
 * Renvoie l'e-mail d'admission à un candidat devenu doctorant : attestation d'admission et fiche d'évaluation
 * valides, documents de l'École, droits d'inscription restant à payer. Nouveau lien d'accès s'il ne s'est jamais connecté.
 */
class RenvoyerAdmission
{
    public function __construct(private EnvoyerInvitation $envoyerInvitation) {}

    public function __invoke(Passage $passage): void
    {
        $doctorant = $passage->doctorant->loadMissing(['user', 'equipeAccueil']);

        $actes = Acte::query()
            ->with('modele')
            ->where('doctorant_id', $doctorant->id)
            ->whereNull('annule_le')
            ->whereHas('modele', fn ($modele) => $modele->whereIn('code', [AdmettreCandidat::MODELE_ADMISSION, AdmettreCandidat::MODELE_FICHE]))
            ->orderByDesc('delivre_le')
            ->orderByDesc('id')
            ->get();
        $acte = $actes->first(fn (Acte $a) => $a->modele->code === AdmettreCandidat::MODELE_ADMISSION);
        $fiche = $actes->first(fn (Acte $a) => $a->modele->code === AdmettreCandidat::MODELE_FICHE);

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
