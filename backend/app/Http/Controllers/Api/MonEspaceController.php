<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatutSeance;
use App\Http\Controllers\Controller;
use App\Models\Acte;
use App\Models\DemandeDocument;
use App\Models\DocumentEcole;
use App\Models\Passage;
use App\Models\Seance;
use App\Support\DemandeDerogation;
use App\Support\FicheInscription;
use App\Support\FormulaireComite;
use App\Support\SituationFinanciere;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Accueil du doctorant : un résumé par tuile (paiements, séances, actes, documents...) en un seul appel,
 * et le guide de bienvenue vu une fois.
 */
class MonEspaceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->estDoctorant(), 403);

        $doctorant = $user->doctorant()->with(['equipeAccueil', 'inscriptionCourante.anneeUniversitaire', 'derniereInscription.anneeUniversitaire'])->first();
        abort_if($doctorant === null, 404, 'Votre dossier n\'est pas encore relié à votre compte.');

        $seances = Seance::query()
            ->visiblesPour($user)
            ->where('statut', '!=', StatutSeance::Annulee->value)
            ->whereDate('date', '>=', today())
            ->orderBy('date')
            ->orderBy('heure_debut')
            ->get();
        $prochaine = $seances->first();
        $passage = $prochaine ? Passage::query()->where('seance_id', $prochaine->id)->where('doctorant_id', $doctorant->id)->first() : null;

        $actes = Acte::query()->visiblesPour($user)->where('doctorant_id', $doctorant->id);
        $dernierActe = (clone $actes)->latest('delivre_le')->first(['titre', 'delivre_le']);
        $inscription = $doctorant->inscriptionConnue();
        $evaluation = $doctorant->procesVerbaux()->with('passage.seance')->first();

        return response()->json(['data' => [
            'doctorant' => [
                'id' => $doctorant->uuid,
                'nom_complet' => $doctorant->nomComplet(),
                'matricule' => $doctorant->matricule,
                'statut' => $doctorant->statut->value,
                'statut_libelle' => $doctorant->statut->libelle(),
                'equipe' => $doctorant->equipeAccueil?->sigle,
                'sujet_these' => $doctorant->sujet_these,
                'niveau' => $inscription ? ($inscription->est_derogation ? 'Dérogation' : $inscription->niveau->value) : null,
                'annee' => $inscription?->anneeUniversitaire?->libelle,
                /* Évalué, résultat pas encore envoyé : « Résultats en cours », admis ou non */
                'resultat_en_cours' => $evaluation !== null && ! $evaluation->resultatAnnonce(),
            ],
            'paiements' => SituationFinanciere::pour($doctorant),
            'seances' => [
                'a_venir' => $seances->count(),
                'prochaine' => $prochaine ? [
                    'id' => $prochaine->id,
                    'intitule' => $prochaine->intitule(),
                    'date' => $prochaine->date->toDateString(),
                    'heure' => $passage?->debut->format('H:i') ?? substr((string) $prochaine->heure_debut, 0, 5),
                    'lieu' => $prochaine->lieu,
                    'mon_passage' => $passage !== null,
                ] : null,
            ],
            'actes' => [
                'valides' => $actes->count(),
                'dernier' => $dernierActe ? ['titre' => $dernierActe->titre, 'delivre_le' => $dernierActe->delivre_le->toDateString()] : null,
            ],
            /* Dernière évaluation dont le résultat n'est pas encore notifié (ou en cours de correction) */
            'evaluation_en_attente' => $evaluation && ! $evaluation->resultatAnnonce() ? [
                'intitule' => $evaluation->passage?->seance->intitule(),
                'date' => $evaluation->evalue_le->toDateString(),
            ] : null,
            'demandes_en_cours' => DemandeDocument::query()->ouvertes()->where('doctorant_id', $doctorant->id)->count(),
            'versements_en_cours' => $doctorant->declarationsVersements()->enAttente()->count(),
            'documents' => DocumentEcole::pourDoctorant($doctorant)->whereNull('archive_le')->count() + (FicheInscription::proposee() && FicheInscription::de($doctorant) ? 1 : 0) + (FormulaireComite::propose() && FormulaireComite::de($doctorant) ? 1 : 0) + (DemandeDerogation::de($doctorant) ? 1 : 0),
            'notifications_non_lues' => $user->unreadNotifications()->count(),
        ]]);
    }

    /**
     * Le guide de bienvenue a été vu (ou passé) : il ne revient plus, sur aucun appareil.
     */
    public function guideVu(Request $request): Response
    {
        $request->user()->forceFill(['guide_vu_le' => now()])->save();

        return response()->noContent();
    }
}
