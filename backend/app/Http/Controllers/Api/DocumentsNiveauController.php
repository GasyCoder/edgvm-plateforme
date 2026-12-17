<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Doctorant;
use App\Models\Seance;
use App\Support\ListeDoctorants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Menu « Documents » d'un doctorant : les programmes des séances de son niveau et la liste des doctorants du même niveau.
 */
class DocumentsNiveauController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $doctorant = $this->doctorant($request);
        $niveau = $doctorant->niveauFiltre();
        $nombre = $niveau ? $this->memeNiveau($doctorant)->count() : 0;

        $seances = Seance::query()->auProgrammeDe($doctorant)
            ->with(['passages' => fn ($q) => $q->orderBy('debut')])
            ->orderBy('date')->orderBy('heure_debut')->get();

        return response()->json(['data' => [
            'niveau' => $niveau,
            'liste' => $nombre > 0 ? ['titre' => ListeDoctorants::titreNiveau($doctorant->niveauConnu(), $doctorant->parcoursActuel()), 'nombre' => $nombre, 'url' => '/telechargements/liste-de-mon-niveau.pdf'] : null,
            'programmes' => $seances->map(function (Seance $seance) use ($doctorant): array {
                $mien = $seance->passages->firstWhere('doctorant_id', $doctorant->id);

                return [
                    'id' => $seance->id,
                    'titre' => $seance->titre,
                    'type_libelle' => $seance->type->libelle(),
                    'date' => $seance->date->toDateString(),
                    'passee' => $seance->date->lt(today()),
                    'heure_debut' => $seance->passages->min('debut')->format('H:i'),
                    'heure_fin' => $seance->passages->max('fin')->format('H:i'),
                    'lieu' => $seance->lieu,
                    'passages' => $seance->passages->count(),
                    'mon_heure' => $mien?->debut->format('H:i'),
                    'url' => "/telechargements/seances/{$seance->id}/programme.pdf",
                ];
            })->values(),
        ]]);
    }

    /** Liste nominative de son niveau, en PDF : nom, équipe, thème et encadrants, jamais de coordonnées. */
    public function liste(Request $request): Response
    {
        $doctorant = $this->doctorant($request);
        abort_if($doctorant->niveauFiltre() === null, 404, 'Aucune inscription connue.');

        $liste = ListeDoctorants::pour($this->memeNiveau($doctorant)->with(ListeDoctorants::RELATIONS)->get(), ListeDoctorants::titreNiveau($doctorant->niveauConnu(), $doctorant->parcoursActuel()));
        abort_if($liste->lignes()->isEmpty(), 404, 'Aucune personne dans cette liste.');
        @set_time_limit(180);

        return response($liste->pdf(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$liste->nomFichier('pdf').'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function doctorant(Request $request): Doctorant
    {
        $doctorant = $request->user()->estDoctorant() ? $request->user()->doctorant : null;
        abort_if($doctorant === null || $doctorant->estCandidat(), 403);

        return $doctorant;
    }

    /**
     * Doctorants actifs du même niveau et du même parcours (nouveaux ou anciens), sans ceux qui ont demandé à ne pas figurer dans l'annuaire.
     *
     * @return Builder<Doctorant>
     */
    private function memeNiveau(Doctorant $doctorant): Builder
    {
        /* Nouveaux et anciens du même niveau ne se mélangent pas : un nouveau D2 ne voit que les nouveaux D2 */
        return Doctorant::query()->duNiveauDe($doctorant)->parcours($doctorant->parcoursActuel())
            ->where(fn (Builder $q) => $q->where('visible_annuaire', true)->orWhere('doctorants.id', $doctorant->id));
    }
}
