<?php

namespace App\Actions;

use App\Enums\CodeRedoublement;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutInscription;
use App\Enums\TypeInscription;
use App\Models\AnneeUniversitaire;
use App\Models\Inscription;
use App\Models\ProcesVerbal;
use App\Models\User;

/**
 * « ADMIS : Oui » sur le PV d'un D1 ou d'un D2 : le doctorant est inscrit l'année suivante au niveau supérieur
 * (réinscription en attente, avec les frais obligatoires). Un D3 ou une dérogation n'est pas inscrit automatiquement.
 * Rien n'est créé deux fois : une inscription déjà présente l'année suivante est laissée telle quelle.
 */
class AdmettreNiveauSuperieur
{
    public function __construct(private AppliquerFraisInscription $appliquerFrais) {}

    /**
     * @return ?string ce qui a été fait (ou pourquoi rien n'a été fait), à ajouter au message de l'enregistrement
     */
    public function __invoke(ProcesVerbal $pv, User $par): ?string
    {
        $niveau = NiveauDoctorat::tryFrom((string) $pv->niveau);
        $suivant = match ($niveau) {
            NiveauDoctorat::D1 => NiveauDoctorat::D2,
            NiveauDoctorat::D2 => NiveauDoctorat::D3,
            default => null,
        };

        if ($pv->admis !== true || $pv->est_derogation || $suivant === null) {
            return null;
        }

        $actuelle = $this->inscriptionEvaluee($pv, $niveau);
        if ($actuelle === null) {
            return "Aucune inscription en {$niveau->value} trouvée : inscrivez le doctorant en {$suivant->value} depuis sa fiche.";
        }

        $debut = $actuelle->anneeUniversitaire->debut;
        $anneeSuivante = AnneeUniversitaire::query()->where('debut', '>', $debut)->orderBy('debut')->first();
        if ($anneeSuivante === null) {
            $libelle = ($debut->year + 1).'-'.($debut->year + 2);

            return "Année {$libelle} absente : créez-la, puis inscrivez le doctorant en {$suivant->value}.";
        }

        $existante = $pv->doctorant->inscriptions()->where('annee_universitaire_id', $anneeSuivante->id)->first();
        if ($existante !== null) {
            return "Déjà inscrit en {$existante->niveau->value} pour {$anneeSuivante->libelle} : inscription laissée telle quelle.";
        }

        $inscription = $pv->doctorant->inscriptions()->create([
            'annee_universitaire_id' => $anneeSuivante->id,
            'niveau' => $suivant,
            'type' => TypeInscription::Reinscription,
            'code_redoublement' => CodeRedoublement::Nouveau,
            'est_derogation' => false,
            'statut' => StatutInscription::EnAttente,
            'date_inscription' => now()->toDateString(),
        ]);
        ($this->appliquerFrais)($inscription, $par);

        return "Inscrit en {$suivant->value} pour {$anneeSuivante->libelle} (en attente), avec les frais obligatoires.";
    }

    /**
     * Inscription évaluée par le PV : celle de l'année de la séance si elle est à ce niveau,
     * sinon la plus récente à ce niveau (hors dérogation et annulation).
     */
    private function inscriptionEvaluee(ProcesVerbal $pv, NiveauDoctorat $niveau): ?Inscription
    {
        $candidates = $pv->doctorant->inscriptions()
            ->with('anneeUniversitaire')
            ->where('niveau', $niveau)
            ->where('est_derogation', false)
            ->where('statut', '!=', StatutInscription::Annulee)
            ->get()
            ->sortByDesc(fn (Inscription $inscription) => $inscription->anneeUniversitaire->debut);

        $anneeSeance = $pv->passage?->seance?->annee_universitaire_id;

        return $candidates->firstWhere('annee_universitaire_id', $anneeSeance) ?? $candidates->first();
    }
}
