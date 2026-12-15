<?php

namespace App\Support;

use App\Enums\StatutSeance;
use App\Models\Passage;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Qui est déjà pris, et quand : une personne (modérateur, jury) ou un doctorant ne peut pas être
 * à deux passages qui se chevauchent, dans la même séance ou dans une autre (séances annulées exceptées).
 */
class Disponibilites
{
    /**
     * Passages qui chevauchent [début, fin[ pour cette personne.
     *
     * @param  array<int, int>  $saufPassages
     * @return Collection<int, Passage>
     */
    public static function occupationsMembre(int $membreId, CarbonInterface $debut, CarbonInterface $fin, array $saufPassages = []): Collection
    {
        return self::chevauchements($debut, $fin, $saufPassages)
            ->whereHas('intervenants', fn (Builder $q) => $q->whereKey($membreId))
            ->get();
    }

    /**
     * @param  array<int, int>  $saufPassages
     * @return Collection<int, Passage>
     */
    public static function occupationsDoctorant(int $doctorantId, CarbonInterface $debut, CarbonInterface $fin, array $saufPassages = []): Collection
    {
        return self::chevauchements($debut, $fin, $saufPassages)->where('doctorant_id', $doctorantId)->get();
    }

    /**
     * Raison de refus si l'un de ces passages finit après minuit : une séance tient dans sa journée
     * (sinon ses passages tombent sur les séances du lendemain).
     *
     * @param  iterable<Passage>  $passages
     */
    public static function debordement(iterable $passages): ?string
    {
        $dernier = collect($passages)->filter(fn (Passage $passage): bool => $passage->fin->toDateString() !== $passage->seance->date->toDateString())
            ->sortByDesc('fin')->first();

        return $dernier ? 'Le dernier passage finirait le '.$dernier->fin->format('d/m \à H:i').' : la séance doit finir le jour même.' : null;
    }

    /**
     * Ce qui empêche ce passage d'être à son heure : son doctorant ou l'un de ses intervenants est pris ailleurs.
     *
     * @return array<int, string>
     */
    public static function conflits(Passage $passage): array
    {
        $passage->loadMissing(['doctorant', 'intervenants']);
        $conflits = self::occupationsDoctorant($passage->doctorant_id, $passage->debut, $passage->fin, [$passage->id])
            ->map(fn (Passage $occupe): string => $passage->doctorant->nomComplet().' est déjà pris : '.self::decrire($occupe).'.')->all();

        foreach ($passage->intervenants as $membre) {
            foreach (self::occupationsMembre($membre->id, $passage->debut, $passage->fin, [$passage->id]) as $occupe) {
                $conflits[] = $membre->nomAvecTitre().' est déjà pris : '.self::decrire($occupe).'.';
            }
        }

        return $conflits;
    }

    /**
     * « Séminaire doctoral, 20/11 de 09:00 à 09:30 (RABE Fanja) »
     */
    public static function decrire(Passage $passage): string
    {
        $passage->loadMissing(['seance', 'doctorant']);

        return $passage->seance->titre.', '.$passage->debut->format('d/m').' de '.$passage->debut->format('H:i').' à '.$passage->fin->format('H:i')
            .' ('.$passage->doctorant->nomComplet().')';
    }

    /**
     * @param  array<int, int>  $saufPassages
     * @return Builder<Passage>
     */
    private static function chevauchements(CarbonInterface $debut, CarbonInterface $fin, array $saufPassages): Builder
    {
        return Passage::query()
            ->with(['seance', 'doctorant'])
            ->whereNotIn('passages.id', $saufPassages)
            ->where('debut', '<', $fin)
            ->where('fin', '>', $debut)
            ->whereHas('seance', fn (Builder $q) => $q->where('statut', '!=', StatutSeance::Annulee->value));
    }
}
