<?php

namespace App\Actions;

use App\Exceptions\ActeImpossible;
use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\FraisDoctorant;
use App\Models\Passage;
use App\Models\User;
use App\Notifications\AdmissionPrononcee;
use App\Support\GabaritActe;
use App\Support\RythmeEnvoi;

/**
 * Renvoie l'e-mail d'admission à un candidat devenu doctorant : lettre d'admission
 * valide, liste signée des candidats admis, documents de l'École, droits d'inscription restant à payer.
 * La fiche d'évaluation n'est pas jointe, mais reste à jour dans le dossier : celle qui n'avait pas pu être délivrée à l'admission (examinateurs saisis après) l'est au renvoi ;
 * un acte périmé (modèle, examinateurs, signature ou cachet changés depuis) est annulé et remplacé par un acte à jour.
 * Nouveau lien d'accès seulement s'il ne s'est jamais connecté et que le lien déjà envoyé a expiré.
 */
class RenvoyerAdmission
{
    public const MOTIF_REMPLACEMENT = 'Remplacé par un acte à jour au renvoi de l\'e-mail d\'admission.';

    public function __construct(private EnvoyerInvitation $envoyerInvitation, private AdmettreCandidat $admettre, private DelivrerActe $delivrerActe) {}

    public function __invoke(Passage $passage, User $par): void
    {
        $doctorant = $passage->doctorant->loadMissing(['user', 'equipeAccueil']);
        $passage->loadMissing('seance');

        $actes = Acte::query()
            ->with(['modele', 'anneeUniversitaire', 'inscription.anneeUniversitaire', 'doctorant'])
            ->where('doctorant_id', $doctorant->id)
            ->whereNull('annule_le')
            ->whereHas('modele', fn ($modele) => $modele->whereIn('code', [AdmettreCandidat::MODELE_ADMISSION, AdmettreCandidat::MODELE_FICHE]))
            ->orderByDesc('delivre_le')
            ->orderByDesc('id')
            ->get();
        $acte = $actes->first(fn (Acte $a) => $a->modele->code === AdmettreCandidat::MODELE_ADMISSION);
        $fiche = $actes->first(fn (Acte $a) => $a->modele->code === AdmettreCandidat::MODELE_FICHE);
        $annee = $acte?->anneeUniversitaire ?? AnneeUniversitaire::courante();

        if ($acte !== null && $acte->estPerime()) {
            try {
                $acte = $this->remplacer($acte, ($this->delivrerActe)($acte->modele, $doctorant, $acte->anneeUniversitaire, $acte->donnees ?? [], $par), $par);
            } catch (ActeImpossible) {
                /* Modèle désactivé ou inscription changée : l'attestation déjà délivrée reste valable. */
            }
        }

        $champsFiche = AdmettreCandidat::champsFiche($passage);
        if ($annee !== null && ($fiche === null || $fiche->estPerime() || ($champsFiche !== null && $fiche->donnees != $champsFiche))) {
            $nouvelle = $this->admettre->delivrerFiche($doctorant, $annee, $passage, $par);
            if ($nouvelle && $fiche) {
                $this->remplacer($fiche, $nouvelle, $par);
            }
        }

        $inscriptionId = $acte?->inscription_id ?? $doctorant->inscriptions()->orderBy('id')->value('id');
        $reste = $inscriptionId === null ? 0 : FraisDoctorant::query()
            ->where('doctorant_id', $doctorant->id)
            ->where('inscription_id', $inscriptionId)
            ->get()
            ->sum(fn (FraisDoctorant $frais) => $frais->reste());

        $lienEnvoyeLe = null;
        $jamaisConnecte = $doctorant->user->derniere_connexion_le === null;
        if ($jamaisConnecte) {
            $lienEnvoyeLe = $this->envoyerInvitation->lienValableDepuis($doctorant->user);
            if ($lienEnvoyeLe === null) {
                ($this->envoyerInvitation)($doctorant->user, enNombre: true);
            }
        }

        $doctorant->user->notify((new AdmissionPrononcee(
            $doctorant, $acte, (int) $reste,
            avecInvitation: $jamaisConnecte && $lienEnvoyeLe === null,
            lienEnvoyeLe: $lienEnvoyeLe ? GabaritActe::dateLongue($lienEnvoyeLe) : null,
        ))->delay(['mail' => RythmeEnvoi::prochain()]));
        $passage->update(['decision_notifiee_le' => now()]);
    }

    private function remplacer(Acte $ancien, Acte $nouveau, User $par): Acte
    {
        $ancien->update(['annule_le' => now(), 'motif_annulation' => self::MOTIF_REMPLACEMENT, 'annule_par' => $par->id]);

        return $nouveau->loadMissing(['modele', 'anneeUniversitaire']);
    }
}
