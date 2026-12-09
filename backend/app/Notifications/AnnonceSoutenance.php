<?php

namespace App\Notifications;

use App\Models\Passage;
use App\Models\Seance;
use App\Support\GabaritActe;
use App\Support\TableauCourriel;
use Illuminate\Support\HtmlString;

/**
 * À tous les doctorants inscrits : annonce d'une soutenance de thèse (doctorant, titre, date, heure, lieu, jury).
 * Dans la cloche et par e-mail.
 */
class AnnonceSoutenance extends NotificationPlateforme
{
    protected bool $parEmail = true;

    public function __construct(public Seance $seance) {}

    protected function titre(): string
    {
        $passages = $this->seance->passages;

        return $passages->count() === 1
            ? 'Soutenance de thèse de '.$passages->first()->doctorant->nomComplet()
            : 'Soutenances de thèse du '.GabaritActe::dateLongue($this->seance->date);
    }

    protected function message(): string
    {
        $lignes = $this->seance->passages->map(fn (Passage $passage) => $passage->debut->format('H:i').' '.$passage->doctorant->nomComplet()
            .' : « '.($passage->sujet ?? $passage->doctorant->sujet_these).' »')->implode(' ; ');

        return 'Le '.GabaritActe::dateLongue($this->seance->date).($this->seance->lieu ? ', '.$this->seance->lieu : '').' : '.$lignes.'. Soutenance publique, vous êtes invité(e) à y assister.';
    }

    protected function introductionCourriel(): HtmlString
    {
        return TableauCourriel::phrase(
            $this->seance->lieu
                ? 'L\'École a le plaisir de vous inviter à la séance :seance le :date, :lieu. La soutenance est publique.'
                : 'L\'École a le plaisir de vous inviter à la séance :seance le :date. La soutenance est publique.',
            ['seance' => $this->seance->intitule(), 'date' => GabaritActe::dateLongue($this->seance->date), 'lieu' => $this->seance->lieu],
        );
    }

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        return $this->seance->passages->mapWithKeys(fn (Passage $passage) => [
            $passage->debut->format('H:i').', '.$passage->doctorant->nomComplet() => '« '.($passage->sujet ?? $passage->doctorant->sujet_these).' »'
                .(($jury = $passage->juryDecrit()) ? ' Jury : '.$jury.'.' : ''),
        ])->all();
    }

    protected function lien(): string
    {
        return '/seances/'.$this->seance->id;
    }

    protected function categorie(): string
    {
        return 'seance';
    }
}
