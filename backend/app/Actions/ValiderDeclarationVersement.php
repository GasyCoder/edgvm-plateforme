<?php

namespace App\Actions;

use App\Enums\StatutDeclaration;
use App\Models\AnneeUniversitaire;
use App\Models\DeclarationVersement;
use App\Models\Doctorant;
use App\Models\Paiement;
use App\Models\TypeFrais;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transforme un versement déclaré, une fois vérifié, en paiement enregistré : mêmes règles de répartition, reçu numéroté,
 * reçu de banque repris. Un frais payé qui n'est pas encore dans le dossier y est ajouté au même moment.
 * Le doctorant est prévenu comme pour tout paiement.
 */
class ValiderDeclarationVersement
{
    public function __construct(private readonly EnregistrerPaiement $enregistrer, private readonly AjouterFrais $ajouter) {}

    /**
     * @param  array{date_paiement: string, mode: string, montant: int, reference?: ?string, observation?: ?string, imputations?: ?array<int, array{frais: int, montant: int}>, nouveaux_frais?: ?array<int, array{type_frais_id?: ?int, libelle?: ?string, montant: int, montant_du?: ?int}>}  $donnees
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

            if (! empty($donnees['nouveaux_frais'])) {
                $donnees['imputations'] = [...($donnees['imputations'] ?? []), ...$this->ajouterFrais($declaration->doctorant, $donnees['nouveaux_frais'], $par)];
            }

            $paiement = ($this->enregistrer)($declaration->doctorant, $donnees, $par, declare: true);
            $paiement->reprendreJustificatif($declaration);
            $declaration->update(['statut' => StatutDeclaration::Validee, 'paiement_id' => $paiement->id, 'traitee_le' => now(), 'traitee_par' => $par->id]);

            return $paiement;
        });
    }

    /**
     * Crée les frais payés absents du dossier, au tarif du doctorant, et répartit ce qui est versé sur leurs tranches.
     *
     * @param  array<int, array{type_frais_id?: ?int, libelle?: ?string, montant: int, montant_du?: ?int}>  $lignes
     * @return array<int, array{frais: int, montant: int}>
     *
     * @throws ValidationException
     */
    private function ajouterFrais(Doctorant $doctorant, array $lignes, User $par): array
    {
        $annee = AnneeUniversitaire::courante();
        $imputations = [];

        foreach ($lignes as $ligne) {
            $type = empty($ligne['type_frais_id']) ? null : TypeFrais::query()->findOrFail($ligne['type_frais_id']);
            $verse = (int) $ligne['montant'];
            $du = empty($ligne['montant_du']) ? ($type ? null : $verse) : (int) $ligne['montant_du'];

            try {
                $crees = $this->ajouter->creer($doctorant, $type, $type ? null : $ligne['libelle'], $du, $annee, null, $par);
            } catch (DomainException $refus) {
                throw ValidationException::withMessages(['nouveaux_frais' => $refus->getMessage()]);
            }

            foreach ($crees as $frais) {
                $part = min($verse, $frais->montant);
                $imputations[] = ['frais' => $frais->id, 'montant' => $part];
                $verse -= $part;
            }

            if ($verse > 0) {
                throw ValidationException::withMessages(['nouveaux_frais' => '« '.($type->libelle ?? $ligne['libelle']).' » : le montant versé dépasse le tarif de '.number_format((int) $crees->sum('montant'), 0, ',', ' ').' Ar.']);
            }
        }

        return $imputations;
    }
}
