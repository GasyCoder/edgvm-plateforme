<?php

namespace App\Notifications\Canaux;

use App\Notifications\Canaux\Contrats\EnvoiSms;
use App\Support\Telephone;
use App\Support\TexteSms;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Canal « SMS » des notifications : la notification fournit toSms(), le destinataire son numéro (« telephone », E.164).
 * Un SMS qui échoue n'est ni réessayé (payant) ni bloquant : la cloche et l'e-mail portent déjà l'information.
 */
class CanalSms
{
    public function __construct(private EnvoiSms $envoi) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $numero = Telephone::mobile($notifiable->telephone ?? null);
        $texte = method_exists($notification, 'toSms') ? $notification->toSms($notifiable) : null;

        if ($numero === null || blank($texte)) {
            return;
        }

        try {
            $this->envoi->envoyer($numero, TexteSms::preparer($texte));
        } catch (SmsImpossible $exception) {
            Log::warning('SMS automatique non envoyé', ['notification' => $notification::class, 'raison' => $exception->getMessage()]);
        }
    }
}
