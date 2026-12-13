<?php

namespace App\Actions;

use App\Enums\StatutDeclaration;
use App\Models\DeclarationVersement;
use App\Models\Paiement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transforme un versement déclaré, une fois vérifié, en paiement enregistré : mêmes règles de répartition, reçu numéroté,
 * reçu de banque repris. Le doctorant est prévenu comme pour tout paiement.
 */
class ValiderDeclarationVersement
{
    public function __construct(private readonly EnregistrerPaiement $enregistrer) {}

    /**
     * @param  array{date_paiement: string, mode: string, montant: int, reference?: ?string, observation?: ?string, imputations?: ?array<int, array{frais: int, montant: int}>}  $donnees
     *
     * @throws ValidationException
     */
    public function __invoke(DeclarationVersement $declaration, array $donnees, User $par): Paiement
    {
        return DB::transaction(function () use ($declaration, $donnees, $par): Paiement {
            $declaration = DeclarationVersement::query()->lockForUpdate()->findOrFail($declaration->id);
            if ($declaration->statut !== StatutDeclaration::EnAttente) {
                throw ValidationException::withMessages(['declaration' => 'Ce versement n\'est plus à vérifier.']);
            }

            $paiement = ($this->enregistrer)($declaration->doctorant, $donnees, $par);
            $paiement->reprendreJustificatif($declaration);
            $declaration->update(['statut' => StatutDeclaration::Validee, 'paiement_id' => $paiement->id, 'traitee_le' => now(), 'traitee_par' => $par->id]);

            return $paiement;
        });
    }
}
