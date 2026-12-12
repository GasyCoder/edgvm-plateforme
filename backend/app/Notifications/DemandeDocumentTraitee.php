<?php

namespace App\Notifications;

use App\Enums\StatutDemande;
use App\Models\DemandeDocument;

/**
 * Au doctorant (cloche et e-mail) : sa demande de document est délivrée (PDF), prête à retirer (papier) ou refusée.
 */
class DemandeDocumentTraitee extends NotificationPlateforme
{
    protected bool $parEmail = true;

    public function __construct(public DemandeDocument $demande) {}

    protected function titre(): string
    {
        return match ($this->demande->statut) {
            StatutDemande::Delivree => 'Document disponible',
            StatutDemande::Prete => 'Document prêt à retirer',
            default => 'Demande de document refusée',
        };
    }

    protected function message(): string
    {
        $document = $this->demande->document();

        return match ($this->demande->statut) {
            StatutDemande::Delivree => "{$document} est disponible : téléchargez-le dans vos actes.",
            StatutDemande::Prete => "{$document} (original avec cachet".($this->demande->exemplaires > 1 ? ", {$this->demande->exemplaires} exemplaires" : '').') est prêt : à retirer à la scolarité.',
            default => "Votre demande « {$document} » est refusée. Motif : ".rtrim((string) $this->demande->motif_refus, '.').'.',
        };
    }

    protected function lien(): string
    {
        return $this->demande->statut === StatutDemande::Delivree ? '/actes' : '/actes?onglet=demandes';
    }

    protected function categorie(): string
    {
        return 'demande';
    }
}
