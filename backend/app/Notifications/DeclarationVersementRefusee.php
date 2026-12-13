<?php

namespace App\Notifications;

use App\Models\DeclarationVersement;
use App\Support\GabaritActe;

/** Au doctorant (cloche et e-mail) : le versement qu'il a déclaré n'a pas pu être validé, avec le motif. */
class DeclarationVersementRefusee extends NotificationPlateforme
{
    protected bool $parEmail = true;

    public function __construct(public DeclarationVersement $declaration) {}

    protected function titre(): string
    {
        return 'Versement à corriger';
    }

    protected function message(): string
    {
        return 'Votre versement de '.self::ar($this->declaration->montant).' n\'a pas été validé. Motif : '.rtrim((string) $this->declaration->motif_refus, '.').'.';
    }

    protected function introductionCourriel(): string
    {
        return 'La scolarité a vérifié le versement que vous avez envoyé et n\'a pas pu le valider.';
    }

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        return [
            'Motif' => $this->declaration->motif_refus,
            'Montant' => self::ar($this->declaration->montant),
            'Pour' => $this->declaration->objet(),
            'Date du versement' => GabaritActe::dateLongue($this->declaration->date_versement),
            'N° de reçu' => $this->declaration->numero_recu,
            'Référence' => $this->declaration->reference,
        ];
    }

    protected function suiteCourriel(): string
    {
        return 'Vous pouvez corriger ces informations et les renvoyer depuis le menu « Mes paiements ».';
    }

    protected function lien(): string
    {
        return '/paiements?onglet=versements';
    }

    protected function categorie(): string
    {
        return 'paiement';
    }
}
