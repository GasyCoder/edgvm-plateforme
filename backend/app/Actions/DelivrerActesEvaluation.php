<?php

namespace App\Actions;

use App\Enums\NiveauDoctorat;
use App\Exceptions\ActeImpossible;
use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\ModeleActe;
use App\Models\ProcesVerbal;
use App\Models\User;
use App\Support\FichesResultat;
use App\Support\GenerateurFichesEvaluation;
use Illuminate\Support\Collection;

/**
 * À l'envoi du résultat d'une évaluation : fiche d'évaluation rédigée, signée par le directeur de l'École.
 * Un doctorant (D1, D2, D3) ne reçoit pas de lettre d'admission, la fiche suffit (demandé par l'utilisateur) :
 * la lettre d'admission est réservée aux candidats (AdmettreCandidat).
 * Un nouvel envoi reprend la même fiche ; si l'évaluation a changé, elle est annulée et remplacée.
 */
class DelivrerActesEvaluation
{
    public const MODELE_FICHE = 'fiche-evaluation-doctorant';

    public function __construct(private DelivrerActe $delivrerActe) {}

    public function __invoke(ProcesVerbal $pv, User $par): ?Acte
    {
        $pv->loadMissing(['doctorant.equipeAccueil', 'passage.seance']);

        return $this->delivrer(self::MODELE_FICHE, $pv, $pv->inscriptionEvaluee()?->anneeUniversitaire, $this->champsFiche($pv), $par);
    }

    /**
     * La même fiche pour un essai : ni numéro ni enregistrement, les fiches déjà délivrées ne changent pas. Null quand aucune ne serait délivrée.
     */
    public function apercu(ProcesVerbal $pv): ?Acte
    {
        $pv->loadMissing(['doctorant.equipeAccueil', 'passage.seance']);
        $modele = ModeleActe::query()->where('code', self::MODELE_FICHE)->where('actif', true)->first();

        try {
            return $modele === null ? null
                : $this->delivrerActe->apercu($modele, $pv->doctorant, $pv->inscriptionEvaluee()?->anneeUniversitaire, ['proces_verbal_id' => $pv->id, ...$this->champsFiche($pv)]);
        } catch (ActeImpossible) {
            return null;
        }
    }

    /**
     * Ce que la fiche reprend du PV ; les remarques réservées à l'École n'y figurent jamais.
     *
     * @return array<string, ?string>
     */
    private function champsFiche(ProcesVerbal $pv): array
    {
        $examinateurs = FichesResultat::examinateursFiche($pv->passage);

        /* Mêmes lignes, dans les mêmes mots, que la fiche exportée (FichesResultat) */
        return [
            'niveau_evalue' => GenerateurFichesEvaluation::niveauEnLettres(NiveauDoctorat::tryFrom((string) $pv->niveau), (bool) $pv->est_derogation) ?? (string) $pv->niveau,
            'date_audition' => $pv->evalue_le->toDateString(),
            'heure_audition' => $pv->passage?->debut->format('H:i'),
            'modalite_audition' => $pv->modaliteAudition()?->libelle(),
            ...array_combine(
                array_map(fn (int $rang): string => 'examinateur_'.$rang, range(1, FichesResultat::EXAMINATEURS_MAX)),
                array_map(fn (int $rang): ?string => $examinateurs[$rang] ?? null, range(0, FichesResultat::EXAMINATEURS_MAX - 1)),
            ),
            'evaluation_rapport' => FichesResultat::evaluationRapport($pv) ?: null,
            'evaluation_document' => FichesResultat::evaluationDocument($pv) ?: null,
            'avis_comite' => $pv->avis_comite->libelle(),
            'remarques_comite' => FichesResultat::remarquesComite($pv) ?: null,
            'decision_comite' => $pv->concerneDerogation() ? null : ($pv->decisionSurFiche() ?? $pv->avis_comite->libelle()),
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
}
