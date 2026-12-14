<?php

namespace App\Notifications;

use App\Models\Passage;
use App\Models\Seance;
use App\Support\Courriel;
use App\Support\GabaritActe;
use App\Support\ProgrammeSeance;
use App\Support\TableauCourriel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Programme d'une séance en PDF, envoyé par la scolarité à une adresse qu'elle a saisie. Ce n'est pas une convocation.
 * Envoyé depuis le passage d'un doctorant, l'e-mail lui rappelle aussi son horaire.
 */
class ProgrammeSeanceEnvoye extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Seance $seance, public ?Passage $passage = null) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $programme = ProgrammeSeance::complet($this->seance);
        $date = GabaritActe::dateLongue($this->seance->date);
        $doctorant = $this->passage?->doctorant;

        return Courriel::message('Programme : '.$this->seance->titre.', '.$date, $doctorant ? 'Bonjour '.$doctorant->nomComplet().',' : 'Bonjour,', 'Programme de la séance')
            ->line(TableauCourriel::phrase('Vous trouverez ci-joint, en PDF, le programme de la séance :seance le :date.', [
                'seance' => $this->seance->intitule(),
                'date' => $date,
            ]))
            ->line(TableauCourriel::details(array_filter([
                'Date' => Courriel::date($this->seance->date),
                'Horaire' => $programme->horaire(),
                'Lieu' => $this->seance->lieu ?: 'Précisé par la scolarité',
                'Votre passage' => $this->passage ? $this->passage->debut->format('H:i').' à '.$this->passage->fin->format('H:i') : null,
            ])))
            ->line('Pour toute question, répondez à ce message.')
            ->attachData($programme->pdfEnMemoire(), $programme->nomFichier('pdf'), ['mime' => 'application/pdf']);
    }
}
