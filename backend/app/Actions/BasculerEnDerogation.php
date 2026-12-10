<?php

namespace App\Actions;

use App\Enums\CategoriePiece;
use App\Models\Inscription;
use App\Models\PieceJointe;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Passe une inscription D3 en dérogation : motif et période enregistrés, demande rangée dans les pièces du doctorant.
 * La décision reste à saisir (aucune attestation avant) ; les frais déjà dus ne changent pas.
 */
class BasculerEnDerogation
{
    public function __invoke(Inscription $inscription, string $motif, int $dureeMois, UploadedFile $demande, User $auteur): Inscription
    {
        return $this->avecDemande($inscription, $demande, $auteur, function (PieceJointe $piece) use ($inscription, $motif, $dureeMois): void {
            $inscription->update([
                'est_derogation' => true,
                'motif_derogation' => $motif,
                'duree_derogation_mois' => $dureeMois,
                'demande_derogation_id' => $piece->id,
                'decision_derogation' => null,
                'date_decision_derogation' => null,
            ]);
        });
    }

    /**
     * Complète une dérogation déjà enregistrée : lettre de demande (jointe ou remplacée, l'ancienne reste dans les pièces)
     * et/ou période.
     */
    public function completer(Inscription $inscription, ?UploadedFile $demande, ?int $dureeMois, User $auteur): Inscription
    {
        $periode = $dureeMois !== null ? ['duree_derogation_mois' => $dureeMois] : [];

        if ($demande === null) {
            $inscription->update($periode);

            return $inscription;
        }

        return $this->avecDemande($inscription, $demande, $auteur, function (PieceJointe $piece) use ($inscription, $periode): void {
            $inscription->update([...$periode, 'demande_derogation_id' => $piece->id]);
        });
    }

    /**
     * Range la demande dans les pièces du doctorant puis applique la mise à jour, dans une transaction ;
     * en cas d'échec, le fichier déposé est retiré.
     *
     * @param  callable(PieceJointe): void  $miseAJour
     */
    private function avecDemande(Inscription $inscription, UploadedFile $demande, User $auteur, callable $miseAJour): Inscription
    {
        $doctorant = $inscription->doctorant;
        $extension = strtolower($demande->getClientOriginalExtension() ?: (string) $demande->extension());
        $chemin = $demande->storeAs("pieces/{$doctorant->uuid}", Str::uuid().'.'.$extension, PieceJointe::DISQUE);

        try {
            return DB::transaction(function () use ($inscription, $doctorant, $demande, $chemin, $auteur, $miseAJour): Inscription {
                $piece = $doctorant->piecesJointes()->create([
                    'categorie' => CategoriePiece::DemandeDerogation,
                    'titre' => 'Demande de dérogation '.$inscription->anneeUniversitaire->libelle,
                    'nom_original' => $demande->getClientOriginalName(),
                    'chemin' => $chemin,
                    'type_mime' => $demande->getMimeType() ?? 'application/octet-stream',
                    'taille' => $demande->getSize(),
                    'ajoute_par' => $auteur->id,
                ]);

                $miseAJour($piece);

                return $inscription;
            });
        } catch (\Throwable $erreur) {
            Storage::disk(PieceJointe::DISQUE)->delete($chemin);

            throw $erreur;
        }
    }
}
