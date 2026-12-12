<?php

namespace App\Notifications;

use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Support\AvisSoutenance;
use App\Support\Courriel;
use App\Support\GabaritActe;
use App\Support\TableauCourriel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * À tous les doctorants inscrits : annonce d'une soutenance de thèse (doctorant, titre, date, heure, lieu, jury).
 * Dans la cloche et par e-mail, avec l'avis de soutenance signé en pièce jointe (celui des soutenances complètes).
 */
class AnnonceSoutenance extends NotificationPlateforme
{
    protected bool $parEmail = true;

    public int $tries = 3;

    /** @var array<int, int> Nouvel essai après 2 puis 10 minutes : un processus d'envoi lancé avant une mise à jour a le temps de redémarrer */
    public array $backoff = [120, 600];

    public function __construct(public Seance $seance) {}

    public function toMail(User $notifiable): MailMessage
    {
        $courriel = parent::toMail($notifiable);
        $completes = $this->completes();

        return $completes->isEmpty()
            ? $courriel
            : $courriel->attachData(AvisSoutenance::pdf($completes, signature: true), AvisSoutenance::nomFichier($completes), ['mime' => 'application/pdf']);
    }

    protected function suiteCourriel(): ?string
    {
        return match ($this->completes()->count()) {
            0 => null,
            1 => 'L\'avis de soutenance est joint à cet e-mail, en PDF.',
            default => 'Les avis de soutenance sont joints à cet e-mail, dans un même PDF.',
        };
    }

    /**
     * Soutenances dont l'avis peut être publié (titre, lieu, président du jury).
     *
     * @return Collection<int, Passage>
     */
    private function completes(): Collection
    {
        return $this->seance->loadMissing(['passages.doctorant.equipeAccueil', 'passages.intervenants'])->passages->toBase()
            ->each(fn (Passage $passage) => $passage->setRelation('seance', $this->seance))
            ->filter(fn (Passage $passage): bool => AvisSoutenance::manques($passage) === [])->values();
    }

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

    protected function objetCourriel(): string
    {
        return $this->seance->passages->count() === 1 ? $this->titre().', '.GabaritActe::dateLongue($this->seance->date) : $this->titre();
    }

    protected function introductionCourriel(): HtmlString
    {
        return TableauCourriel::phrase('L\'École a le plaisir de vous inviter à la séance :seance le :date. La soutenance est publique.', [
            'seance' => $this->seance->intitule(),
            'date' => GabaritActe::dateLongue($this->seance->date),
        ]);
    }

    /**
     * Une ligne par information pour une seule soutenance ; une ligne par doctorant s'il y en a plusieurs.
     *
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        $passages = $this->seance->passages;
        $ou = ['Date' => Courriel::date($this->seance->date), 'Lieu' => $this->seance->lieu];
        $titre = fn (Passage $passage): string => (string) ($passage->sujet ?: $passage->doctorant->sujet_these);

        if ($passages->count() === 1) {
            $passage = $passages->first();

            return [
                'Doctorant' => $passage->doctorant->nomComplet(),
                'Titre de la thèse' => $titre($passage),
                'Équipe d\'accueil' => $passage->doctorant->loadMissing('equipeAccueil')->equipeAccueil?->nom,
                'Date' => $ou['Date'],
                'Heure' => $passage->debut->format('H:i'),
                'Lieu' => $ou['Lieu'],
                'Jury' => $passage->juryDecrit(),
            ];
        }

        return [...$ou, ...$passages->mapWithKeys(fn (Passage $passage) => [
            $passage->debut->format('H:i').', '.$passage->doctorant->nomComplet() => '« '.$titre($passage).' »'.(($jury = $passage->juryDecrit()) ? ' Jury : '.$jury.'.' : ''),
        ])->all()];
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
