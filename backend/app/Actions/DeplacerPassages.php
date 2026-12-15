<?php

namespace App\Actions;

use App\Models\Doctorant;
use App\Models\Passage;
use App\Models\Seance;
use App\Support\Disponibilites;
use App\Support\SituationFinanciere;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Place des passages à une autre heure ou dans une autre séance. Les créneaux de la journée ne bougent pas, les pauses non plus
 * (café, déjeuner) : les doctorants suivants prennent les places libérées, ou reculent d'autant de places. Au moindre conflit,
 * rien n'est enregistré : une RuntimeException porte la liste des raisons en JSON.
 *
 * @phpstan-type Creneau array{ecart: int, intervenants: array<int, array{role: string}>}
 */
class DeplacerPassages
{
    /**
     * @param  array<int, int>  $ids  passages de la séance à déplacer
     * @param  ?int  $avant  passage dont ils prennent la place ; null : à la fin
     * @param  bool  $intervenantsAuCreneau  les modérateurs restent à leur heure ; sinon ils suivent leur doctorant
     */
    public function deplacer(Seance $source, Seance $destination, array $ids, ?int $avant, bool $intervenantsAuCreneau): void
    {
        DB::transaction(function () use ($source, $destination, $ids, $avant, $intervenantsAuCreneau): void {
            Seance::query()->whereKey([$source->id, $destination->id])->orderBy('id')->lockForUpdate()->get();
            $depart = $this->passages($source);
            [$creneauxDepart, $premierDepart] = [$this->creneaux($depart), $depart->first()->debut];
            [$deplaces, $restants] = $depart->partition(fn (Passage $passage): bool => in_array($passage->id, $ids, true));

            if ($source->is($destination)) {
                $ordre = $this->inserer($restants, $deplaces, $avant);
                $this->refuser($ordre->pluck('id')->all() === $depart->pluck('id')->all() ? ['Déjà à cette place.'] : []);
                $this->verifier($this->placer($source, $ordre, $creneauxDepart, $premierDepart, $intervenantsAuCreneau));

                return;
            }

            $this->refuser($this->refus($destination, $deplaces));
            $arrivee = $this->passages($destination);
            $creneaux = $this->creneaux($arrivee);

            foreach ($deplaces as $passage) {
                $passage->forceFill(['seance_id' => $destination->id, 'cas_special' => $destination->estCasSpecial($passage->doctorant), 'fin' => $passage->debut->addMinutes($destination->duree_passage)]);
            }

            /* Les deux journées sont placées avant tout contrôle : une heure libérée d'un côté peut servir de l'autre */
            $this->verifier([
                ...$this->placer($destination, $this->inserer($arrivee, $deplaces, $avant), $creneaux, $arrivee->first()?->debut ?? $destination->commencement(), $intervenantsAuCreneau),
                ...$this->placer($source, $restants->values(), $creneauxDepart, $premierDepart, $intervenantsAuCreneau),
            ]);
        });
    }

    /**
     * Nouvel ordre des passages d'une séance, aux mêmes heures ; chacun garde ses modérateurs.
     *
     * @param  array<int, int>  $ids
     */
    public function reordonner(Seance $seance, array $ids): void
    {
        DB::transaction(function () use ($seance, $ids): void {
            Seance::query()->whereKey($seance->id)->lockForUpdate()->get();
            $passages = $this->passages($seance);

            if ($passages->isNotEmpty()) {
                $rangs = array_flip($ids);
                $ordre = $passages->sortBy(fn (Passage $passage): int => $rangs[$passage->id] ?? PHP_INT_MAX)->values();
                $this->verifier($this->placer($seance, $ordre, $this->creneaux($passages), $passages->first()->debut, false));
            }
        });
    }

    /** Retire un passage ; les suivants avancent d'une place, les modérateurs restent à leur heure (sauf un jury de soutenance). */
    public function retirer(Passage $passage): void
    {
        DB::transaction(function () use ($passage): void {
            $seance = Seance::query()->whereKey($passage->seance_id)->lockForUpdate()->firstOrFail();
            $passages = $this->passages($seance);
            $passage->delete();
            $restants = $passages->reject(fn (Passage $p): bool => $p->is($passage))->values();
            $this->verifier($this->placer($seance, $restants, $this->creneaux($passages), $passages->first()->debut, ! $seance->estSoutenance()));
        });
    }

    /**
     * @return Collection<int, Passage>
     */
    private function passages(Seance $seance): Collection
    {
        return $seance->passages()->with(['doctorant', 'intervenants', 'procesVerbal'])->get()->toBase()
            ->each(fn (Passage $passage) => $passage->setRelation('seance', $seance));
    }

    /**
     * Places de la journée : l'écart avec la fin du passage précédent, et qui s'y trouve.
     *
     * @param  Collection<int, Passage>  $passages
     * @return array<int, Creneau>
     */
    private function creneaux(Collection $passages): array
    {
        $precedent = null;

        return $passages->map(function (Passage $passage) use (&$precedent): array {
            $ecart = $precedent === null ? 0 : (int) $precedent->diffInMinutes($passage->debut);
            $precedent = $passage->fin;

            return ['ecart' => $ecart, 'intervenants' => $this->intervenants($passage)];
        })->values()->all();
    }

