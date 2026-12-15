<?php

namespace App\Notifications;

use App\Enums\RoleIntervenant;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\Concerns\RespecteRythme;
use App\Support\Courriel;
use App\Support\GabaritActe;
use App\Support\ProgrammeSeance;
use App\Support\TableauCourriel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * À un modérateur ou membre du jury : ses passages dans une séance, avec ces seuls passages en PDF. Par e-mail, et dans la cloche
 * s'il a un compte sur la plateforme (même adresse e-mail).
 */
class ConvocationIntervenant extends Notification implements ShouldQueue
{
    use Queueable, RespecteRythme;

    /** Trois essais, espacés (voir `NotificationPlateforme`) */
    public int $tries = 3;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [120, 600];
    }

    /**
     * @param  Collection<int, Passage>  $passages
     */
    public function __construct(public Seance $seance, public MembreEquipe $membre, public Collection $passages) {}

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

    public function titre(): string
    {
        return $this->seance->type->libelleEnvoi().' : '.$this->seance->type->libelle();
    }

    public function message(): string
    {
        $lignes = $this->passages->map(function (Passage $passage): string {
            $role = mb_strtolower($this->role($passage));

            return $passage->debut->format('H:i').'-'.$passage->fin->format('H:i').' '.$passage->doctorant->nomComplet().' ('.$role.')';
        })->implode(' ; ');

        return 'Vous intervenez à « '.$this->seance->titre.' » le '.GabaritActe::dateLongue($this->seance->date)
            .($this->seance->lieu ? ', '.$this->seance->lieu : '').' : '.$lignes.'.';
    }

    /**
     * @return array{titre: string, message: string, lien: string, categorie: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['titre' => $this->titre(), 'message' => $this->message(), 'lien' => '/seances/'.$this->seance->id, 'categorie' => 'seance'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $debut = $this->passages->min('debut');
        $programme = ProgrammeSeance::deIntervenant($this->seance, $this->membre);
        $message = Courriel::message($this->titre().', '.GabaritActe::dateLongue($this->seance->date).' à '.$debut->format('H:i'), 'Bonjour '.$this->membre->nomAvecTitre().',', $this->titre())
            ->line(TableauCourriel::phrase('L\'École vous remercie d\'intervenir à la séance :seance le :date.', [
                'seance' => $this->seance->intitule(),
                'date' => GabaritActe::dateLongue($this->seance->date),
            ]))
            ->line(TableauCourriel::details([
                'Date' => Courriel::date($this->seance->date),
                'Horaire' => $debut->format('H:i').' à '.$this->passages->max('fin')->format('H:i'),
                'Lieu' => $this->seance->lieu ?: 'Précisé par la scolarité',
                'Vos passages' => $this->passages->count() > 1 ? $this->passages->count().' passages, ci-dessous' : '1 passage, ci-dessous',
            ]))
            ->line(TableauCourriel::tableau(['Horaire', $this->seance->pourCandidats() ? 'Nom' : 'Doctorant', 'Niveau', 'Sujet', 'Rôle'], $this->passages->map(fn (Passage $passage) => [
                $passage->debut->format('H:i').'-'.$passage->fin->format('H:i'),
                $passage->doctorant->nomComplet(),
                $passage->doctorant->estCandidat() ? 'Candidat' : ($passage->doctorant->niveauConnu() ?: 'Non inscrit').($passage->cas_special && $this->seance->pourCandidats() ? ', cas spécial' : ''),
                $passage->sujet ?: $passage->doctorant->sujet_these,
                $this->role($passage),
            ])->all(), ['serree', '32%', 'serree', 'masquable', 'serree']))
            ->line('Vos passages et le programme complet de la séance sont joints à cet e-mail, en PDF. En cas d\'empêchement, prévenez la scolarité dès que possible en répondant à ce message.')
            ->attachData($programme->pdf(), 'programme-'.Str::limit(Str::slug($this->membre->nom), 80, '').'-'.$this->seance->date->toDateString().'.pdf', ['mime' => 'application/pdf']);
        ProgrammeSeance::joindreComplet($message, $this->seance);

        if ($notifiable instanceof User && $notifiable->actif) {
            $message->action('Voir sur la plateforme', Courriel::lien('/seances/'.$this->seance->id));
        }

        return $message;
    }

    /** Rôle de la personne dans ce passage : « Modération », « Jury », « Président du jury »... */
    private function role(Passage $passage): string
    {
        $role = RoleIntervenant::tryFrom((string) $passage->intervenants->firstWhere('id', $this->membre->id)?->pivot->role);

        return $role === RoleIntervenant::Moderateur || $role === null ? 'Modération' : $role->libelle();
    }
}
