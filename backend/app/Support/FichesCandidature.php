<?php

namespace App\Support;

use App\Enums\DecisionCandidature;
use App\Enums\RoleIntervenant;
use App\Enums\StatutSeance;
use App\Enums\TypeSeance;
use App\Models\Doctorant;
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
     * @param  Collection<int, Passage|Doctorant>  $passages
     */
    public static function generer(Collection $passages): string
    {
        return GenerateurFichesEvaluation::generer($passages);
    }

    /**
     * @param  Collection<int, Passage|Doctorant>  $passages
     */
    public static function html(Collection $passages): string
    {
        return GenerateurFichesEvaluation::html($passages);
    }

    /**
     * Une fiche par candidat choisi dans la liste : d'après sa présentation programmée sans décision (jury imprimé),
     * sinon vierge.
     *
     * @param  Collection<int, Doctorant>  $candidats
     * @return Collection<int, Passage|Doctorant>
     */
    public static function sources(Collection $candidats): Collection
    {
        $candidats->load(['equipeAccueil', 'inscriptionCourante', 'passages' => fn ($query) => $query
            ->whereNull('decision')
            ->whereHas('seance', fn ($seance) => $seance->where('type', TypeSeance::PresentationProjet->value)->where('statut', '!=', StatutSeance::Annulee->value))
            ->with(['seance', 'intervenants'])
            ->orderByDesc('debut')]);

        return $candidats->map(fn (Doctorant $candidat): Passage|Doctorant => $candidat->passages->first()?->setRelation('doctorant', $candidat) ?? $candidat)->values();
    }

    /**
     * Fiche remplie d'après la décision du jury, figée dans l'acte délivré à l'admission (voir GenerateurPdfActes) :
     * projet validé, décision cochée, observation du jury, date de la présentation.
     *
     * @return array<string, mixed>
     */
    public static function remplie(Passage $passage): array
    {
        $passage->loadMissing(['seance', 'doctorant.equipeAccueil', 'intervenants']);
        $fiche = GenerateurFichesEvaluation::fiche($passage);

        return [...$fiche, 'candidature' => true, 'pv' => [
            'avis_rapport' => $passage->avis_projet?->value ?? ($passage->decision === DecisionCandidature::Admis ? 'valide' : null),
            'remarques_rapport' => array_values(array_filter([trim((string) $passage->remarques_projet)])),
            'decision' => $passage->decision?->value,
            'remarques_generales' => array_values(array_filter([trim((string) $passage->decision_observation)])),
            'date' => [$passage->debut->format('d'), $passage->debut->format('m'), $passage->debut->format('Y')],
        ]];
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
