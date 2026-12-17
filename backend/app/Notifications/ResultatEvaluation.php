<?php

namespace App\Notifications;

use App\Models\Acte;
use App\Models\ProcesVerbal;
use App\Models\User;
use App\Support\GabaritActe;
use App\Support\GenerateurFichesEvaluation;
use App\Support\GenerateurPdfActes;
use App\Support\TableauCourriel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/**
 * Au doctorant : le résultat de son évaluation (avis du comité, admission, inscription suivante, suites),
 * dans la cloche et par e-mail, avec la fiche d'évaluation rédigée, signée par le directeur de l'École (pas de lettre d'admission). Sans fiche (modèle désactivé), la grille du PV est jointe (sans les remarques réservées à l'École).
 */
class ResultatEvaluation extends NotificationPlateforme
{
    /** Pièces jointes lourdes : le temps de les envoyer même sur une connexion lente (secondes). */
    public int $timeout = 300;

    protected bool $parEmail = true;

    public function __construct(public ProcesVerbal $pv, public ?string $messageScolarite = null, public ?Acte $fiche = null) {}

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
            'Le comité de suivi a rendu son avis sur votre évaluation du :date. '.self::piecesJointes($this->fiche, 'Votre'),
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
        return self::joindre(parent::toMail($notifiable), $this->pv, $this->fiche);
    }

    /**
     * Joint la fiche d'évaluation signée ; sans fiche, la grille du PV.
     */
    public static function joindre(MailMessage $courriel, ProcesVerbal $pv, ?Acte $fiche): MailMessage
    {
        if ($fiche === null) {
            return $courriel->attachData(GenerateurFichesEvaluation::pdf((new self($pv))->htmlPv()), 'pv-evaluation-'.$pv->evalue_le->toDateString().'.pdf', ['mime' => 'application/pdf']);
        }

        return $courriel->attachData(GenerateurPdfActes::generer(collect([$fiche])), 'fiche-evaluation-'.str_replace('/', '-', $fiche->numero).'.pdf', ['mime' => 'application/pdf']);
    }

    /**
     * « Votre fiche d'évaluation, signée, est jointe à cet e-mail. »
     */
    public static function piecesJointes(?Acte $fiche, string $possessif): string
    {
        return $fiche === null
            ? 'Le procès-verbal est joint à cet e-mail.'
            : "{$possessif} fiche d'évaluation, signée, est jointe à cet e-mail.";
    }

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
