<?php

namespace App\Http\Controllers;

use App\Models\Passage;
use App\Support\AvisSoutenance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Page publique de vérification d'un avis de soutenance (QR code imprimé). Une soutenance est publique : le nom, le titre,
 * la date et le lieu actuels sont montrés, sauf tant qu'elle n'est pas confirmée.
 */
class VerificationAvisController extends Controller
{
    public function __invoke(Request $request, string $code, int $passage): Response
    {
        $trouve = Passage::query()->with(AvisSoutenance::RELATIONS)
            ->whereHas('seance', fn (Builder $seance) => $seance->where('code_verification', $code))
            ->find($passage);

        return response()->view('verification.avis', [
            'passage' => $trouve,
            'etat' => $trouve ? AvisSoutenance::etat($trouve, $request->query('v')) : null,
            'details' => $trouve && ! AvisSoutenance::estProvisoire($trouve),
        ], $trouve ? 200 : 404);
    }
}
