<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reglage;
use App\Support\Encadrements;
use App\Support\FichierExcel;
use App\Support\JournalSecurite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Directeurs de thèse et nombre de doctorants qu'ils encadrent, comparé à la limite de l'École (administration seulement).
 */
class EncadrementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->estSuperAdmin(), 403);
        $liste = Encadrements::liste();

        return response()->json([
            'data' => $liste,
            'meta' => [
                'limite' => Encadrements::limite(),
                'co_direction' => Encadrements::poidsCoDirection() == (int) Encadrements::poidsCoDirection() ? (int) Encadrements::poidsCoDirection() : Encadrements::poidsCoDirection(),
                'sans_directeur' => Encadrements::sansDirecteur(),
                'compteurs' => ['tous' => $liste->count(), ...collect(array_keys(Encadrements::ETATS))->mapWithKeys(fn (string $etat): array => [$etat => $liste->where('etat', $etat)->count()])->all()],
            ],
        ]);
    }

    /**
     * Avertissement avant de choisir un directeur dans un dossier ou d'admettre des candidats.
     */
    public function verifier(Request $request): JsonResponse
    {
        abort_unless($request->user()->estSuperAdmin(), 403);
        $donnees = $request->validate([
            'nom' => ['nullable', 'string', 'max:190'],
            'sauf' => ['nullable', 'string', 'max:64'],
            'doctorants' => ['nullable', 'array', 'max:200'],
            'doctorants.*' => ['string', 'max:64'],
        ]);

        return response()->json(['data' => Encadrements::verifier($donnees['nom'] ?? null, $donnees['sauf'] ?? null, $donnees['doctorants'] ?? [])]);
    }

    public function reglages(Request $request): JsonResponse
    {
        abort_unless($request->user()->estSuperAdmin(), 403);
        $donnees = $request->validate(
            ['limite' => ['required', 'integer', 'min:1', 'max:100'], 'co_direction' => ['required', 'numeric', 'in:0,0.5,1']],
            ['limite.*' => 'La limite est un nombre de doctorants, de 1 à 100.', 'co_direction.*' => 'Une co-direction compte pour 0, la moitié ou 1.'],
        );
        Reglage::definir('encadrement.limite', (string) $donnees['limite']);
        Reglage::definir('encadrement.co_direction', (string) (float) $donnees['co_direction']);
        JournalSecurite::noter('encadrement.reglages', $donnees);

        return response()->json(['message' => 'Limite enregistrée : '.$donnees['limite'].' doctorants par directeur.']);
    }

    /**
     * Liste en PDF (à imprimer, QR code de vérification) ou en Excel, avec l'onglet et la recherche de la page.
     */
    public function exporter(Request $request, string $format): Response|StreamedResponse
    {
        abort_unless($request->user()->estSuperAdmin(), 403);
        $etat = $request->string('etat')->toString() ?: null;
        $recherche = $request->string('recherche')->toString() ?: null;
        $nom = 'directeurs-de-these-'.now()->format('Y-m-d');

        if ($format === 'pdf') {
            return response(Encadrements::pdf($etat, $recherche), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$nom.'.pdf"',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        return FichierExcel::telecharger($nom.'.xlsx', [
            'Directeur de thèse', 'Équipe', 'D1', 'D2', 'D3', 'Dérogation', 'Sans inscription', 'Direction', 'Co-direction', 'Co-encadrement', 'Charge', 'Limite', 'Places restantes', 'État', 'Candidats',
        ], Encadrements::filtree($etat, $recherche)->map(fn (array $e): array => [
            $e['nom'], $e['equipe'] ?? '', $e['niveaux']['D1'], $e['niveaux']['D2'], $e['niveaux']['D3'], $e['niveaux']['Dérogation'], $e['niveaux']['Autre'],
            $e['direction'], $e['co_direction'], $e['co_encadrement'], $e['charge'], $e['limite'], $e['places'], Encadrements::ETATS[$e['etat']], $e['candidats'],
        ]), 'Directeurs de thèse');
    }
}
