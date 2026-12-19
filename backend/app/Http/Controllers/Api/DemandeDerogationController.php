<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Doctorant;
use App\Models\DocumentEcole;
use App\Support\DemandeDerogation;
use App\Support\FichierWord;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Demande de dérogation remplie avec le dossier, en PDF ou en Word : le doctorant en dérogation ouvre la sienne dans son menu
 * « Documents », l'administration celle de chacun, ou le modèle vierge.
 */
class DemandeDerogationController extends Controller
{
    public function une(Doctorant $doctorant, string $format): Response|StreamedResponse
    {
        $this->authorize('viewDonneesPersonnelles', $doctorant);
        $demande = DemandeDerogation::de($doctorant);
        abort_if($demande === null, 404, 'Ce dossier n\'est pas en dérogation.');

        return $this->document($demande, $format);
    }

    /** Sans nom, à remplir entièrement : administration seulement. */
    public function vierge(string $format): Response|StreamedResponse
    {
        $this->authorize('create', DocumentEcole::class);

        return $this->document(DemandeDerogation::vierge(), $format);
    }

    private function document(DemandeDerogation $demande, string $format): Response|StreamedResponse
    {
        if ($format === 'docx') {
            return FichierWord::envoyer($demande->word(), $demande->nomFichier($format));
        }

        return response($demande->pdf(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$demande->nomFichier($format).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
