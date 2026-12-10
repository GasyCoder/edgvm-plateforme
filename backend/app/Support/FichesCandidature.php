<?php

namespace App\Support;

use App\Enums\RoleIntervenant;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Fiches d'évaluation à remettre au jury d'une présentation de projet, une par passage : la même fiche que pour
 * les doctorants (voir GenerateurFichesEvaluation), avec la décision du jury sur la candidature.
 * Rien n'est délivré ni numéroté : la fiche officielle de candidature l'est à l'admission.
 */
class FichesCandidature
{
    /**
     * @param  Collection<int, Passage>  $passages
     */
    public static function generer(Collection $passages): string
    {
        return GenerateurFichesEvaluation::generer($passages);
    }

    /**
     * @param  Collection<int, Passage>  $passages
     */
    public static function html(Collection $passages): string
    {
        return GenerateurFichesEvaluation::html($passages);
    }

    /**
     * Modalité de l'audition d'après le lieu de la séance.
     */
    public static function modalite(?Seance $seance): string
    {
        $lieu = Str::lower(Str::ascii((string) $seance?->lieu));

        return Str::contains($lieu, ['en ligne', 'visio', 'distance']) ? 'EN LIGNE' : 'PRESENTIEL';
    }

    /**
     * Les trois premiers membres du jury du passage, dans l'ordre d'affectation, nom précédé du grade.
     *
     * @return Collection<int, string>
     */
    public static function examinateurs(Passage $passage): Collection
    {
        return $passage->intervenants()->wherePivot('role', RoleIntervenant::Jury->value)->orderBy('intervenants_passage.id')->get()
            ->map(fn (MembreEquipe $membre) => $membre->nomAvecTitre())->take(3)->values();
    }
}
