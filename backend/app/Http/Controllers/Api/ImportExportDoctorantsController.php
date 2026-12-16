<?php

namespace App\Http\Controllers\Api;

use App\Actions\AnalyserImportDoctorants;
use App\Actions\AnalyserMiseAJourDoctorants;
use App\Actions\CreerDoctorant;
use App\Anomalies\ControleAnomalies;
use App\Http\Controllers\Controller;
use App\Models\AnneeUniversitaire;
use App\Models\Anomalie;
use App\Models\Doctorant;
use App\Support\FichierCsv;
use App\Support\FichierExcel;
use App\Support\ListeMinistere;
use App\Support\SituationFinanciere;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export de la liste (filtres appliqués, Excel ou CSV) et import en masse des doctorants (fichier CSV, simulation d'abord).
 */
class ImportExportDoctorantsController extends Controller
{
    /**
     * Les membres d'équipe exportent leurs doctorants sans les données personnelles ni les montants.
     */
    public function exporter(Request $request): StreamedResponse
    {
        [$entetes, $lignes] = $this->donneesExport($request);

        return FichierCsv::telecharger('doctorants-edgvm-'.now()->format('Y-m-d').'.csv', $entetes, $lignes);
    }

    public function exporterExcel(Request $request): StreamedResponse
    {
        [$entetes, $lignes] = $this->donneesExport($request);

        return FichierExcel::telecharger('doctorants-edgvm-'.now()->format('Y-m-d').'.xlsx', $entetes, $lignes, 'Doctorants');
    }

    /**
     * Liste du Ministère d'une année, au format du canevas (une feuille par niveau et par équipe).
     */
    public function exporterMinistere(Request $request): StreamedResponse
    {
        $this->authorize('create', Doctorant::class);
        $request->validate(['annee' => ['required', 'integer', Rule::exists('annees_universitaires', 'id')]]);
        $annee = AnneeUniversitaire::query()->findOrFail($request->integer('annee'));

        return FichierExcel::envoyer(FichierExcel::ecrireClasseur(ListeMinistere::feuilles($annee)), "liste-ministere-{$annee->libelle}.xlsx");
    }

    /**
     * En-têtes et lignes de l'export, filtres de la liste appliqués.
     *
     * @return array{0: array<int, string>, 1: Collection<int, array<int, mixed>>}
     */
    private function donneesExport(Request $request): array
    {
        $this->authorize('viewAny', Doctorant::class);
        $complet = $request->user()->estSuperAdmin();
        $annee = AnneeUniversitaire::courante();

        $doctorants = SituationFinanciere::avecTotaux(DoctorantController::requeteFiltree($request))
            ->when($request->filled('ids'), fn ($requete) => $requete->whereIn('uuid', (array) $request->input('ids')))
            ->get();

        $entetes = ['Matricule', 'Nom', 'Prénoms', 'Genre', 'E-mail', 'Téléphone', 'Équipe', 'Sujet de thèse', 'Boursier', 'Statut', 'Niveau '.($annee?->libelle ?? ''), 'Inscription'];
        if ($complet) {
            array_splice($entetes, 4, 0, ['Date de naissance', 'Lieu de naissance', 'Nationalité', 'CIN ou passeport', 'Adresse', 'Diplôme', 'Université de délivrance']);
            array_push($entetes, 'Dû (Ar)', 'Payé (Ar)', 'Reste (Ar)', 'Paiement');
        }

        $lignes = $doctorants->map(function (Doctorant $doctorant) use ($complet): array {
            $inscription = $doctorant->inscriptionCourante;
            $ligne = [
                $doctorant->matricule,
                mb_strtoupper($doctorant->nom),
                $doctorant->prenoms,
                $doctorant->genre,
                $doctorant->user->email,
                $doctorant->user->telephone,
                $doctorant->equipeAccueil?->sigle,
                $doctorant->sujet_these,
                $doctorant->est_boursier ? 'Oui' : 'Non',
                $doctorant->statut->libelle(),
                $inscription?->niveauAffiche(),
                $inscription?->statut->libelle() ?? 'Non inscrit',
            ];

            if ($complet) {
                array_splice($ligne, 4, 0, [
                    $doctorant->date_naissance?->format('d/m/Y'),
                    $doctorant->lieu_naissance,
                    $doctorant->nationalite,
                    $doctorant->numero_piece,
                    $doctorant->adresse,
                    $doctorant->diplome,
                    $doctorant->universite_diplome,
                ]);
                $situation = SituationFinanciere::pour($doctorant);
                array_push($ligne, $situation['du'], $situation['paye'], $situation['reste'], $situation['statut_libelle']);
            }

            return $ligne;
        });

        return [$entetes, $lignes];
    }

    public function modele(Request $request): StreamedResponse
    {
        $this->authorize('create', Doctorant::class);

        return FichierCsv::telecharger('modele-import-doctorants.csv', [
            'Nom', 'Prénoms', 'Genre', 'Date de naissance', 'Lieu de naissance', 'Nationalité', 'CIN ou passeport', 'Adresse', 'Diplôme', 'Université de délivrance',
            'E-mail', 'Téléphone', 'Équipe', 'Sujet de thèse', 'Directeur de thèse', 'Co-directeur', 'Boursier', 'Matricule', 'Niveau',
        ], [[
            'RAKOTO', 'Jean Marie', 'M', '25/03/1990', 'Mahajanga', 'Malagasy', '401011012345', 'Lot II A 12 Mahajanga', 'Master 2', 'Université de Mahajanga',
            'jean.rakoto@exemple.mg', '034 12 345 67', 'EAD 1', 'Sujet de la thèse', 'Pr RABE Hery', '', 'Non', '', 'D1',
        ]]);
    }

    /**
     * Modèle d'import des candidats : sans niveau ni matricule (attribués à l'admission).
     */
    public function modeleCandidats(Request $request): StreamedResponse
    {
        $this->authorize('create', Doctorant::class);

        return FichierCsv::telecharger('modele-import-candidats.csv', [
            'Nom', 'Prénoms', 'Genre', 'Date de naissance', 'Lieu de naissance', 'Nationalité', 'CIN ou passeport', 'Adresse', 'Diplôme', 'Université de délivrance',
            'E-mail', 'Téléphone', 'Équipe', 'Sujet de thèse', 'Directeur de thèse', 'Co-directeur', 'Boursier',
        ], [[
            'RAKOTO', 'Jean Marie', 'M', '25/03/1990', 'Mahajanga', 'Malagasy', '401011012345', 'Lot II A 12 Mahajanga', 'Master 2', 'Université de Mahajanga',
            'jean.rakoto@exemple.mg', '034 12 345 67', 'EAD 1', 'Projet de thèse', 'Pr RABE Hery', '', 'Non',
        ]]);
    }

    /**
     * Avec « simulation », rien n'est enregistré : la réponse liste les lignes valides et les erreurs.
     * Sinon, seules les lignes valides sont importées.
     * Avec « mise_a_jour », les lignes complètent des dossiers existants (retrouvés par e-mail) au lieu d'en créer.
     */
    public function importer(Request $request, AnalyserImportDoctorants $analyser, CreerDoctorant $creerDoctorant, AnalyserMiseAJourDoctorants $miseAJour): JsonResponse
    {
        $this->authorize('create', Doctorant::class);
        /* Environ 0,2 s par doctorant (compte, mot de passe haché, dossier, inscription) : 1000 lignes dépassent les 30 s par défaut. */
        @set_time_limit(600);
        $request->validate(
            [
                'fichier' => ['required', 'file', 'mimes:csv,txt', 'max:2048'], 'simulation' => ['boolean'], 'envoyer_invitation' => ['boolean'], 'candidats' => ['boolean'],
                'annee_universitaire_id' => ['nullable', 'integer', Rule::exists('annees_universitaires', 'id')], 'sans_frais' => ['boolean'], 'mise_a_jour' => ['boolean'],
            ],
            ['fichier.mimes' => 'Le fichier doit être au format CSV (Excel : Enregistrer sous, CSV UTF-8).', 'fichier.max' => 'Le fichier ne doit pas dépasser 2 Mo.'],
            ['fichier' => 'fichier'],
        );

        if ($request->boolean('mise_a_jour')) {
            return $this->mettreAJour($request, $miseAJour);
        }

        $candidats = $request->boolean('candidats');
        $annee = $request->filled('annee_universitaire_id') ? AnneeUniversitaire::query()->find($request->integer('annee_universitaire_id')) : null;
        $analyse = $analyser($request->file('fichier')->getRealPath(), $candidats, $annee);

        if ($analyse['erreur_fichier']) {
            return response()->json(['message' => $analyse['erreur_fichier'], 'errors' => ['fichier' => [$analyse['erreur_fichier']]]], 422);
        }

        $valides = array_values(array_filter($analyse['lignes'], fn (array $ligne) => $ligne['erreurs'] === []));
        $enErreur = array_values(array_filter($analyse['lignes'], fn (array $ligne) => $ligne['erreurs'] !== []));
        $crees = 0;
        $anomalies = 0;

        if (! $request->boolean('simulation')) {
            $avant = (int) Anomalie::query()->max('id');
            /* Les contrôles d'anomalies tournent une fois par dossier, à la fin, et non à chaque enregistrement. */
            $importes = ControleAnomalies::suspendre(fn () => array_map(
                fn (array $ligne) => $creerDoctorant($ligne['donnees'], ! $candidats && $request->boolean('envoyer_invitation'), avecFrais: ! $request->boolean('sans_frais')),
                $valides,
            ));
            foreach ($importes as $doctorant) {
                app(ControleAnomalies::class)->controler($doctorant->fresh());
            }
            $crees = count($importes);
            $anomalies = Anomalie::query()->where('id', '>', $avant)->aTraiter()->count();
        }

        return response()->json(['data' => [
            'simulation' => $request->boolean('simulation'),
            'total' => count($analyse['lignes']),
            'valides' => count($valides),
            'crees' => $crees,
            'anomalies' => $anomalies,
            'introuvables' => [],
            'apercu' => array_map(fn (array $ligne) => [
                'ligne' => $ligne['ligne'],
                'libelle' => $ligne['libelle'],
                'email' => $ligne['donnees']['email'] ?? null,
                'niveau' => $ligne['donnees']['inscription']['niveau'] ?? null,
            ], array_slice($valides, 0, 50)),
            'erreurs' => array_map(fn (array $ligne) => [
                'ligne' => $ligne['ligne'],
                'libelle' => $ligne['libelle'],
                'erreurs' => $ligne['erreurs'],
            ], $enErreur),
        ]]);
    }

    /**
     * Complète des dossiers existants : même rapport que l'import, « crees » compte les dossiers mis à jour.
     */
    private function mettreAJour(Request $request, AnalyserMiseAJourDoctorants $miseAJour): JsonResponse
    {
        $analyse = $miseAJour($request->file('fichier')->getRealPath());

        if ($analyse['erreur_fichier']) {
            return response()->json(['message' => $analyse['erreur_fichier'], 'errors' => ['fichier' => [$analyse['erreur_fichier']]]], 422);
        }

        $valides = array_values(array_filter($analyse['lignes'], fn (array $ligne) => $ligne['erreurs'] === []));
        $enErreur = array_values(array_filter($analyse['lignes'], fn (array $ligne) => $ligne['erreurs'] !== []));
        $resultat = $request->boolean('simulation')
            ? ['mis_a_jour' => 0, 'anomalies' => 0]
            : $miseAJour->enregistrer($analyse, $request->file('fichier')->getClientOriginalName());

        return response()->json(['data' => [
            'simulation' => $request->boolean('simulation'),
            'total' => count($analyse['lignes']) + count($analyse['introuvables']),
            'valides' => count($valides),
            'crees' => $resultat['mis_a_jour'],
            'anomalies' => $resultat['anomalies'],
            'introuvables' => array_map(fn (array $ligne) => ['ligne' => $ligne['ligne'], 'libelle' => $ligne['libelle']], $analyse['introuvables']),
            'apercu' => array_map(fn (array $ligne) => [
                'ligne' => $ligne['ligne'],
                'libelle' => $ligne['libelle'],
                'email' => $ligne['doctorant']?->user->email,
                'niveau' => null,
            ], array_slice($valides, 0, 50)),
            'erreurs' => array_map(fn (array $ligne) => [
                'ligne' => $ligne['ligne'],
                'libelle' => $ligne['libelle'],
                'erreurs' => $ligne['erreurs'],
            ], $enErreur),
        ]]);
    }
}
