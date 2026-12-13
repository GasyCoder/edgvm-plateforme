<?php

namespace App\Notifications;

use App\Models\DeclarationVersement;
use App\Models\User;
use App\Support\GabaritActe;
use App\Support\TableauCourriel;
use Illuminate\Support\HtmlString;

/** Au doctorant (e-mail seul) : son reçu est bien arrivé à la scolarité, qui doit encore le vérifier. */
class DeclarationVersementEnvoyee extends NotificationPlateforme
{
    public function __construct(public DeclarationVersement $declaration) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return $notifiable->recoitCourriels() ? ['mail'] : [];
    }

    protected function titre(): string
    {
        return 'Reçu bien envoyé';
    }

    protected function message(): string
    {
        return 'Votre reçu de versement de '.self::ar($this->declaration->montant).' est en cours de vérification.';
    }

    protected function introductionCourriel(): HtmlString
    {
        return TableauCourriel::phrase('Votre reçu de versement de :montant est bien arrivé à la scolarité. Il est en cours de vérification.', [
            'montant' => self::ar($this->declaration->montant),
        ]);
    }

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        return [
            'Montant' => self::ar($this->declaration->montant),
            'Pour' => $this->declaration->objet(),
            'Date du versement' => GabaritActe::dateLongue($this->declaration->date_versement),
            'Mode' => $this->declaration->mode->libelle(),
            'N° de reçu' => $this->declaration->numero_recu,
            'Référence' => $this->declaration->reference,
            'Payeur' => $this->declaration->nom_payeur,
        ];
    }

    protected function suiteCourriel(): string
    {
        return 'Le paiement s\'ajoutera à votre dossier après cette vérification. Vous recevrez un e-mail dès que la scolarité aura répondu. Gardez l\'original de votre reçu.';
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
