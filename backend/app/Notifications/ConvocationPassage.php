<?php

namespace App\Notifications;

use App\Enums\RoleIntervenant;
use App\Enums\TypeSeance;
use App\Models\Passage;
use App\Models\User;
use App\Support\Courriel;
use App\Support\GabaritActe;
use App\Support\TableauCourriel;
use Illuminate\Support\HtmlString;

/** Au doctorant : son passage à une séance (date, heure, lieu, modérateurs et jury). */
class ConvocationPassage extends NotificationPlateforme
{
    protected bool $parEmail = true;

    public function __construct(public Passage $passage) {}

    protected function cleSms(): string
    {
        return 'convocation';
    }

    public function toSms(User $notifiable): ?string
    {
        $passage = $this->passage;

        return 'Convocation le '.$passage->debut->format('d/m/Y').' à '.$passage->debut->format('H:i')
            .($passage->seance->lieu ? ', '.$passage->seance->lieu : '').' ('.mb_strtolower($passage->seance->type->libelle()).'). Détails dans votre e-mail.';
    }

    protected function titre(): string
    {
        return 'Convocation : '.$this->passage->seance->type->libelle();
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
        $objet = match ($this->passage->seance->type) {
            TypeSeance::Soutenance => 'pour soutenir votre thèse',
            TypeSeance::PresentationProjet => 'pour présenter votre projet de thèse',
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
        $candidat = $seance->pourCandidats();

        return [
            'Séance' => $seance->intitule(),
            'Date' => Courriel::date($this->passage->debut),
            'Horaire' => $this->passage->debut->format('H:i').' à '.$this->passage->fin->format('H:i').' ('.(int) $this->passage->debut->diffInMinutes($this->passage->fin).' minutes)',
            'Lieu' => $seance->lieu ?: 'Précisé par la scolarité',
            $candidat ? 'N° de candidature' : 'Matricule' => $doctorant->matricule,
            $candidat ? 'Projet présenté' : 'Sujet présenté' => $this->passage->sujet ?: $doctorant->sujet_these,
            'Modération' => $this->passage->nomsIntervenants([RoleIntervenant::Moderateur]),
            'Jury' => $this->jury(),
        ];
    }

    protected function suiteCourriel(): string
    {
        return 'En cas d\'empêchement, prévenez la scolarité dès que possible en répondant à ce message.';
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
