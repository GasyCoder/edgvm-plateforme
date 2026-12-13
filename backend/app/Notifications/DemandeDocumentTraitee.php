<?php

namespace App\Notifications;

use App\Enums\FormatDemande;
use App\Enums\StatutDemande;
use App\Models\DemandeDocument;
use App\Models\User;
use App\Support\GabaritActe;

/**
 * Au doctorant (cloche et e-mail) : sa demande de document est délivrée (PDF), prête à retirer (papier) ou refusée.
 */
class DemandeDocumentTraitee extends NotificationPlateforme
{
    protected bool $parEmail = true;

    public function __construct(public DemandeDocument $demande) {}

    protected function cleSms(): string
    {
        return 'document_pret';
    }

    public function toSms(User $notifiable): ?string
    {
        return match ($this->demande->statut) {
            StatutDemande::Delivree => 'Votre document est disponible sur la plateforme, menu Mes actes.',
            StatutDemande::Prete => 'Votre document est prêt : à retirer à la scolarité.',
            default => null,
        };
    }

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

    protected function objetCourriel(): string
    {
        return $this->titre().' : '.$this->demande->document();
    }

    protected function introductionCourriel(): string
    {
        return match ($this->demande->statut) {
            StatutDemande::Delivree => 'Le document que vous avez demandé est délivré. Vous pouvez le télécharger sur la plateforme, menu « Mes actes ».',
            StatutDemande::Prete => 'Le document que vous avez demandé est prêt. Vous pouvez le retirer à la scolarité de l\'École.',
            default => 'Votre demande de document n\'a pas pu être acceptée.',
        };
    }

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        $demande = $this->demande->loadMissing(['acte', 'modele']);
        $refusee = ! in_array($demande->statut, [StatutDemande::Delivree, StatutDemande::Prete], true);

        return [
            'Document' => $demande->document(),
            'N° de l\'acte' => $demande->acte?->numero,
            'Format' => $demande->format->libelle(),
            'Exemplaires' => $demande->format === FormatDemande::Papier ? (string) $demande->exemplaires : null,
            'Demandé le' => GabaritActe::dateLongue($demande->created_at),
            'Motif du refus' => $refusee ? $demande->motif_refus : null,
        ];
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
