<?php

namespace App\Http\Resources;

use App\Enums\RoleIntervenant;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use App\Support\AvisSoutenance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Heures sans fuseau (heure locale de l'École), lues telles quelles par l'interface.
 *
 * @mixin Passage
 */
class PassageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $admin = $request->user()->estSuperAdmin();
        $sien = $request->user()->doctorant?->id === $this->doctorant_id;
        $inscription = $this->doctorant->inscriptionConnue();

        return [
            'id' => $this->id,
            'debut' => $this->debut->format('Y-m-d\TH:i'),
            'fin' => $this->fin->format('Y-m-d\TH:i'),
            'heure_debut' => $this->debut->format('H:i'),
            'heure_fin' => $this->fin->format('H:i'),
            'duree' => (int) $this->debut->diffInMinutes($this->fin),
            'sujet' => $this->sujet ?? $this->doctorant->sujet_these,
            'specialite' => $this->specialite,
            'avis_url' => $this->relationLoaded('seance') && AvisSoutenance::estPublic($this->resource) ? "/telechargements/soutenances/{$this->id}/avis.pdf" : null,
            'ordre' => $this->ordre,
            /* Doctorant déjà inscrit parmi des candidats : il présente son avancement */
            'cas_special' => $this->cas_special && $this->seance->pourCandidats(),
            'fiche_evaluation' => ProcesVerbal::passageConcerne($this->resource),
            'fiche_imprimable' => $this->resource->aFicheEvaluation(),
            'convoque_le' => $this->convoque_le?->toIso8601String(),
            'convocation' => $this->etatConvocation(),
            'decision' => $this->decision?->value,
            'decision_libelle' => $this->decision?->libelle(),
            'avis_projet' => $admin ? $this->avis_projet?->value : null,
            'remarques_projet' => $admin ? $this->remarques_projet : null,
            'decision_observation' => $admin ? $this->decision_observation : null,
            'decision_notifiee_le' => $this->decision_notifiee_le?->toIso8601String(),
            'mention' => $this->mention?->value,
            'mention_libelle' => $this->mention?->libelle(),
            'proces_verbal' => $this->when(
                $this->relationLoaded('procesVerbal') && $this->procesVerbal !== null && ($admin || $sien || $request->user()->can('view', $this->doctorant)),
                fn () => $request->user()->estDoctorant() && ! $this->procesVerbal->resultatAnnonce() ? ['en_attente' => true] : [
                    'en_attente' => false,
                    'id' => $this->procesVerbal->id,
                    'avis_comite' => $this->procesVerbal->avis_comite->value,
                    'avis_comite_libelle' => $this->procesVerbal->avis_comite->libelle(),
                    'a_fiche_signee' => $this->procesVerbal->aFicheSignee(),
                ],
            ),
            'doctorant' => [
                'id' => $this->doctorant->uuid,
                'nom_complet' => $this->doctorant->nomComplet(),
                /* Adresse qui reçoit ses e-mails ; rien si son compte est désactivé */
                'email' => $admin && $this->doctorant->user?->recoitCourriels() ? $this->doctorant->user->email : null,
                'matricule' => $admin || $sien || $request->user()->estMembreEad() ? $this->doctorant->matricule : null,
                'livre_final_depose_le' => $admin ? $this->doctorant->livre_final_depose_le?->toDateString() : null,
                'photo_url' => $this->doctorant->photo_chemin ? '/telechargements/doctorants/'.$this->doctorant->uuid.'/photo?v='.substr(md5($this->doctorant->photo_chemin), 0, 8) : null,
                'niveau' => $this->doctorant->estCandidat() ? 'Candidat' : $inscription?->niveauAffiche(),
                'est_derogation' => (bool) $inscription?->est_derogation,
                'equipe' => $this->doctorant->equipeAccueil?->sigle,
                'statut' => $this->doctorant->statut->value,
                'admis_le' => $this->doctorant->admis_le?->toIso8601String(),
            ],
            'intervenants' => $this->intervenants->map(fn (MembreEquipe $membre) => [
                'id' => $membre->id,
                'nom_avec_titre' => $membre->nomAvecTitre(),
                'role' => $membre->pivot->role,
                'role_libelle' => RoleIntervenant::from($membre->pivot->role)->libelle(),
                'equipe' => $membre->relationLoaded('equipeAccueil') ? $membre->equipeAccueil?->sigle : null,
                'email' => $admin ? $membre->email : null,
            ])->values(),
        ];
    }
}
