<?php

namespace App\Http\Controllers\Api;

use App\Actions\AnalyserImportMembresEquipe;
use App\Enums\FonctionMembre;
use App\Http\Controllers\Controller;
use App\Models\MembreEquipe;
use App\Support\FichierCsv;
use App\Support\FichierExcel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export des membres d'équipe (filtres de la liste appliqués, Excel ou CSV) et import en masse (CSV, vérification d'abord).
 */
class ImportExportMembresEquipeController extends Controller
{
    public function exporter(Request $request, string $format): StreamedResponse
    {
        $this->authorize('viewAny', MembreEquipe::class);

        $lignes = MembreEquipeController::requeteFiltree($request)->with('equipeAccueil')->get()
            ->map(fn (MembreEquipe $membre): array => [
                $membre->titre,
                $membre->nom,
                $membre->fonction->libelle(),
                $membre->equipeAccueil?->sigle,
                $membre->specialite,
                $membre->etablissement,
                $membre->email,
                $membre->telephone,
            ]);
        $nom = 'membres-equipe-edgvm-'.now()->format('Y-m-d');

        return $format === 'csv'
            ? FichierCsv::telecharger($nom.'.csv', AnalyserImportMembresEquipe::ENTETES_MODELE, $lignes)
            : FichierExcel::telecharger($nom.'.xlsx', AnalyserImportMembresEquipe::ENTETES_MODELE, $lignes, "Membres d'équipe");
    }

    public function modele(Request $request): StreamedResponse
    {
        $this->authorize('create', MembreEquipe::class);

        return FichierCsv::telecharger('modele-import-membres-equipe.csv', AnalyserImportMembresEquipe::ENTETES_MODELE, [
            ['Pr', 'RAKOTO Jean', 'Encadrant', 'EAD 1', 'Biochimie', 'Université de Mahajanga', 'jean.rakoto@exemple.mg', '034 12 345 67'],
            ['Dr', 'RABE Hery', 'Membre', '', 'Écologie', 'Université d\'Antananarivo', 'hery.rabe@exemple.mg', ''],
        ]);
    }

    /**
     * Avec « simulation », rien n'est enregistré : la réponse liste les lignes valides et les erreurs.
     * Sinon, les lignes valides créent une personne ou mettent à jour celle qui existe déjà.
     */
    public function importer(Request $request, AnalyserImportMembresEquipe $analyser): JsonResponse
    {
        $this->authorize('create', MembreEquipe::class);
        $request->validate(
            ['fichier' => ['required', 'file', 'mimes:csv,txt', 'max:2048'], 'simulation' => ['boolean']],
            ['fichier.mimes' => 'Le fichier doit être au format CSV (Excel : Enregistrer sous, CSV UTF-8).', 'fichier.max' => 'Le fichier ne doit pas dépasser 2 Mo.'],
            ['fichier' => 'fichier'],
        );

        $analyse = $analyser($request->file('fichier')->getRealPath());

        if ($analyse['erreur_fichier']) {
            return response()->json(['message' => $analyse['erreur_fichier'], 'errors' => ['fichier' => [$analyse['erreur_fichier']]]], 422);
        }

        $valides = array_values(array_filter($analyse['lignes'], fn (array $ligne) => $ligne['erreurs'] === []));
        $enErreur = array_values(array_filter($analyse['lignes'], fn (array $ligne) => $ligne['erreurs'] !== []));
        $simulation = $request->boolean('simulation');
        $crees = 0;
        $misAJour = 0;

        if (! $simulation) {
            DB::transaction(function () use ($valides, &$crees, &$misAJour): void {
                foreach ($valides as $ligne) {
                    $remplies = array_filter($ligne['donnees'], fn (mixed $valeur) => $valeur !== null);

                    if ($ligne['existant'] !== null) {
                        $ligne['existant']->update($remplies);
                        $misAJour++;
                    } else {
                        MembreEquipe::query()->create(['fonction' => FonctionMembre::Membre->value, ...$remplies]);
                        $crees++;
                    }
                }
            });
        }

        return response()->json(['data' => [
            'simulation' => $simulation,
            'total' => count($analyse['lignes']),
            'valides' => count($valides),
            'a_creer' => count(array_filter($valides, fn (array $ligne) => $ligne['existant'] === null)),
            'a_mettre_a_jour' => count(array_filter($valides, fn (array $ligne) => $ligne['existant'] !== null)),
            'crees' => $crees,
            'mis_a_jour' => $misAJour,
            'apercu' => array_map(fn (array $ligne) => [
                'ligne' => $ligne['ligne'],
                'libelle' => $ligne['libelle'],
                'email' => $ligne['donnees']['email'],
                'action' => $ligne['existant'] !== null ? 'mise_a_jour' : 'creation',
            ], array_slice($valides, 0, 50)),
            'erreurs' => array_map(fn (array $ligne) => [
                'ligne' => $ligne['ligne'],
                'libelle' => $ligne['libelle'],
                'erreurs' => $ligne['erreurs'],
            ], $enErreur),
        ]]);
    }
}
