<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Doctorant;
use App\Support\CarteDoctorat;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Cartes de doctorat en PDF, une seule ou celles d'une sélection : planche A4 de deux cartes à découper,
 * ou une carte par page (« ?format=carte ») pour une impression directe au format 17 x 10 cm.
 */
class CarteDoctoratController extends Controller
{
    private const REGLE_FORMAT = ['format' => ['nullable', 'in:a4,carte']];

    public function une(Request $request, Doctorant $doctorant): Response
    {
        $this->authorize('update', $doctorant);
        $request->validate(self::REGLE_FORMAT);

        return $this->pdf($request, collect([$doctorant]), 'carte-doctorat-'.$doctorant->matricule.'.pdf');
    }

    public function lot(Request $request): Response
    {
        $request->validate(['ids' => ['required', 'array', 'min:1', 'max:300'], 'ids.*' => ['string'], ...self::REGLE_FORMAT]);
        $doctorants = Doctorant::query()->whereIn('uuid', (array) $request->input('ids'))->orderBy('nom')->orderBy('prenoms')->get();
        abort_if($doctorants->isEmpty(), 404);
        $doctorants->each(fn (Doctorant $doctorant) => $this->authorize('update', $doctorant));

        return $this->pdf($request, $doctorants, 'cartes-doctorat-'.now()->format('Y-m-d-His').'.pdf');
    }

    private function pdf(Request $request, $doctorants, string $nom): Response
    {
        return response(CarteDoctorat::generer($doctorants, planche: $request->query('format') !== 'carte'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nom.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
