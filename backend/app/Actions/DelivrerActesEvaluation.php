<?php

namespace App\Actions;

use App\Enums\NiveauDoctorat;
use App\Exceptions\ActeImpossible;
use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\Inscription;
use App\Models\ModeleActe;
use App\Models\ProcesVerbal;
use App\Models\User;
use App\Support\FichesCandidature;
use App\Support\GenerateurFichesEvaluation;
use Illuminate\Support\Collection;

/**
 * À l'envoi du résultat d'une évaluation : fiche d'évaluation rédigée et, si le doctorant est admis au niveau suivant
 * (inscription de l'année suivante présente), lettre d'admission ; tous deux signés par le directeur de l'École.
 * Un nouvel envoi reprend les mêmes actes ; si l'évaluation a changé, ils sont annulés et remplacés.
 */
class DelivrerActesEvaluation
{
    public const MODELE_FICHE = 'fiche-evaluation-doctorant';

    public const MODELE_LETTRE = 'admission-niveau-superieur';

    public function __construct(private DelivrerActe $delivrerActe) {}

    /**
     * @return array{fiche: ?Acte, lettre: ?Acte}
     */
    public function __invoke(ProcesVerbal $pv, User $par): array
    {
        $pv->loadMissing(['doctorant.equipeAccueil', 'passage.seance']);
        $evaluee = $pv->inscriptionEvaluee();
        $suivante = $pv->admis ? $pv->inscriptionSuivante() : null;

        $fiche = $this->delivrer(self::MODELE_FICHE, $pv, $evaluee?->anneeUniversitaire, $this->champsFiche($pv, $suivante), $par);

        if ($suivante === null) {
            $this->annuler($this->existants(self::MODELE_LETTRE, $pv), $par);

            return ['fiche' => $fiche, 'lettre' => null];
        }

        $lettre = $this->delivrer(self::MODELE_LETTRE, $pv, $suivante->anneeUniversitaire, [
            'passage_evaluation' => $pv->passage?->seance ? 'la séance « '.$pv->passage->seance->intitule().' »' : 'la réunion du comité de suivi de thèse',
            'date_evaluation' => $pv->evalue_le->toDateString(),
            'niveau_admis' => self::niveauEnLettres($suivante),
            'annee_admission' => $suivante->anneeUniversitaire->libelle,
        ], $par);

        return ['fiche' => $fiche, 'lettre' => $lettre];
    }

    /**
     * Ce que la fiche reprend du PV ; les remarques réservées à l'École n'y figurent jamais.
     *
     * @return array<string, ?string>
     */
    private function champsFiche(ProcesVerbal $pv, ?Inscription $suivante): array
    {
        $rapport = collect([
            $pv->avis_rapport?->libelle(),
            $pv->articles_publies !== null ? $pv->articles_publies.' article'.($pv->articles_publies > 1 ? 's publiés' : ' publié') : null,
            $pv->remarques_rapport,
        ])->filter()->implode('. ');

        return [
            'niveau_evalue' => GenerateurFichesEvaluation::niveauEnLettres(NiveauDoctorat::tryFrom((string) $pv->niveau), (bool) $pv->est_derogation) ?? (string) $pv->niveau,
            'seance_evaluation' => $this->seance($pv),
            'date_evaluation' => $pv->evalue_le->toDateString(),
            'examinateurs_comite' => $pv->passage ? FichesCandidature::examinateurs($pv->passage)->implode(', ') : null,
            'evaluation_rapport' => $rapport !== '' ? $rapport : null,
            'credits_accordes' => $pv->credits_accordes !== null ? $pv->credits_accordes.' sur '.ProcesVerbal::CREDITS_MAX : null,
            'avis_comite' => $pv->avis_comite->libelle(),
            'remarques_comite' => collect([
                $pv->remarques_generales,
                $pv->observation_comite,
                $pv->derogation_a_deposer ? 'Demande de dérogation à déposer.' : null,
            ])->filter()->implode(' ') ?: null,
            'decision_comite' => match (true) {
                $suivante !== null => 'Admis en '.$suivante->niveau->value.' pour '.$suivante->anneeUniversitaire->libelle,
                $pv->admis === true => 'Admis',
                $pv->admis === false => 'Non admis',
                default => $pv->avis_comite->libelle(),
            },
        ];
    }

    /**
     * @param  array<string, ?string>  $champs
     */
    private function delivrer(string $code, ProcesVerbal $pv, ?AnneeUniversitaire $annee, array $champs, User $par): ?Acte
    {
        $modele = ModeleActe::query()->where('code', $code)->where('actif', true)->first();
        if ($modele === null) {
            return null;
        }

        $champs = ['proces_verbal_id' => $pv->id, ...$champs];
        $existants = $this->existants($code, $pv);
        $identique = $existants->first(fn (Acte $acte): bool => $acte->donnees == $champs && ! $acte->estPerime());
        if ($identique !== null) {
            return $identique;
        }

        try {
            $acte = ($this->delivrerActe)($modele, $pv->doctorant, $annee, $champs, $par);
        } catch (ActeImpossible) {
            return null;
        }

        $this->annuler($existants, $par);

        return $acte;
    }

    /**
     * Actes valides de ce modèle délivrés pour ce PV.
     *
     * @return Collection<int, Acte>
     */
    private function existants(string $code, ProcesVerbal $pv): Collection
    {
        return Acte::query()
            ->with(['modele', 'doctorant', 'inscription.anneeUniversitaire', 'anneeUniversitaire'])
            ->where('doctorant_id', $pv->doctorant_id)
            ->whereNull('annule_le')
            ->whereHas('modele', fn ($q) => $q->where('code', $code))
            ->where('donnees->proces_verbal_id', $pv->id)
            ->get();
    }

    /**
     * @param  Collection<int, Acte>  $actes
     */
    private function annuler(Collection $actes, User $par): void
    {
        $actes->each(fn (Acte $acte) => $acte->update([
            'annule_le' => now(),
            'motif_annulation' => 'Évaluation modifiée : remplacé à l\'envoi du nouveau résultat.',
            'annule_par' => $par->id,
        ]));
    }

    private function seance(ProcesVerbal $pv): string
    {
        return $pv->passage?->seance?->intitule() ?? 'Comité de suivi de thèse';
    }

    /**
     * « deuxième année de doctorat (D2) », ou l'année de dérogation.
     */
    private static function niveauEnLettres(Inscription $inscription): string
    {
        if ($inscription->est_derogation) {
            return 'année de dérogation ('.$inscription->niveau->value.')';
        }

        $annee = match ($inscription->niveau) {
            NiveauDoctorat::D1 => 'première',
            NiveauDoctorat::D2 => 'deuxième',
            NiveauDoctorat::D3 => 'troisième',
        };

        return "{$annee} année de doctorat ({$inscription->niveau->value})";
    }
}
