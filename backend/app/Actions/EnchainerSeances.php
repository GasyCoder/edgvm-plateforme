<?php

namespace App\Actions;

use App\Models\Passage;
use App\Models\Seance;
use App\Support\Disponibilites;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Garde les horaires d'une journée liés : une séance qui en suit une autre (`suit_seance_id`) commence `ecart_suite`
 * minutes après la fin de son dernier passage, et une pause ajoutée décale tout ce qui vient après. Les passages
 * gardent leurs écarts (pauses comprises). À la fin, `verifier()` refuse tout si quelqu'un se retrouve pris ailleurs :
 * à appeler dans la même transaction.
 */
class EnchainerSeances
{
    /** @var array<int, int> passages dont l'heure a changé */
    private array $deplaces = [];

    /**
     * Décale de `minutes` les passages qui commencent à partir de `depuis` (tous si null), et les pauses nommées avec eux.
     */
    public function decalerPassages(Seance $seance, ?CarbonImmutable $depuis, int $minutes): void
    {
        if ($minutes === 0) {
            return;
        }

        $seance->passages()->reorder()->when($depuis, fn ($q) => $q->where('debut', '>=', $depuis))->get()
            ->each(function (Passage $passage) use ($minutes): void {
                $passage->update(['debut' => $passage->debut->addMinutes($minutes), 'fin' => $passage->fin->addMinutes($minutes)]);
                $this->deplaces[] = $passage->id;
            });

        $limite = $depuis?->format('H:i');
        $pauses = collect($seance->pauses ?? [])->mapWithKeys(fn (string $libelle, string $heure): array => [
            ($limite === null || $heure >= $limite) ? $this->heure($seance, $heure)->addMinutes($minutes)->format('H:i') : $heure => $libelle,
        ]);
        $seance->update(['pauses' => $pauses->isEmpty() ? null : $pauses->all()]);
    }

    /**
     * Pause après ce passage : `duree` minutes de plus que l'écart habituel (0 la retire). Les passages suivants se décalent.
     */
    public function pause(Passage $passage, Passage $suivant, int $duree, ?string $libelle): void
    {
        $seance = $passage->seance;
        $cle = $passage->fin->format('H:i');
        $actuel = (int) $passage->fin->diffInMinutes($suivant->debut);

        $seance->update(['pauses' => collect($seance->pauses ?? [])->except($cle)->all() ?: null]);
        $this->decalerPassages($seance, $suivant->debut, (int) $seance->pause + $duree - $actuel);

        if ($duree > 0) {
            $seance->update(['pauses' => [...($seance->pauses ?? []), $cle => $libelle ?: 'Pause']]);
        }
    }

    /**
     * Place à nouveau, de proche en proche, les séances qui suivent celle-ci.
     */
    public function suivantes(Seance $seance): void
    {
        $vues = [$seance->id];
        $courante = $seance;

        while (($suivante = Seance::query()->where('suit_seance_id', $courante->id)->first()) !== null && ! in_array($suivante->id, $vues, true)) {
            $vues[] = $suivante->id;

            if (! $courante->estModifiable() || ! $suivante->estModifiable() || ! $suivante->date->isSameDay($courante->date)) {
                return;
            }

            $ecart = (int) $suivante->commencement()->diffInMinutes($courante->finPrevue()->addMinutes($suivante->ecart_suite), false);
            if ($ecart === 0) {
                return;
            }

            $this->decalerPassages($suivante, null, $ecart);
            $suivante->update(['heure_debut' => $suivante->commencement()->addMinutes($ecart)->format('H:i')]);
            $courante = $suivante;
        }
    }

    /**
     * Refuse tout (exception avec la liste des conflits) si un doctorant ou un intervenant décalé est pris ailleurs.
     */
    public function verifier(): void
    {
        $passages = Passage::query()->with(['doctorant', 'intervenants', 'seance'])->whereKey(array_unique($this->deplaces))->get();
        $conflits = $passages->flatMap(fn (Passage $passage): array => Disponibilites::conflits($passage))->unique()->values()->all();
        $this->deplaces = [];

        if ($debordement = Disponibilites::debordement($passages)) {
            array_unshift($conflits, $debordement);
        }

        if ($conflits !== []) {
            throw new RuntimeException(json_encode($conflits, JSON_UNESCAPED_UNICODE));
        }
    }

    private function heure(Seance $seance, string $heure): CarbonImmutable
    {
        return CarbonImmutable::parse($seance->date->toDateString().' '.$heure);
    }
}
