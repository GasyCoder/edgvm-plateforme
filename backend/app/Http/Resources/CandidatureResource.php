<?php

namespace App\Http\Resources;

use App\Enums\RoleIntervenant;
use App\Models\Passage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Passage d'un candidat devant le jury d'une présentation de projet, pour le suivi des décisions.
 *
 * @mixin Passage
 */
class CandidatureResource extends JsonResource
{
    private const ETATS = [
        'decision_a_saisir' => 'Décision à saisir',
        'a_admettre' => 'À admettre',
        'a_informer' => 'À informer',
        'informe' => 'Informé',
        'admis' => 'Admis, inscrit',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $etat = $this->etatCandidature();

        return [
            'id' => $this->id,
            'debut' => $this->debut->format('Y-m-d H:i'),
            'seance' => [
                'id' => $this->seance->id,
                'titre' => $this->seance->titre,
                'date' => $this->seance->date->toDateString(),
            ],
            'doctorant' => [
                'id' => $this->doctorant->uuid,
                'nom_complet' => $this->doctorant->nomComplet(),
                'matricule' => $this->doctorant->matricule,
                'reference_dossier' => $this->doctorant->reference_dossier,
                'equipe' => $this->doctorant->equipeAccueil?->sigle,
                'sujet_these' => $this->doctorant->sujet_these,
            ],
            /* Examinateurs : le jury des affectations anciennes, sinon les modérateurs du passage */
            'jury' => ($this->intervenants->contains(fn ($membre) => $membre->pivot->role === RoleIntervenant::Jury->value)
                ? $this->intervenants->filter(fn ($membre) => $membre->pivot->role === RoleIntervenant::Jury->value)
                : $this->intervenants->filter(fn ($membre) => $membre->pivot->role === RoleIntervenant::Moderateur->value))
                ->map(fn ($membre) => $membre->nomAvecTitre())
                ->values(),
            'decision' => $this->decision?->value,
            'decision_libelle' => $this->decision?->libelle(),
            'avis_projet' => $this->avis_projet?->value,
            'remarques_projet' => $this->remarques_projet,
            'modalite_audition' => $this->modaliteAudition()->value,
            'observation' => $this->decision_observation,
            'decision_notifiee_le' => $this->decision_notifiee_le?->toIso8601String(),
            'etat' => $etat,
            'etat_libelle' => self::ETATS[$etat],
            'renvoi' => $this->renvoi(),
            'admis_le' => $this->doctorant->admis_le?->toIso8601String(),
        ];
    }
}
