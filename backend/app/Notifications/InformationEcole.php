<?php

namespace App\Notifications;

use App\Models\Diffusion;
use App\Models\PieceDiffusion;
use App\Models\User;
use App\Support\Courriel;
use App\Support\TableauCourriel;
use Illuminate\Mail\Attachment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * E-mail écrit par l'École (menu « E-mails »). Dans la cloche pour un compte ; par e-mail vers l'adresse de chaque personne,
 * qu'elle ait un compte ou non. L'envoi est étalé par `App\Jobs\EnvoyerDiffusion`.
 */
class InformationEcole extends Notification
{
    public function __construct(public Diffusion $diffusion, public ?string $nom = null, public bool $avecBouton = false, public bool $essai = false) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? ['database'] : ['mail'];
    }

    /**
     * @return array{titre: string, message: string, lien: string, categorie: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titre' => $this->diffusion->objet ?: 'Message de l\'École',
            'message' => Str::limit($this->diffusion->texte() ?: (string) $this->diffusion->texte_sms, 200),
            'lien' => '/messages/'.$this->diffusion->id,
            'categorie' => 'message',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $diffusion = $this->diffusion->loadMissing(['pieces', 'seance']);
        $courriel = Courriel::message(($this->essai ? 'Essai : ' : '').$diffusion->objet, $this->nom ? "Bonjour {$this->nom}," : 'Bonjour,', $diffusion->objet);

        if ($details = $diffusion->details()) {
            $courriel->line(TableauCourriel::details($details));
        }

        /* Sur une seule ligne : le texte reste du HTML, sans être relu comme du Markdown */
        $courriel->line(new HtmlString('<div class="message-ecole">'.preg_replace('/\s*\R\s*/u', ' ', (string) $diffusion->contenu).'</div>'));

        if ($diffusion->pieces->isNotEmpty()) {
            $courriel->line(($diffusion->pieces->count() > 1 ? 'Pièces jointes : ' : 'Pièce jointe : ').$diffusion->pieces->pluck('nom_original')->implode(', '));
            $diffusion->pieces->each(fn (PieceDiffusion $piece) => $courriel->attach(
                Attachment::fromStorageDisk(PieceDiffusion::DISQUE, $piece->chemin)->as($piece->nom_original)->withMime($piece->type_mime),
            ));
        }

        return $this->avecBouton ? $courriel->action('Voir sur la plateforme', Courriel::lien('/messages/'.$diffusion->id)) : $courriel;
    }
}
