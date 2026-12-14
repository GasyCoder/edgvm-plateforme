<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListeDoctorantsRequest;
use App\Models\Doctorant;
use App\Models\Seance;
use App\Support\FichierExcel;
use App\Support\ListeDoctorants;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Liste nominative à imprimer (PDF ou Excel) : filtres de la page Doctorants ou Candidats, personnes choisies, ou séance.
 */
class ListeDoctorantsController extends Controller
{
    public function __invoke(ListeDoctorantsRequest $request, string $format): Response|StreamedResponse
    {
        $liste = $this->liste($request);
        abort_if($liste->lignes()->isEmpty(), 404, 'Aucune personne dans cette liste.');
        /* Plusieurs centaines de lignes dépassent les 30 s par défaut sur un petit serveur. */
        @set_time_limit(180);

        if ($format === 'xlsx') {
            return FichierExcel::envoyer($liste->excel(), $liste->nomFichier('xlsx'));
        }

        return response($liste->pdf(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$liste->nomFichier('pdf').'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function liste(ListeDoctorantsRequest $request): ListeDoctorants
    {
        $ordre = $request->validated('ordre') ?? 'nom';

        if ($request->filled('seance')) {
            $passages = Seance::query()->findOrFail($request->integer('seance'))->passages()
                ->with(array_map(fn (string $relation): string => 'doctorant.'.$relation, ListeDoctorants::RELATIONS))->orderBy('debut')->get();

            return ListeDoctorants::pour($passages->pluck('doctorant'), $request->validated('titre'), $ordre, $passages->pluck('sujet', 'doctorant_id')->all());
        }

        $personnes = match (true) {
            $request->filled('ids') => Doctorant::query()->whereIn('uuid', $request->validated('ids')),
            $request->candidats() => CandidatController::requete($request, $request->input('etat')),
            default => DoctorantController::requeteFiltree($request),
        };

        return ListeDoctorants::pour($personnes->with(ListeDoctorants::RELATIONS)->get(), $request->validated('titre'), $ordre);
    }
}
