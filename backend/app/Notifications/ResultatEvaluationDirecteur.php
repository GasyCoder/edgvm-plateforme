<?php

namespace App\Notifications;

use App\Models\Acte;
use App\Models\ProcesVerbal;
use App\Models\User;
use App\Notifications\Concerns\RespecteRythme;
use App\Support\Courriel;
use App\Support\GabaritActe;
use App\Support\TableauCourriel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Au directeur de thèse, en copie : le résultat de l'évaluation de son doctorant. Par e-mail, et dans la cloche
 * s'il a un compte sur la plateforme (même adresse e-mail).
 */
class ResultatEvaluationDirecteur extends Notification implements ShouldQueue
{
    /** Pièces jointes lourdes : le temps de les envoyer même sur une connexion lente (secondes). */
    public int $timeout = 300;

    use Queueable, RespecteRythme;

    public function __construct(public ProcesVerbal $pv, public string $directeur, public ?string $messageScolarite = null, public ?Acte $fiche = null) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? ['database', 'mail'] : ['mail'];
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
    public function toArray(object $notifiable): array
    {
        return [
            'titre' => 'Résultat d\'évaluation : '.$this->pv->doctorant->nomComplet(),
            'message' => 'Évaluation du '.GabaritActe::dateLongue($this->pv->evalue_le).'. '.$this->pv->phraseResultat(),
            'lien' => '/doctorants/'.$this->pv->doctorant->uuid,
            'categorie' => 'evaluation',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $courriel = Courriel::message('Résultat d\'évaluation de '.$this->pv->doctorant->nomComplet(), $this->directeur.',')
            ->line(TableauCourriel::phrase(
                'Dans le cadre du suivi de la thèse de :doctorant, placée sous votre direction, nous portons à votre connaissance le résultat de l\'évaluation tenue le :date. '.ResultatEvaluation::piecesJointes($this->fiche, 'Sa'),
                ['date' => GabaritActe::dateLongue($this->pv->evalue_le), 'doctorant' => $this->pv->doctorant->nomComplet()],
            ))
            ->line(TableauCourriel::details(array_filter(
                [...$this->pv->detailsResultat(avecFrais: false), 'Message de la scolarité' => $this->messageScolarite],
                fn (?string $valeur) => filled($valeur),
            )))
            ->line("Nous vous remercions de l'attention portée à ces travaux et vous prions d'agréer, {$this->directeur}, l'expression de notre considération distinguée.");
        ResultatEvaluation::joindre($courriel, $this->pv, $this->fiche);

        if ($notifiable instanceof User && $notifiable->actif) {
            $courriel->action('Voir sur la plateforme', Courriel::lien('/doctorants/'.$this->pv->doctorant->uuid));
        }

        return $courriel;
    }
}
