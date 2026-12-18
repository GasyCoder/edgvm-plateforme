<?php

namespace App\Actions;

use App\Enums\FormatDemande;
use App\Enums\StatutDemande;
use App\Enums\StatutInscription;
use App\Exceptions\ActeImpossible;
use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\DemandeDocument;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\ModeleActe;
use App\Models\User;
use App\Notifications\DemandeDocumentTraitee;
use App\Support\GabaritActe;
use App\Support\NettoyeurHtml;
use App\Support\ReglagesActes;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Délivre un acte à un doctorant : contrôles, numéro unique, texte figé, code de vérification.
 */
class DelivrerActe
{
    /**
     * @param  array<string, mixed>  $champs
     *
     * @throws ActeImpossible
     */
    public function __invoke(ModeleActe $modele, Doctorant $doctorant, ?AnneeUniversitaire $annee, array $champs, User $par): Acte
    {
        $inscription = $this->verifier($modele, $doctorant, $annee);

        $acte = DB::transaction(function () use ($modele, $doctorant, $annee, $inscription, $champs, $par): Acte {
            $date = now();

            return Acte::query()->create([
                ...$this->rediger($modele, $doctorant, $annee, $inscription, $champs, Acte::prochainNumero($date->year), $date),
                'code_verification' => Str::random(32),
                'modele_acte_id' => $modele->id,
                'doctorant_id' => $doctorant->id,
                'annee_universitaire_id' => $annee?->id,
                'inscription_id' => $inscription?->id,
                'donnees' => $champs ?: null,
                'delivre_par' => $par->id,
            ]);
        });

        $this->satisfaireDemandes($acte, $doctorant, $par);

        return $acte;
    }

    /**
     * Le même acte pour relecture : jamais enregistré, sans numéro ; à imprimer avec `GenerateurPdfActes::generer(..., apercu: true)`.
     *
     * @param  array<string, mixed>  $champs
     *
     * @throws ActeImpossible
     */
    public function apercu(ModeleActe $modele, Doctorant $doctorant, ?AnneeUniversitaire $annee, array $champs): Acte
    {
        return $this->apercuSansControle($modele, $doctorant, $annee, $this->verifier($modele, $doctorant, $annee), $champs);
    }

    /**
     * Aperçu d'un acte pas encore délivrable, pour une inscription prévue : essai de l'admission d'un candidat (EssayerAdmission).
     *
     * @param  array<string, mixed>  $champs
     */
    public function apercuSansControle(ModeleActe $modele, Doctorant $doctorant, ?AnneeUniversitaire $annee, ?Inscription $inscription, array $champs): Acte
    {
        return new Acte([...$this->rediger($modele, $doctorant, $annee, $inscription, $champs, 'EDGVM/APERÇU', now()), 'code_verification' => 'apercu']);
    }

    /**
     * Contrôles avant délivrance ; donne l'inscription de l'année quand le modèle l'exige.
     *
     * @throws ActeImpossible
     */
    private function verifier(ModeleActe $modele, Doctorant $doctorant, ?AnneeUniversitaire $annee): ?Inscription
    {
        if (! $modele->actif) {
            throw new ActeImpossible("Le modèle « {$modele->nom} » est désactivé.");
        }

        if ($doctorant->estCandidat()) {
            throw new ActeImpossible('Candidat : aucun acte avant la décision du jury. L\'attestation d\'admission est délivrée à l\'admission.');
        }

        $inscription = null;

        if ($modele->exige_inscription) {
            if (! $annee) {
                throw new ActeImpossible('Choisissez l\'année universitaire.');
            }

            $inscription = $doctorant->inscriptions()->with('anneeUniversitaire')->where('annee_universitaire_id', $annee->id)->first();

            if (! $inscription || $inscription->statut === StatutInscription::Annulee) {
                throw new ActeImpossible("Pas d'inscription pour {$annee->libelle}.");
            }

            if ($inscription->statut !== StatutInscription::Validee) {
                throw new ActeImpossible("L'inscription {$annee->libelle} n'est pas encore validée.");
            }

            if ($inscription->derogationEnAttenteDeDecision()) {
                throw new ActeImpossible("Dérogation {$annee->libelle} sans décision enregistrée.");
            }
        }

        if ($exigence = GabaritActe::exigenceThese($modele, $doctorant)) {
            throw new ActeImpossible($exigence);
        }

        return $inscription;
    }

    /**
     * Titre, texte rempli et signataire de l'acte.
     *
     * @param  array<string, mixed>  $champs
     * @return array{numero: string, titre: string, contenu: string, signataire: array<string, mixed>, delivre_le: CarbonInterface}
     */
    private function rediger(ModeleActe $modele, Doctorant $doctorant, ?AnneeUniversitaire $annee, ?Inscription $inscription, array $champs, string $numero, CarbonInterface $date): array
    {
        /* Relations lues par GabaritActe::valeurs() : chargées ici, car en lot le doctorant fait partie d'une collection (chargement paresseux interdit). */
        $doctorant->loadMissing(['equipeAccueil', 'inscriptionCourante.anneeUniversitaire']);

        $signataire = ReglagesActes::instantane($modele->inclure_signature);
        $valeurs = GabaritActe::valeurs($doctorant, $inscription, $annee, $modele, $champs, $numero, $date, $signataire['ville']);

        return [
            'numero' => $numero,
            'titre' => GabaritActe::remplir($modele->titre, $valeurs, html: false),
            'contenu' => NettoyeurHtml::nettoyer(GabaritActe::remplir($modele->corps, $valeurs)),
            'signataire' => $signataire,
            'delivre_le' => $date,
        ];
    }

    /**
     * Les demandes de version électronique de ce document, en cours pour ce doctorant, sont délivrées par cet acte.
     */
    private function satisfaireDemandes(Acte $acte, Doctorant $doctorant, User $par): void
    {
        DemandeDocument::query()->ouvertes()
            ->where('doctorant_id', $doctorant->id)->where('modele_acte_id', $acte->modele_acte_id)->where('format', FormatDemande::Pdf)
            ->get()
            ->each(function (DemandeDocument $demande) use ($acte, $doctorant, $par): void {
                $demande->update(['statut' => StatutDemande::Delivree, 'acte_id' => $acte->id, 'traitee_le' => now(), 'traitee_par' => $par->id]);
                $doctorant->user?->notify(new DemandeDocumentTraitee($demande));
            });
    }
}
