<?php

namespace App\Notifications;

use App\Models\DeclarationVersement;

/** À la scolarité (cloche) : un doctorant a envoyé un versement à vérifier. */
class NouvelleDeclarationVersement extends NotificationPlateforme
{
    public function __construct(public DeclarationVersement $declaration) {}

    protected function titre(): string
    {
        return 'Versement à vérifier';
    }

    protected function message(): string
    {
        return $this->declaration->doctorant->nomComplet().' : '.self::ar($this->declaration->montant).' pour '.$this->declaration->objet()
            .' (réf. '.$this->declaration->referencePaiement().').';
    }

    protected function lien(): string
    {
        return '/paiements?onglet=a_verifier';
    }

    protected function categorie(): string
    {
        return 'paiement';
    }
}
