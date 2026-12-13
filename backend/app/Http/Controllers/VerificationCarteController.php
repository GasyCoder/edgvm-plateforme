<?php

namespace App\Http\Controllers;

use App\Models\Doctorant;
use App\Support\CarteDoctorat;
use Illuminate\Http\Response;

/**
 * Page publique de vérification d'une carte de doctorat (QR code imprimé) : le nom et le numéro déjà lisibles sur la carte,
 * et si elle prouve une inscription cette année. Jamais le niveau, la naissance, l'adresse ni la raison d'un refus.
 */
class VerificationCarteController extends Controller
{
    public function __invoke(string $code): Response
    {
        $doctorant = Doctorant::query()->with(['equipeAccueil', 'inscriptionCourante.anneeUniversitaire'])->where('code_carte', $code)->first();

        return response()->view('verification.carte', [
            'doctorant' => $doctorant,
            'etat' => $doctorant ? CarteDoctorat::etat($doctorant) : null,
        ], $doctorant ? 200 : 404);
    }
}
