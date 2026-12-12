<?php

namespace App\Http\Resources;

use App\Enums\CibleDiffusion;
use App\Models\DestinataireDiffusion;
use App\Models\Diffusion;
use App\Models\PieceDiffusion;
use App\Support\DestinatairesDiffusion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Le message pour qui l'a reçu ; les réglages, le suivi et les destinataires pour l'administration seulement.
 *
 * @mixin Diffusion
 */
class DiffusionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'objet' => $this->objet,
            'contenu' => $this->contenu,
            'sujet' => $this->sujet->value,
            'sujet_libelle' => $this->sujet->libelle(),
            'details' => $this->whenLoaded('seance', fn () => collect($this->details())->filter()->map(fn (string $valeur, string $libelle) => ['libelle' => $libelle, 'valeur' => $valeur])->values()),
            'envoyee_le' => $this->envoyee_le?->toIso8601String(),
            'pieces' => $this->whenLoaded('pieces', fn () => $this->pieces->map(fn (PieceDiffusion $piece) => [
                'id' => $piece->id,
                'nom' => $piece->nom_original,
                'type_mime' => $piece->type_mime,
                'taille' => $piece->taille,
                'affichable' => $piece->peutSAfficher(),
                'url' => '/telechargements/diffusions/pieces/'.$piece->id,
            ])),
            $this->mergeWhen((bool) $request->user()?->estSuperAdmin(), fn () => [
                'extrait' => Str::limit($this->texte(), 160),
                'statut' => $this->statut->value,
                'seance_id' => $this->seance_id,
                'cible' => $this->cible->value,
                'cible_libelle' => $this->cible->libelle(),
                'equipe_accueil_id' => $this->equipe_accueil_id,
                'equipe' => $this->whenLoaded('equipeAccueil', fn () => $this->equipeAccueil?->sigle),
                'niveau' => $this->niveau,
                'personnes' => $this->cible === CibleDiffusion::Personnes
                    ? DestinatairesDiffusion::choisies($this->personnes ?? [])->map(fn (array $p) => array_intersect_key($p, array_flip(['cle', 'type', 'nom', 'email', 'detail'])))->values()
                    : [],
                'auteur' => $this->whenLoaded('auteur', fn () => $this->auteur?->name),
                'modifiee_le' => $this->updated_at?->toIso8601String(),
                'suivi' => $this->whenCounted('destinataires', fn () => [
                    'total' => $this->destinataires_count,
                    'envoyes' => $this->envoyes_count,
                    'echecs' => $this->echecs_count,
                ]),
                'destinataires' => $this->whenLoaded('destinataires', fn () => $this->destinataires->map(fn (DestinataireDiffusion $d) => [
                    'id' => $d->id,
                    'type' => $d->type,
                    'nom' => $d->nom,
                    'email' => $d->email,
                    'statut' => $d->statut->value,
                    'statut_libelle' => $d->statut->libelle(),
                    'erreur' => $d->erreur,
                    'envoye_le' => $d->envoye_le?->toIso8601String(),
                ])),
            ]),
        ];
    }
}
