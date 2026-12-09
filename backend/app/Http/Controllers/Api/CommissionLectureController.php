<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CommissionLectureRequest;
use App\Http\Requests\InformerCommissionRequest;
use App\Http\Resources\DoctorantResource;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\User;
use App\Notifications\TransmissionLivreCommission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Commission de lecture d'un doctorant : la scolarité choisit ses membres, puis leur transmet le livre déposé
 * (e-mail, et cloche pour qui a un compte). L'avis de la commission se saisit ensuite dans le parcours de la thèse.
 */
class CommissionLectureController extends Controller
{
    public function update(CommissionLectureRequest $request, Doctorant $doctorant): JsonResponse
    {
        $donnees = $request->validated();

        DB::transaction(function () use ($doctorant, $donnees): void {
            $ids = $donnees['membres'];

            if (! empty($donnees['nouveau'])) {
                $ids[] = MembreEquipe::reprendreOuCreer($donnees['nouveau'])->id;
            }

            $doctorant->commissionLecture()->sync(array_values(array_unique($ids)));
        });

        return $this->reponse($request, $doctorant, 'Commission de lecture enregistrée.');
    }

    public function informer(InformerCommissionRequest $request, Doctorant $doctorant): JsonResponse
    {
        abort_if($doctorant->livre_depose_le === null, 422, 'Enregistrez d\'abord le dépôt du livre.');

        $membres = $doctorant->commissionLecture()->get();
        abort_if($membres->isEmpty(), 422, 'Choisissez d\'abord les membres de la commission.');

        $aInformer = $request->boolean('tous') ? $membres : $membres->filter(fn (MembreEquipe $m) => $m->pivot->informe_le === null);
        $sansEmail = $aInformer->filter(fn (MembreEquipe $m) => blank($m->email))->map->nomAvecTitre()->values();
        $aInformer = $aInformer->filter(fn (MembreEquipe $m) => filled($m->email));

        if ($aInformer->isEmpty()) {
            return response()->json(['message' => $sansEmail->isNotEmpty()
                ? 'Aucune adresse e-mail pour : '.$sansEmail->implode(', ').'.'
                : 'Tous les membres sont déjà informés.'], 422);
        }

        foreach ($aInformer as $membre) {
            $notification = new TransmissionLivreCommission($doctorant, $membre, $request->validated('message'));
            ($compte = User::query()->where('email', $membre->email)->first())
                ? $compte->notify($notification)
                : Notification::route('mail', $membre->email)->notify($notification);
            $doctorant->commissionLecture()->updateExistingPivot($membre->id, ['informe_le' => now()]);
        }

        $nombre = $aInformer->count();
        $texte = $nombre.' membre'.($nombre > 1 ? 's' : '').' de la commission informé'.($nombre > 1 ? 's' : '').' par e-mail.'
            .($sansEmail->isNotEmpty() ? ' Sans adresse e-mail : '.$sansEmail->implode(', ').'.' : '');

        return $this->reponse($request, $doctorant, $texte, ['informes' => $nombre, 'sans_email' => $sansEmail]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function reponse(Request $request, Doctorant $doctorant, string $message, array $extra = []): JsonResponse
    {
        $doctorant->load(['passages.seance', 'passages.intervenants', 'commissionLecture.equipeAccueil']);

        return response()->json([
            'data' => (new DoctorantResource($doctorant))->resolve($request)['these'] ?? null,
            'message' => $message,
            ...$extra,
        ]);
    }
}
