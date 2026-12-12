<?php

namespace App\Notifications;

use App\Models\FraisDoctorant;
use App\Support\GabaritActe;

/** Au doctorant : un nouveau frais est à régler. */
class NouveauFrais extends NotificationPlateforme
{
    protected bool $parEmail = true;

    public function __construct(public FraisDoctorant $frais) {}

    protected function titre(): string
    {
        return 'Nouveau frais à régler';
    }

    protected function message(): string
    {
        return $this->frais->libelle.' : '.self::ar($this->frais->montant)
            .($this->frais->echeance ? ', à régler avant le '.$this->frais->echeance->locale('fr')->translatedFormat('d F Y') : '').'.';
    }

    protected function introductionCourriel(): string
    {
        return 'Un nouveau frais a été ajouté à votre dossier.';
    }

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        $frais = $this->frais->loadMissing(['anneeUniversitaire', 'doctorant']);

        return [
            'Objet' => $frais->libelle,
            'Année universitaire' => $frais->anneeUniversitaire?->libelle,
            'Montant' => self::ar($frais->montant),
            'À régler avant le' => $frais->echeance ? GabaritActe::dateLongue($frais->echeance) : null,
            'Matricule' => $frais->doctorant->matricule,
        ];
    }

    protected function suiteCourriel(): string
    {
        return 'Vous pouvez régler en un ou plusieurs versements auprès de la scolarité de l\'École. Chaque versement donne un reçu, disponible sur la plateforme.';
    }

    protected function lien(): string
    {
        return '/paiements';
    }

    protected function categorie(): string
    {
        return 'frais';
    }
}
