<?php

namespace App\Notifications;

use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\User;
use App\Support\GabaritActe;
use App\Support\ReglagesApplication;
use App\Support\TableauCourriel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * À un membre de la commission de lecture : le livre de thèse d'un doctorant est déposé à la scolarité.
 * Par e-mail, et dans la cloche s'il a un compte sur la plateforme (même adresse e-mail).
 */
class TransmissionLivreCommission extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Doctorant $doctorant, public MembreEquipe $membre, public ?string $precision = null) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? ($notifiable->actif ? ['database', 'mail'] : ['database']) : ['mail'];
    }

    /**
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function titre(): string
    {
        return 'Commission de lecture : livre de thèse de '.$this->doctorant->nomComplet();
    }

    public function message(): string
    {
        return 'Le livre de thèse de '.$this->doctorant->nomComplet().' a été déposé à la scolarité le '
            .GabaritActe::dateLongue($this->doctorant->livre_depose_le).'. Vous êtes membre de sa commission de lecture.'
            .($this->precision ? ' '.$this->precision : '');
    }

    /**
     * @return array{titre: string, message: string, lien: string, categorie: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['titre' => $this->titre(), 'message' => $this->message(), 'lien' => '/notifications', 'categorie' => 'these'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $doctorant = $this->doctorant->loadMissing('equipeAccueil');
        $nom = ReglagesApplication::nomPourCourriels();

        $message = (new MailMessage)
            ->subject($this->titre().', '.$nom)
            ->greeting('Bonjour '.$this->membre->nomAvecTitre().',')
            ->line(TableauCourriel::phrase(
                'Vous êtes membre de la commission de lecture de la thèse de :doctorant. Son livre a été déposé à la scolarité le :date.',
                ['doctorant' => $doctorant->nomComplet(), 'date' => GabaritActe::dateLongue($doctorant->livre_depose_le)],
            ))
            ->line(TableauCourriel::details([
                'Sujet' => $doctorant->sujet_these,
                'Équipe d\'accueil' => $doctorant->equipeAccueil?->sigle,
                'Directeur de thèse' => $doctorant->directeur_these,
            ]));

        if ($this->precision) {
            $message->line('Message de la scolarité : '.$this->precision);
        }

        return $message
            ->line('Merci de prendre contact avec la scolarité pour la lecture du livre et la date de la commission.')
            ->salutation("L'équipe de l'{$nom}");
    }
}
