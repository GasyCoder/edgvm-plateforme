<?php

namespace App\Notifications;

use App\Models\DemandeDocument;

/** À la scolarité (cloche) : un doctorant demande un document. */
class NouvelleDemandeDocument extends NotificationPlateforme
{
    public function __construct(public DemandeDocument $demande) {}

    protected function titre(): string
    {
        return 'Demande de document';
    }

    protected function message(): string
    {
        return $this->demande->doctorant->nomComplet().' demande : '.$this->demande->document().' ('.mb_strtolower($this->demande->format->libelle())
            .($this->demande->exemplaires > 1 ? ', '.$this->demande->exemplaires.' exemplaires' : '').').';
    }

    protected function lien(): string
    {
        return '/demandes';
    }

    protected function categorie(): string
    {
        return 'demande';
    }
}
