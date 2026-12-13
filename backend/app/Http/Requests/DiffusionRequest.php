<?php

namespace App\Http\Requests;

use App\Enums\CanalDiffusion;
use App\Enums\CibleDiffusion;
use App\Enums\StatutSeance;
use App\Enums\SujetDiffusion;
use App\Models\Diffusion;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\PieceDiffusion;
use App\Support\DestinatairesDiffusion;
use App\Support\Telephone;
use App\Support\TexteSms;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Brouillon d'un e-mail de l'École : l'objet et le texte ne sont exigés qu'à l'envoi (`Diffusion::manques()`).
 * `pieces` : nouveaux fichiers ; `pieces_gardees` : ceux déjà enregistrés à conserver.
 */
class DiffusionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $diffusion = $this->route('diffusion');

        return $diffusion instanceof Diffusion ? $this->user()->can('update', $diffusion) : $this->user()->can('create', Diffusion::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'canal' => ['sometimes', Rule::enum(CanalDiffusion::class)],
            'texte_sms' => ['nullable', 'string', 'max:'.TexteSms::LONGUEUR_MAX],
            'objet' => ['nullable', 'string', 'max:150'],
            'contenu' => ['nullable', 'string', 'max:50000'],
            'sujet' => ['required', Rule::enum(SujetDiffusion::class)],
            'seance_id' => ['nullable', 'integer', Rule::exists('seances', 'id')->where(fn (Builder $q) => $q->where('statut', '!=', StatutSeance::Annulee->value))],
            'cible' => ['required', Rule::enum(CibleDiffusion::class)],
            'equipe_accueil_id' => ['nullable', 'integer', Rule::exists('equipes_accueil', 'id')],
            'niveau' => ['nullable', Rule::in(['D1', 'D2', 'D3', 'derogation'])],
            'pieces' => ['nullable', 'array', 'max:'.PieceDiffusion::NOMBRE_MAX],
            'pieces.*' => ['file', 'mimes:'.implode(',', PieceDiffusion::EXTENSIONS), 'max:'.PieceDiffusion::TAILLE_TOTALE_KO],
            'personnes' => ['nullable', 'array', 'max:'.DestinatairesDiffusion::CHOISIES_MAX],
            'personnes.*' => ['string', 'max:200'],
            'pieces_gardees' => ['nullable', 'array'],
            'pieces_gardees.*' => ['integer'],
        ];
    }

    /**
     * Nombre et poids de toutes les pièces, anciennes et nouvelles.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $this->verifierPersonnes($validator);

            $diffusion = $this->route('diffusion');
            $gardees = $diffusion instanceof Diffusion ? $diffusion->pieces()->whereKey((array) $this->input('pieces_gardees', []))->get() : collect();
            $nouvelles = collect((array) $this->file('pieces', []))->filter(fn (mixed $fichier) => $fichier instanceof UploadedFile && $fichier->isValid());

            if ($gardees->count() + $nouvelles->count() > PieceDiffusion::NOMBRE_MAX) {
                $validator->errors()->add('pieces', PieceDiffusion::NOMBRE_MAX.' pièces jointes au plus.');
            } elseif ($gardees->sum('taille') + $nouvelles->sum(fn (UploadedFile $fichier) => $fichier->getSize()) > PieceDiffusion::TAILLE_TOTALE_KO * 1024) {
                $validator->errors()->add('pieces', 'Pièces jointes trop lourdes : 10 Mo au plus en tout.');
            }
        }];
    }

    /**
     * Chaque personne choisie est un doctorant ou un membre existant, ou une adresse e-mail valable.
     */
    private function verifierPersonnes(Validator $validator): void
    {
        $cles = collect((array) $this->input('personnes', []))->filter(fn (mixed $cle) => is_string($cle));
        $ids = fn (string $prefixe) => $cles->filter(fn (string $cle) => preg_match("/^{$prefixe}:\\d+$/", $cle))->map(fn (string $cle) => (int) substr($cle, strlen($prefixe) + 1));
        $doctorants = Doctorant::query()->whereKey($ids('doctorant')->all())->pluck('id');
        $membres = MembreEquipe::query()->whereKey($ids('membre')->all())->pluck('id');

        foreach ($cles as $cle) {
            [$type, $valeur] = explode(':', $cle, 2) + [1 => ''];
            $valable = match ($type) {
                'doctorant' => $doctorants->contains((int) $valeur),
                'membre' => $membres->contains((int) $valeur),
                'adresse' => filter_var(trim($valeur), FILTER_VALIDATE_EMAIL) !== false,
                'numero' => Telephone::mobile($valeur) !== null,
                default => false,
            };

            if (! $valable) {
                $validator->errors()->add('personnes', match ($type) {
                    'adresse' => "Adresse e-mail non valable : {$valeur}.",
                    'numero' => "Numéro non valable : {$valeur}. Un mobile malgache est attendu, par exemple 034 12 345 67.",
                    default => 'Une personne choisie n\'existe plus. Retirez-la de la liste.',
                });

                return;
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'canal.*' => 'Choisissez e-mail, SMS ou les deux.',
            'texte_sms.max' => 'SMS trop long ('.TexteSms::LONGUEUR_MAX.' caractères au plus, soit trois SMS).',
            'objet.max' => 'Objet trop long (150 caractères au plus).',
            'contenu.max' => 'Message trop long.',
            'sujet.required' => 'Précisez ce que concerne l\'e-mail.',
            'seance_id.exists' => 'Cette séance n\'existe plus ou est annulée.',
            'cible.required' => 'Choisissez les destinataires.',
            'personnes.max' => DestinatairesDiffusion::CHOISIES_MAX.' personnes au plus.',
            'pieces.max' => PieceDiffusion::NOMBRE_MAX.' pièces jointes au plus.',
            'pieces.*.mimes' => 'Pièces acceptées : PDF, Word, Excel, PowerPoint, JPG et PNG.',
            'pieces.*.max' => 'Pièce jointe trop lourde (10 Mo au plus).',
            'pieces.*.uploaded' => 'Une pièce jointe n\'a pas pu être reçue (elle dépasse peut-être 10 Mo).',
        ];
    }
}
