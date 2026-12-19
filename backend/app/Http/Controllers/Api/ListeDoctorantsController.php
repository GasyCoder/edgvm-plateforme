<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListeDoctorantsRequest;
use App\Models\Doctorant;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use App\Support\FichierExcel;
use App\Support\FichierWord;
use App\Support\ListeDoctorants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Liste nominative à imprimer (PDF, Word ou Excel) : filtres de la page Doctorants ou Candidats, personnes choisies, séance, ou séances évaluées.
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

        if ($format === 'docx') {
            return FichierWord::envoyer($liste->word(), $liste->nomFichier('docx'));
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
        $colonnes = $request->validated('colonnes');

        if ($request->filled('seance')) {
            return ListeDoctorants::deSeance(Seance::query()->findOrFail($request->integer('seance')), $request->validated('titre'), $ordre, $colonnes);
        }

        if ($request->filled('evaluations')) {
            $evaluations = ProcesVerbal::query()->desSeances($request->validated('evaluations'))
                ->when($request->filled('niveaux'), fn (Builder $q) => $q->whereIn('niveau', $request->validated('niveaux')))
                ->with(['passage.seance', 'doctorant.user', ...array_map(fn (string $relation): string => 'doctorant.'.$relation, ListeDoctorants::RELATIONS)])
                ->get();

            return ListeDoctorants::deEvaluations($evaluations, $request->validated('titre'), $ordre, $colonnes);
        }

        $personnes = match (true) {
            $request->filled('ids') => Doctorant::query()->whereIn('uuid', $request->validated('ids')),
            $request->candidats() => CandidatController::requete($request, $request->input('etat')),
            default => DoctorantController::requeteFiltree($request),
        };

        /* Niveau choisi avec « Nouveau », « Ancien » ou un détail des anciens (cartes de la page Doctorants) : le titre le dit */
        $titre = $request->validated('titre');
        if (blank($titre) && ! $request->filled('ids') && ! $request->candidats() && $request->filled('niveau') && in_array($request->input('parcours'), ListeDoctorants::PARCOURS, true)) {
            $titre = ListeDoctorants::titreNiveau((string) $request->input('niveau'), (string) $request->input('parcours'));
        }

        return ListeDoctorants::pour($personnes->with([...ListeDoctorants::RELATIONS, 'user'])->get(), $titre, $ordre, colonnes: $colonnes);
    }
}
