<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Canaux\CanalSms;
use App\Notifications\Concerns\RespecteRythme;
use App\Support\Courriel;
use App\Support\Sms;
use App\Support\TableauCourriel;
use App\Support\Telephone;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * Base des notifications de la plateforme : la cloche (base de données) est remplie tout de suite,
 * l'e-mail part par la file d'attente, comme le SMS si l'École l'a activé.
 */
abstract class NotificationPlateforme extends Notification implements ShouldQueue
{
    use Queueable, RespecteRythme;

    /** Trois essais par e-mail, espacés : une messagerie qui refuse un moment n'est pas assaillie de connexions */
    public int $tries = 3;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [120, 600];
    }

    /** Envoyer aussi par e-mail */
    protected bool $parEmail = false;

    /** Bouton « Voir sur la plateforme » dans l'e-mail (pas pour qui n'y a pas encore accès) */
    protected bool $avecBouton = true;

    /** Personne à qui l'e-mail est en train d'être écrit */
    protected ?User $destinataire = null;

    abstract protected function titre(): string;

    abstract protected function message(): string;

    abstract protected function lien(): string;

    abstract protected function categorie(): string;

    /**
     * Objet de l'e-mail, quand il peut en dire plus que le titre (une date, un numéro).
     */
    protected function objetCourriel(): string
    {
        return $this->titre();
    }

    /**
     * Phrase d'introduction de l'e-mail (par défaut, le message de la cloche).
     */
    protected function introductionCourriel(): string|HtmlString
    {
        return $this->message();
    }

    /**
     * Encadré de détails sous l'introduction de l'e-mail (libellé => valeur), facultatif.
     *
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        return [];
    }

    /**
     * Ce qu'il reste à faire, sous les détails, facultatif.
     */
    protected function suiteCourriel(): ?string
    {
        return null;
    }

    /**
     * SMS automatique de cette notification (clé de `Sms::AUTOMATIQUES`), envoyé si l'École l'a activé.
     */
    protected function cleSms(): ?string
    {
        return null;
    }

    /** Texte du SMS : court, sans montant ni lien. */
    public function toSms(User $notifiable): ?string
    {
        return null;
    }

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        $sms = $this->cleSms() !== null && $notifiable->recoitCourriels() && Telephone::mobile($notifiable->telephone) !== null && Sms::automatique($this->cleSms());

        return [
            'database',
            ...$this->parEmail && $notifiable->recoitCourriels() ? ['mail'] : [],
            ...$sms ? [CanalSms::class] : [],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    /**
     * @return array{titre: string, message: string, lien: string, categorie: string}
     */
    public function toArray(User $notifiable): array
    {
        return ['titre' => $this->titre(), 'message' => $this->message(), 'lien' => $this->lien(), 'categorie' => $this->categorie()];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $this->destinataire = $notifiable;

        $courriel = Courriel::message($this->objetCourriel(), 'Bonjour '.$notifiable->name.',', $this->titre())
            ->line($this->introductionCourriel());

        if ($details = array_filter($this->detailsCourriel(), fn (?string $valeur) => filled($valeur))) {
            $courriel->line(TableauCourriel::details($details));
        }

        if (filled($suite = $this->suiteCourriel())) {
            $courriel->line($suite);
        }

        /* Un candidat n'a pas encore accès à la plateforme : pas de bouton vers une page qu'il ne peut pas ouvrir */
        if ($this->avecBouton && $notifiable->actif) {
            $courriel->action('Voir sur la plateforme', Courriel::lien($this->lien()));
        }

        return $courriel;
    }

    protected static function ar(int $montant): string
    {
        return number_format($montant, 0, ',', "\u{00A0}")."\u{00A0}Ar";
    }
}
