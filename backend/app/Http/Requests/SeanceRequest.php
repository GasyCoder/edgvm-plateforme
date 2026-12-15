<?php

namespace App\Http\Requests;

use App\Enums\TypeSeance;
use App\Models\Seance;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création et modification d'une séance de communication.
 */
class SeanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $seance = $this->route('seance');

        return $seance instanceof Seance ? $this->user()->can('update', $seance) : $this->user()->can('create', Seance::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(TypeSeance::class)],
            'titre' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:3000'],
            'lieu' => ['nullable', 'string', 'max:190'],
            'date' => ['required', 'date_format:Y-m-d'],
            'heure_debut' => ['required', 'date_format:H:i'],
            'duree_passage' => ['required', 'integer', 'min:5', 'max:480'],
            'duree_questions' => ['nullable', 'integer', 'min:1', 'lt:duree_passage'],
            'pause' => ['nullable', 'integer', 'min:0', 'max:120'],
            'suit_seance_id' => ['nullable', 'integer', Rule::exists('seances', 'id'), $this->suitePossible(...)],
            'ecart_suite' => ['nullable', 'integer', 'min:0', 'max:240'],
            'annee_universitaire_id' => ['nullable', 'integer', Rule::exists('annees_universitaires', 'id')],
            'exige_paiement_solde' => ['boolean'],
        ];
    }

    /**
     * La séance choisie pour commencer après elle : un autre jour, annulée, déjà suivie ou une boucle ne vont pas.
     */
    private function suitePossible(string $attribut, mixed $valeur, Closure $echec): void
    {
        $precedente = Seance::query()->find($valeur);
        $seance = $this->route('seance');
        $id = $seance instanceof Seance ? $seance->id : null;

        if ($precedente === null) {
            return;
        }

        if ($precedente->id === $id) {
            $echec('Une séance ne peut pas commencer après elle-même.');
        } elseif ($precedente->date->toDateString() !== $this->input('date')) {
            $echec('Choisissez une séance du même jour.');
        } elseif (! $precedente->estModifiable()) {
            $echec('Cette séance est annulée.');
        } elseif (($autre = Seance::query()->where('suit_seance_id', $precedente->id)->when($id, fn ($q) => $q->whereKeyNot($id))->first()) !== null) {
            $echec("« {$autre->titre} » commence déjà après cette séance.");
        } else {
            $vues = [];
            for ($maillon = $precedente; $maillon !== null && ! in_array($maillon->id, $vues, true); $maillon = $maillon->precedente) {
                if ($maillon->id === $id) {
                    $echec('Ces deux séances commenceraient chacune après l\'autre.');

                    return;
                }
                $vues[] = $maillon->id;
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'titre.required' => 'Donnez un titre à la séance.',
            'date.required' => 'Choisissez la date.',
            'heure_debut.required' => "Indiquez l'heure de début.",
            'heure_debut.date_format' => 'Heure au format 08:30.',
            'duree_passage.min' => 'Un passage dure au moins 5 minutes.',
            'duree_passage.max' => 'Un passage dure au plus 8 heures.',
            'duree_questions.*' => 'Moins que la durée du passage, en minutes.',
            'ecart_suite.*' => 'Un écart de 0 à 240 minutes.',
        ];
    }
}
