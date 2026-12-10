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
        $doctorant = $inscription->doctorant;
        $extension = strtolower($demande->getClientOriginalExtension() ?: (string) $demande->extension());
        $chemin = $demande->storeAs("pieces/{$doctorant->uuid}", Str::uuid().'.'.$extension, PieceJointe::DISQUE);

        try {
            return DB::transaction(function () use ($inscription, $doctorant, $motif, $dureeMois, $demande, $chemin, $auteur): Inscription {
                $piece = $doctorant->piecesJointes()->create([
                    'categorie' => CategoriePiece::DemandeDerogation,
                    'titre' => 'Demande de dérogation '.$inscription->anneeUniversitaire->libelle,
                    'nom_original' => $demande->getClientOriginalName(),
                    'chemin' => $chemin,
                    'type_mime' => $demande->getMimeType() ?? 'application/octet-stream',
                    'taille' => $demande->getSize(),
                    'ajoute_par' => $auteur->id,
                ]);

                $inscription->update([
                    'est_derogation' => true,
                    'motif_derogation' => $motif,
                    'duree_derogation_mois' => $dureeMois,
                    'demande_derogation_id' => $piece->id,
                    'decision_derogation' => null,
                    'date_decision_derogation' => null,
                ]);

                return $inscription;
            });
        } catch (\Throwable $erreur) {
            Storage::disk(PieceJointe::DISQUE)->delete($chemin);

            throw $erreur;
        }
    }
}
