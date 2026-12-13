<?php

namespace App\Notifications;

use App\Models\DeclarationVersement;
use App\Models\User;
use App\Support\Courriel;
use App\Support\GabaritActe;
use App\Support\ReglagesApplication;
use App\Support\TableauCourriel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;

/**
 * À la scolarité : un doctorant a envoyé un versement à vérifier. Cloche pour les comptes d'administration, et un seul
 * e-mail à l'adresse de contact de l'École (aux comptes d'administration si elle n'est pas renseignée).
 */
class NouvelleDeclarationVersement extends NotificationPlateforme
{
    public function __construct(public DeclarationVersement $declaration) {}

    /**
     * @param  Collection<int, User>  $administration
     */
    public static function prevenir(DeclarationVersement $declaration, Collection $administration): void
    {
        Notification::send($administration, new self($declaration));

        if (($contact = ReglagesApplication::texte('ecole.contact_email')) !== '') {
            Notification::route('mail', $contact)->notify(new self($declaration));
        }
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return ['mail'];
        }

        return ['database', ...ReglagesApplication::texte('ecole.contact_email') === '' && $notifiable->recoitCourriels() ? ['mail'] : []];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->declaration;
        $doctorant = $d->doctorant;

        $courriel = Courriel::message('Versement à vérifier : '.$doctorant->nomComplet(), titre: $this->titre())
            ->line(TableauCourriel::phrase(':doctorant a envoyé le reçu d\'un versement de :montant. Il attend votre vérification.', [
                'doctorant' => $doctorant->nomComplet(),
                'montant' => self::ar($d->montant),
            ]))
            ->line(TableauCourriel::details(array_filter([
                'Doctorant' => $doctorant->nomComplet(),
                'Matricule' => $doctorant->matricule,
                'Montant' => self::ar($d->montant),
                'Pour' => $d->objet(),
                'Date du versement' => GabaritActe::dateLongue($d->date_versement),
                'Mode' => $d->mode->libelle(),
                'N° de reçu' => $d->numero_recu,
                'Référence' => $d->reference,
                'Payeur' => $d->nom_payeur,
                'Message' => $d->message,
                'Attention' => DeclarationVersement::doublons(new Collection([$d]))[$d->id] ?? null,
            ], filled(...))))
            ->action('Vérifier le versement', Courriel::lien($this->lien()));

        /* Répondre à cet e-mail écrit au doctorant */
        if ($doctorant->user) {
            $courriel->replyTo = [[$doctorant->user->email, $doctorant->nomComplet()]];
        }

        return $courriel;
    }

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
