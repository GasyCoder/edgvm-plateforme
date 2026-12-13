<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\GabaritActe;
use Carbon\CarbonInterface;

/** Au doctorant en retard (au plus une fois par semaine), ou envoyé à la main depuis la situation des paiements. */
class RappelPaiement extends NotificationPlateforme
{
    protected bool $parEmail = true;

    public function __construct(public int $enRetard, public int $reste, public ?CarbonInterface $prochaineEcheance = null) {}

    protected function cleSms(): string
    {
        return 'rappel_paiement';
    }

    public function toSms(User $notifiable): ?string
    {
        return $this->enRetard > 0
            ? 'Des frais ont dépassé leur échéance. Merci de passer à la scolarité. Votre situation est sur la plateforme, menu Paiements.'
            : 'Pensez à la prochaine échéance de vos frais. Votre situation est sur la plateforme, menu Paiements.';
    }

    protected function titre(): string
    {
        return 'Rappel de paiement';
    }

    protected function message(): string
    {
        if ($this->enRetard > 0) {
            return self::ar($this->enRetard).' de frais ont dépassé leur échéance (reste total à payer : '.self::ar($this->reste).'). '
                .'Merci de régulariser auprès de la scolarité de l\'École.';
        }

        return 'Il vous reste '.self::ar($this->reste).' à payer'
            .($this->prochaineEcheance ? ', prochaine échéance le '.$this->prochaineEcheance->locale('fr')->translatedFormat('d F Y') : '')
            .'. Vous pouvez régler en un ou plusieurs versements auprès de la scolarité de l\'École.';
    }

    protected function introductionCourriel(): string
    {
        return $this->enRetard > 0
            ? 'Sauf erreur de notre part, une partie de vos frais a dépassé son échéance. Merci de régulariser votre situation.'
            : 'Voici le point sur vos frais de l\'année. Merci de penser à la prochaine échéance.';
    }

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        return [
            'Échéance dépassée' => $this->enRetard > 0 ? self::ar($this->enRetard) : null,
            'Reste total à payer' => self::ar($this->reste),
            'Prochaine échéance' => $this->prochaineEcheance ? GabaritActe::dateLongue($this->prochaineEcheance) : null,
            'Matricule' => $this->destinataire?->doctorant?->matricule,
            'Situation au' => GabaritActe::dateLongue(now()),
        ];
    }

    protected function suiteCourriel(): string
    {
        return 'Vous pouvez régler en un ou plusieurs versements auprès de la scolarité de l\'École. Si vous avez déjà payé, répondez à ce message avec votre justificatif.';
    }

    protected function lien(): string
    {
        return '/paiements';
    }

    protected function categorie(): string
    {
        return 'rappel';
    }
}
