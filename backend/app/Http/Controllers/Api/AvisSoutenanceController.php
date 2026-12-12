<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatutSeance;
use App\Enums\TypeSeance;
use App\Http\Controllers\Controller;
use App\Models\Passage;
use App\Models\Seance;
use App\Support\AvisSoutenance;
use App\Support\JournalSecurite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * Avis de soutenance : liste des soutenances avec ce qui manque à chaque avis, puis PDF d'un ou plusieurs doctorants.
 */
class AvisSoutenanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('create', Seance::class);
        $request->validate(['seance' => ['nullable', 'integer']]);

        $passages = self::soutenances()
            ->when($request->integer('seance'), fn (Builder $q, int $seance) => $q->where('seance_id', $seance))
            ->orderByDesc('debut')->limit(200)->get();

        return response()->json(['data' => $passages->map(fn (Passage $passage): array => [
            'id' => $passage->id,
            'seance_id' => $passage->seance_id,
            'doctorant' => $passage->doctorant->nomComplet(),
            'equipe' => $passage->doctorant->equipeAccueil?->sigle,
            'titre' => AvisSoutenance::titreThese($passage),
            'date' => $passage->debut->toDateString(),
            'heure' => AvisSoutenance::heure($passage),
            'lieu' => $passage->seance->lieu,
            'specialite' => $passage->specialite,
            'provisoire' => AvisSoutenance::estProvisoire($passage),
            'manques' => AvisSoutenance::manques($passage),
        ])->values()]);
    }

    /**
     * « signature=1 » imprime la signature et le cachet des réglages des actes, sauf sur un avis provisoire.
     */
    public function pdf(Request $request): Response
    {
        $this->authorize('create', Seance::class);
        $ids = $request->validate([
            'passages' => ['required', 'array', 'min:1', 'max:'.AvisSoutenance::LOT_MAX],
            'passages.*' => ['integer', 'distinct'],
        ], [
            'passages.required' => 'Choisissez au moins une soutenance.',
            'passages.max' => AvisSoutenance::LOT_MAX.' avis au plus à la fois.',
        ])['passages'];

        $passages = self::soutenances()->whereKey($ids)->orderBy('debut')->get();
        abort_unless($passages->count() === count($ids), 422, 'Une soutenance choisie n\'existe plus ou est annulée. Rechargez la page.');

        foreach ($passages as $passage) {
            if ($manques = AvisSoutenance::manques($passage)) {
                abort(422, 'Avis incomplet pour '.$passage->doctorant->nomComplet().' : '.mb_strtolower(implode(', ', $manques)).'.');
            }
        }

        $signature = $request->boolean('signature');
        JournalSecurite::noter('avis_soutenance.genere', ['passages' => $passages->modelKeys(), 'signature' => $signature]);

        return self::envoyer($passages, $signature);
    }

    /**
     * Avis signé d'une soutenance annoncée : le même que dans l'e-mail d'annonce, pour tous ceux qui voient la séance.
     */
    public function public(Passage $passage): Response
    {
        $this->authorize('view', $passage->seance);
        abort_unless(AvisSoutenance::estPublic($passage), 404, 'Avis de soutenance pas encore publié.');

        return self::envoyer(collect([$passage->load(AvisSoutenance::RELATIONS)]), signature: true);
    }

    /**
     * @param  Collection<int, Passage>  $passages
     */
    private static function envoyer(Collection $passages, bool $signature): Response
    {
        return response(AvisSoutenance::pdf($passages, $signature), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.AvisSoutenance::nomFichier($passages).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return Builder<Passage>
     */
    private static function soutenances(): Builder
    {
        return Passage::query()->with(AvisSoutenance::RELATIONS)->whereHas('seance', fn (Builder $seance) => $seance
            ->where('type', TypeSeance::Soutenance->value)
            ->where('statut', '!=', StatutSeance::Annulee->value));
    }
}
