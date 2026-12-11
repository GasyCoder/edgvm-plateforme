<?php

namespace App\Notifications;

use App\Models\ProcesVerbal;
use App\Models\User;
use App\Support\GabaritActe;
use App\Support\GenerateurFichesEvaluation;
use App\Support\ReglagesApplication;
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

    use Queueable;

    public function __construct(public ProcesVerbal $pv, public string $directeur, public ?string $messageScolarite = null) {}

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
        $nom = ReglagesApplication::nomPourCourriels();
        $resultat = new ResultatEvaluation($this->pv);

        $courriel = (new MailMessage)
            ->subject('Résultat d\'évaluation de '.$this->pv->doctorant->nomComplet().', '.$nom)
            ->greeting('Bonjour '.$this->directeur.',')
            ->line(TableauCourriel::phrase(
                'Pour information, voici le résultat de l\'évaluation du :date de :doctorant, dont vous dirigez la thèse. Le procès-verbal est joint.',
                ['date' => GabaritActe::dateLongue($this->pv->evalue_le), 'doctorant' => $this->pv->doctorant->nomComplet()],
            ))
            ->line(TableauCourriel::details(array_filter(
                [...$this->pv->detailsResultat(avecFrais: false), 'Message de la scolarité' => $this->messageScolarite],
                fn (?string $valeur) => filled($valeur),
            )))
            ->attachData(GenerateurFichesEvaluation::pdf($resultat->htmlPv()), 'pv-evaluation-'.$this->pv->evalue_le->toDateString().'.pdf', ['mime' => 'application/pdf']);

        if ($notifiable instanceof User && $notifiable->actif) {
            $courriel->action('Voir sur la plateforme', rtrim((string) config('app.frontend_url'), '/').'/doctorants/'.$this->pv->doctorant->uuid);
        }

        return $courriel->salutation("L'équipe de l'{$nom}");
    }
}