    /**
     * @return array<int, array{role: string}>
     */
    private function intervenants(Passage $passage): array
    {
        return $passage->intervenants->mapWithKeys(fn ($membre): array => [$membre->id => ['role' => $membre->pivot->role, 'ordre' => $membre->pivot->ordre]])->sortKeys()->all();
    }

    /**
     * @param  Collection<int, Passage>  $passages
     * @param  Collection<int, Passage>  $nouveaux
     * @return Collection<int, Passage>
     */
    private function inserer(Collection $passages, Collection $nouveaux, ?int $avant): Collection
    {
        $passages = $passages->values();
        $position = $avant === null ? false : $passages->search(fn (Passage $passage): bool => $passage->id === $avant);
        $position = $position === false ? $passages->count() : $position;

        return $passages->slice(0, $position)->concat($nouveaux)->concat($passages->slice($position))->values();
    }

    /**
     * @param  Collection<int, Passage>  $deplaces
     * @return array<int, string>
     */
    private function refus(Seance $destination, Collection $deplaces): array
    {
        $doctorants = SituationFinanciere::avecTotaux(Doctorant::query())->findMany($deplaces->pluck('doctorant_id'));
        $presents = $destination->passages()->pluck('doctorant_id')->all();

        return $doctorants->map(function (Doctorant $doctorant) use ($destination, $presents): ?string {
            $raison = in_array($doctorant->id, $presents, true) ? 'Déjà programmé dans cette séance.' : $destination->raisonInadmissible($doctorant);

            return $raison === null ? null : $doctorant->nomComplet().' : '.$raison;
        })->filter()->values()->all();
    }

    /**
     * Donne à chaque passage la place de son rang. Au-delà des places connues, la journée s'allonge (pause de la séance,
     * modérateurs de la dernière place).
     *
     * @param  Collection<int, Passage>  $ordre
     * @param  array<int, Creneau>  $creneaux
     * @return array<int, Passage> ceux dont l'heure, la séance ou les modérateurs changent
     */
    private function placer(Seance $seance, Collection $ordre, array $creneaux, CarbonImmutable $premier, bool $intervenantsAuCreneau): array
    {
        $fin = null;
        $changes = [];
        $refus = [];

        foreach ($ordre as $rang => $passage) {
            $duree = (int) $passage->debut->diffInMinutes($passage->fin);
            $debut = $fin === null ? $premier : $fin->addMinutes($creneaux[$rang]['ecart'] ?? $seance->pause);
            $fin = $debut->addMinutes($duree);
            $actuels = $this->intervenants($passage);
            $places = $intervenantsAuCreneau && $creneaux !== [] ? ($creneaux[$rang] ?? end($creneaux))['intervenants'] : $actuels;
            $passage->fill(['debut' => $debut, 'fin' => $fin, 'ordre' => $rang + 1]);

            if (($passage->isDirty('seance_id') || $places !== $actuels) && $this->estEvalue($passage)) {
                $refus[] = $passage->doctorant->nomComplet().' est déjà évalué : son passage garde sa séance et ses modérateurs.';
            }
            if ($passage->isDirty(['seance_id', 'debut', 'fin']) || $places !== $actuels) {
                $changes[] = $passage;
            }

            $passage->save();
            $places !== $actuels && $passage->intervenants()->sync($places);
        }

        $this->refuser($refus);
        $this->refuser($fin !== null && $fin->toDateString() !== $seance->date->toDateString() ? ['La séance dépasserait minuit.'] : []);

        return $changes;
    }

    /**
     * Personne à deux passages en même temps, toutes séances confondues.
     *
     * @param  array<int, Passage>  $changes
     */
    private function verifier(array $changes): void
    {
        $debordement = Disponibilites::debordement(array_map(fn (Passage $passage): Passage => $passage->load('seance'), $changes));
        $this->refuser([...($debordement ? [$debordement] : []), ...array_merge(...array_map(fn (Passage $passage): array => $this->conflits($passage->load('intervenants')), $changes))]);
    }

    private function estEvalue(Passage $passage): bool
    {
        return $passage->procesVerbal !== null || $passage->decision !== null || $passage->mention !== null;
    }

    /**
     * @return array<int, string>
     */
    private function conflits(Passage $passage): array
    {
        $conflits = Disponibilites::occupationsDoctorant($passage->doctorant_id, $passage->debut, $passage->fin, [$passage->id])
            ->map(fn (Passage $occupe): string => $passage->doctorant->nomComplet().' est déjà pris : '.Disponibilites::decrire($occupe).'.')->all();

        foreach ($passage->intervenants as $membre) {
            foreach (Disponibilites::occupationsMembre($membre->id, $passage->debut, $passage->fin, [$passage->id]) as $occupe) {
                $conflits[] = $membre->nomAvecTitre().' est déjà pris : '.Disponibilites::decrire($occupe).'.';
            }
        }

        return $conflits;
    }

    /**
     * @param  array<int, string>  $raisons
     */
    private function refuser(array $raisons): void
    {
        if ($raisons !== []) {
            throw new RuntimeException(json_encode(array_values(array_unique($raisons)), JSON_UNESCAPED_UNICODE));
        }
    }
}
