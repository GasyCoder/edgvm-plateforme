<?php

namespace App\Notifications;

use App\Models\ProcesVerbal;
use App\Models\User;
use App\Support\GabaritActe;
use App\Support\GenerateurFichesEvaluation;
use App\Support\TableauCourriel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/**
 * Au doctorant : le résultat de son évaluation (avis du comité, admission, inscription suivante, suites),
 * dans la cloche et par e-mail, avec le PV en PDF (sans les remarques réservées à l'École).
 */
class ResultatEvaluation extends NotificationPlateforme
{
    /** Pièces jointes lourdes : le temps de les envoyer même sur une connexion lente (secondes). */
    public int $timeout = 300;

    protected bool $parEmail = true;

    public function __construct(public ProcesVerbal $pv, public ?string $messageScolarite = null) {}

    protected function titre(): string
    {
        return 'Résultat de votre évaluation';
    }

    protected function message(): string
    {
        return 'Évaluation du '.GabaritActe::dateLongue($this->pv->evalue_le).'. '.$this->pv->phraseResultat();
    }

    protected function introductionCourriel(): HtmlString
    {
        return TableauCourriel::phrase(
            'Le comité de suivi a rendu son avis sur votre évaluation du :date. Le procès-verbal est joint à cet e-mail.',
            ['date' => GabaritActe::dateLongue($this->pv->evalue_le)],
        );
    }

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        return [...$this->pv->detailsResultat(), 'Message de la scolarité' => $this->messageScolarite];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return parent::toMail($notifiable)
            ->attachData(GenerateurFichesEvaluation::pdf($this->htmlPv()), 'pv-evaluation-'.$this->pv->evalue_le->toDateString().'.pdf', ['mime' => 'application/pdf']);
    }

    /**
     * PV mis en page pour le doctorant : jamais les remarques réservées à l'École doctorale.
     */
    public function htmlPv(): string
    {
        return GenerateurFichesEvaluation::html(collect([$this->pv->loadMissing(['doctorant.equipeAccueil', 'passage.seance', 'passage.intervenants'])]), remarquesEcole: false);
    }

    protected function lien(): string
    {
        return '/';
    }

    protected function categorie(): string
    {
        return 'evaluation';
    }
}
