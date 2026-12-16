<?php

namespace App\Support;

use App\Enums\AvisEvaluation;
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
     * sinon vierge. Dans l'ordre du programme, comme leurs numéros, puis les candidats sans présentation.
     *
     * @param  Collection<int, Doctorant>  $candidats
     * @return Collection<int, Passage|Doctorant>
     */
    public static function sources(Collection $candidats): Collection
    {
        $candidats->load(['equipeAccueil', 'inscriptionCourante', 'derniereInscription', 'passages' => fn ($query) => $query
            ->whereNull('decision')
            ->whereHas('seance', fn ($seance) => $seance->where('type', TypeSeance::PresentationProjet->value)->where('statut', '!=', StatutSeance::Annulee->value))
            ->with(['seance', 'intervenants'])
            ->orderByDesc('debut')]);

        return $candidats->map(fn (Doctorant $candidat): Passage|Doctorant => $candidat->passages->first()?->setRelation('doctorant', $candidat) ?? $candidat)
            ->sortBy(fn (Passage|Doctorant $source): string => $source instanceof Passage ? $source->debut->toDateTimeString() : '9999')->values();
    }

    /**
     * « Décision des examinateurs » de la fiche d'admission : l'évaluation du projet, puis les remarques du jury.
     * Exemple : « Projet de recherche validé, Bon projet de thèse, ambitieux ».
     */
    public static function decisionExaminateurs(Passage $passage): string
    {
        $avis = match ($passage->avis_projet) {
            AvisEvaluation::ValideSousReserve => 'Projet de recherche validé sous réserve',
            AvisEvaluation::NonValide => 'Projet de recherche non validé',
            default => 'Projet de recherche validé',
        };

        return collect([$avis, $passage->remarques_projet, $passage->decision_observation])
            ->map(fn (?string $texte): string => rtrim(trim((string) $texte), ' .'))
            ->filter()
            ->implode(', ');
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
     * Les examinateurs du passage, trois au plus, dans l'ordre d'affectation, nom précédé du grade :
     * les membres du jury, ou à défaut les modérateurs (séances où le jury n'est pas saisi à part).
     *
     * @return Collection<int, string>
     */
    public static function examinateurs(Passage $passage): Collection
    {
        $membres = fn (RoleIntervenant $role) => $passage->intervenants()->wherePivot('role', $role->value)->orderBy('intervenants_passage.id')->get();
        $jury = $membres(RoleIntervenant::Jury);

        return ($jury->isNotEmpty() ? $jury : $membres(RoleIntervenant::Moderateur))
            ->map(fn (MembreEquipe $membre) => $membre->nomAvecTitre())->take(3)->values();
    }
}
