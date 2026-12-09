<?php

namespace App\Notifications;

use App\Enums\RoleIntervenant;
use App\Enums\TypeSeance;
use App\Models\Passage;
use App\Support\GabaritActe;
use App\Support\TableauCourriel;
use Illuminate\Support\HtmlString;

/** Au doctorant : son passage à une séance (date, heure, lieu, modérateurs et jury). */
class ConvocationPassage extends NotificationPlateforme
{
    protected bool $parEmail = true;

    public function __construct(public Passage $passage) {}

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

    protected function introductionCourriel(): HtmlString
    {
        $seance = $this->passage->seance;

        $objet = $seance->type === TypeSeance::Soutenance ? 'pour soutenir votre thèse' : 'pour présenter vos travaux';

        return TableauCourriel::phrase(
            $seance->lieu
                ? 'Vous êtes convoqué(e) à la séance :seance le :date, de :horaire, :lieu, '.$objet.'.'
                : 'Vous êtes convoqué(e) à la séance :seance le :date, de :horaire, '.$objet.'.',
            [
                'seance' => $seance->intitule(),
                'date' => GabaritActe::dateLongue($this->passage->debut),
                'horaire' => $this->passage->debut->format('H:i').' à '.$this->passage->fin->format('H:i'),
                'lieu' => $seance->lieu,
            ],
        );
    }

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        return [
            'Sujet présenté' => $this->passage->sujet ?? $this->passage->doctorant->sujet_these,
            'Modération' => $this->passage->nomsIntervenants([RoleIntervenant::Moderateur]),
            'Jury' => $this->jury(),
        ];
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
