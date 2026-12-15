<?php

namespace App\Notifications;

use App\Enums\RoleIntervenant;
use App\Enums\TypeSeance;
use App\Models\Passage;
use App\Models\User;
use App\Support\Courriel;
use App\Support\GabaritActe;
use App\Support\ProgrammeSeance;
use App\Support\TableauCourriel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Au doctorant : son passage à une séance (date, heure, lieu, modérateurs et jury), avec deux PDF :
 * convocation pour une présentation de projet ou une soutenance, programme détaillé pour une séance de communication ;
 * son programme personnel (son seul passage) et le programme complet de la séance.
 */
class ConvocationPassage extends NotificationPlateforme
{
    protected bool $parEmail = true;

    public function __construct(public Passage $passage) {}

    public function toMail(User $notifiable): MailMessage
    {
        $programme = ProgrammeSeance::individuel($this->passage);

        return ProgrammeSeance::joindreComplet(
            parent::toMail($notifiable)->attachData($programme->pdf(), $programme->nomFichier('pdf'), ['mime' => 'application/pdf']),
            $this->passage->seance,
        );
    }

    /**
     * L'e-mail n'est jamais parti (trois essais) : le passage redevient « non convoqué », pour que le prochain envoi le reprenne.
     */
    public function failed(?Throwable $exception = null): void
    {
        $this->passage->newQuery()->whereKey($this->passage->id)->update(['convoque_le' => null, 'convocation_empreinte' => null]);
    }

    protected function cleSms(): string
    {
        return 'convocation';
    }

    public function toSms(User $notifiable): ?string
    {
        $passage = $this->passage;

        if (! $passage->seance->type->convoque()) {
            return 'Programme : votre passage le '.$passage->debut->format('d/m/Y').' à '.$passage->debut->format('H:i')
                .($passage->seance->lieu ? ', '.$passage->seance->lieu : '').' ('.mb_strtolower($passage->seance->type->libelle()).'). Détails dans votre e-mail.';
        }

        return 'Convocation le '.$passage->debut->format('d/m/Y').' à '.$passage->debut->format('H:i')
            .($passage->seance->lieu ? ', '.$passage->seance->lieu : '').' ('.mb_strtolower($passage->seance->type->libelle()).'). Détails dans votre e-mail.';
    }

    protected function titre(): string
    {
        return $this->passage->seance->type->libelleEnvoi().' : '.$this->passage->seance->type->libelle();
    }

    protected function message(): string
    {
        $seance = $this->passage->seance;

        return 'Votre passage à « '.$seance->titre.' » est prévu le '.GabaritActe::dateLongue($this->passage->debut)
            .' de '.$this->passage->debut->format('H:i').' à '.$this->passage->fin->format('H:i')
            .($seance->lieu ? ', '.$seance->lieu : '').'.'
            .(($m = $this->passage->nomsIntervenants([RoleIntervenant::Moderateur])) ? ' Modération : '.$m.'.' : '')
            .(($j = $this->jury()) ? ' Jury : '.$j.'.' : '');
    }

    protected function objetCourriel(): string
    {
        return $this->titre().', '.GabaritActe::dateLongue($this->passage->debut).' à '.$this->passage->debut->format('H:i');
    }

    protected function introductionCourriel(): HtmlString
    {
        if (! $this->passage->seance->type->convoque()) {
            return TableauCourriel::phrase('Voici le programme détaillé de la séance :seance. Votre passage : :date à :heure, pour présenter vos travaux.', [
                'seance' => $this->passage->seance->intitule(),
                'date' => GabaritActe::dateLongue($this->passage->debut),
                'heure' => $this->passage->debut->format('H:i'),
            ]);
        }

        $objet = match (true) {
            $this->passage->seance->estSoutenance() => 'pour soutenir votre thèse',
            $this->passage->estCandidature() => 'pour présenter votre projet de thèse',
            default => 'pour présenter vos travaux',
        };

        return TableauCourriel::phrase('Vous êtes convoqué(e) le :date à :heure, '.$objet.'. Voici les informations de votre passage.', [
            'date' => GabaritActe::dateLongue($this->passage->debut),
            'heure' => $this->passage->debut->format('H:i'),
        ]);
    }

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        $seance = $this->passage->seance;
        $doctorant = $this->passage->doctorant;
        $candidat = $this->passage->estCandidature();
        $duree = (int) $this->passage->debut->diffInMinutes($this->passage->fin);

        return [
            'Séance' => $seance->intitule(),
            'Date' => Courriel::date($this->passage->debut),
            'Horaire' => $this->passage->debut->format('H:i').' à '.$this->passage->fin->format('H:i').' ('.$duree.' minutes)',
            'Déroulement' => $duree === $seance->duree_passage ? $seance->deroulementPassage() : null,
            'Lieu' => $seance->lieu ?: 'Précisé par la scolarité',
            $candidat ? 'N° de candidature' : 'Matricule' => $doctorant->matricule,
            $candidat ? 'Projet présenté' : 'Sujet présenté' => $this->passage->sujet ?: $doctorant->sujet_these,
            'Modération' => $this->passage->nomsIntervenants([RoleIntervenant::Moderateur]),
            'Jury' => $this->jury(),
        ];
    }

    protected function suiteCourriel(): string
    {
        return 'Votre programme personnel et le programme complet de la séance sont joints à cet e-mail, en PDF. En cas d\'empêchement, prévenez la scolarité dès que possible en répondant à ce message.';
    }

    /** Jury d'une séance de communication ; pour une soutenance, chaque nom avec son rôle. */
    private function jury(): string
    {
        return $this->passage->seance->type === TypeSeance::Soutenance
            ? $this->passage->juryDecrit()
            : $this->passage->nomsIntervenants([RoleIntervenant::Jury]);
    }

    protected function lien(): string
    {
        return '/seances/'.$this->passage->seance_id;
    }

    protected function categorie(): string
    {
        return 'seance';
    }
}
