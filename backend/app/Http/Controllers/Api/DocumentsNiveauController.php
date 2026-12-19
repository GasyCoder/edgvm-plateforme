<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatutDoctorant;
use App\Http\Controllers\Controller;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\Seance;
use App\Support\DemandeDerogation;
use App\Support\FicheInscription;
use App\Support\FormulaireComite;
use App\Support\ListeDoctorants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Menu « Documents » d'un doctorant : sa fiche d'inscription, sa demande de dérogation, son formulaire du comité de suivi, les programmes des séances de son niveau (à venir, ou terminées : archives) et la liste des doctorants du même niveau.
 */
class DocumentsNiveauController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $doctorant = $this->doctorant($request);
        $niveau = $doctorant->niveauFiltre();
        $nombre = $niveau ? $this->memeNiveau($doctorant)->count() : 0;

        $seances = Seance::query()->auProgrammeDe($doctorant)
            ->with(['passages' => fn ($q) => $q->orderBy('debut'), 'anneeUniversitaire'])
            ->orderBy('date')->orderBy('heure_debut')->get();

        return response()->json(['data' => [
            'niveau' => $niveau,
            'fiche' => $this->fiche($doctorant),
            /* Demande de dérogation : pour un doctorant en dérogation seulement, toujours disponible */
            'derogation' => DemandeDerogation::de($doctorant) ? ['annee' => AnneeUniversitaire::courante()?->libelle, 'url' => "/telechargements/doctorants/{$doctorant->uuid}/demande-derogation.pdf"] : null,
            'comite' => $this->comite($doctorant),
            'liste' => $nombre > 0 ? ['titre' => ListeDoctorants::titreNiveau($doctorant->niveauConnu(), $doctorant->parcoursActuel()), 'nombre' => $nombre, 'url' => '/telechargements/liste-de-mon-niveau.pdf'] : null,
            'programmes' => $seances->map(function (Seance $seance) use ($doctorant): array {
                $mien = $seance->passages->firstWhere('doctorant_id', $doctorant->id);

                return [
                    'id' => $seance->id,
                    'titre' => $seance->titre,
                    'type_libelle' => $seance->type->libelle(),
                    'date' => $seance->date->toDateString(),
                    /* Terminée : rangée dans les archives, par année universitaire */
                    'passee' => $seance->estTerminee(),
                    'annee' => $seance->anneeUniversitaire?->libelle,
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

    /**
     * Sa fiche d'inscription, la seule qu'il peut ouvrir. Null si l'École ne la propose pas ; sans `url`, son inscription
     * n'est pas encore ouverte (rien ne dit pourquoi : un résultat pas encore envoyé reste secret).
     *
     * @return ?array<string, mixed>
     */
    private function fiche(Doctorant $doctorant): ?array
    {
        if (! FicheInscription::proposee() || $doctorant->statut !== StatutDoctorant::Actif) {
            return null;
        }
        $fiche = FicheInscription::de($doctorant);

        return [
            'annee' => $fiche?->anneeLibelle() ?? AnneeUniversitaire::courante()?->libelle,
            'niveau_libelle' => $fiche?->niveauLibelle(),
            /* Première année : fiche vierge, à remplir par le doctorant */
            'vierge' => (bool) $fiche?->estVierge(),
            'manques' => $fiche?->manques() ?? [],
            'pieces' => $fiche?->piecesAFournir() ?? [],
            'date_limite' => FicheInscription::dateLimite()?->toDateString(),
            'url' => $fiche ? "/telechargements/doctorants/{$doctorant->uuid}/fiche-inscription.pdf" : null,
        ];
    }

    /**
     * Son formulaire du comité de suivi (proposition en première année, sinon le rapport de son rendez-vous), si l'École le propose.
     *
     * @return ?array{titre: string, moment: string, pages: int, url: string}
     */
    private function comite(Doctorant $doctorant): ?array
    {
        $type = FormulaireComite::propose() ? FormulaireComite::de($doctorant)?->type() : null;

        return $type === null ? null : [
            'titre' => $type->document().($type->estRapport() ? ', '.$type->court() : ''),
            'moment' => Str::ucfirst($type->moment()),
            'pages' => $type->pages(),
            'url' => "/telechargements/doctorants/{$doctorant->uuid}/formulaire-comite.pdf",
        ];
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
