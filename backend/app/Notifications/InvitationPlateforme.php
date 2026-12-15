<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\RespecteRythme;
use App\Support\Courriel;
use App\Support\GabaritActe;
use App\Support\ReglagesApplication;
use App\Support\TableauCourriel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitationPlateforme extends Notification implements ShouldQueue
{
    use Queueable, RespecteRythme;

    public function __construct(public string $jeton) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function lien(User $notifiable): string
    {
        return config('app.frontend_url').'/mot-de-passe/'.$this->jeton.'?email='.urlencode($notifiable->email).'&premier=1';
    }

    public function toMail(User $notifiable): MailMessage
    {
        $limite = now()->addMinutes((int) config('auth.passwords.invitations.expire'));

        return Courriel::message('Votre accès à la plateforme', 'Bonjour '.$notifiable->name.',')
            ->line('Un compte a été créé pour vous sur la plateforme de l\''.ReglagesApplication::texte('ecole.nom').'. Choisissez votre mot de passe pour y accéder.')
            ->line(TableauCourriel::details([
                'Votre identifiant' => $notifiable->email,
                'Type de compte' => $notifiable->role->libelle(),
                'Lien valable jusqu\'au' => GabaritActe::dateLongue($limite).' à '.$limite->format('H:i'),
            ]))
            ->action('Choisir mon mot de passe', $this->lien($notifiable))
            ->line('Passé ce délai, demandez un nouveau lien à la scolarité ou utilisez « Mot de passe oublié ».');
    }
}
