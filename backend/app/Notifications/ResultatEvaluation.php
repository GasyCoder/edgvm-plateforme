<?php

namespace App\Notifications;

use App\Enums\NiveauDoctorat;
use App\Models\Acte;
use App\Models\Inscription;
use App\Models\ProcesVerbal;
use App\Models\User;
use App\Support\Courriel;
use App\Support\GabaritActe;
use App\Support\GenerateurFichesEvaluation;
use App\Support\GenerateurPdfActes;
use App\Support\ReglagesApplication;
use App\Support\TableauCourriel;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/**
 * Au doctorant : le résultat de son évaluation (avis du comité, admission, inscription suivante, suites),
 * dans la cloche et par e-mail, avec la fiche d'évaluation rédigée, signée par le directeur de l'École (pas de lettre d'admission). Sans fiche (modèle désactivé), la grille du PV est jointe (sans les remarques réservées à l'École).
 * Admis au niveau suivant (D2 ou D3, hors dérogation) : l'e-mail est la notification d'admission de l'École (demandé par l'utilisateur),
 * avec la date limite des réinscriptions (Paramètres > Application).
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
        $niveau = $this->niveauAdmis();
        if ($niveau === null) {
            return self::joindre(parent::toMail($notifiable), $this->pv, $this->fiche);
        }

        $appel = match ($this->pv->doctorant->genre) {
            'F' => 'Madame',
            'M' => 'Monsieur',
            default => 'Madame, Monsieur',
        };
        $limite = ReglagesApplication::texte('inscription.date_limite');
        $sigle = ReglagesApplication::texte('ecole.sigle');
        $ecole = ReglagesApplication::texte('ecole.nom').($sigle !== '' ? " ({$sigle})" : '');

        $courriel = Courriel::message("Notification d'admission en {$niveau}", $appel.',', "Admission en {$niveau}")
            ->line(TableauCourriel::phrase("Nous avons le plaisir de vous informer que votre admission en {$niveau} au sein de l'{$ecole} :valide.", ['valide' => 'est validée']))
            ->line('Les démarches de réinscription administrative sont d\'ores et déjà ouvertes. Nous vous invitons à finaliser votre dossier de réinscription auprès de la scolarité'
                .($limite !== '' ? ' avant la date limite fixée au '.GabaritActe::dateLongue(CarbonImmutable::parse($limite)) : '').'.');

        /* Les faits utiles sous le texte de l'École : inscription, frais à régler, message de la scolarité */
        $resultat = $this->pv->detailsResultat();
        $details = array_filter([
            'Inscription' => $resultat['Inscription'] ?? null,
            'Frais à régler' => $resultat['Frais à régler'] ?? null,
            'Message de la scolarité' => $this->messageScolarite,
        ], fn (?string $valeur): bool => filled($valeur));
        if ($details !== []) {
            $courriel->line(TableauCourriel::details($details));
        }

        $courriel->line("Restant à votre disposition pour tout renseignement complémentaire, nous vous prions d'agréer, {$appel}, l'expression de nos salutations distinguées.");

        if ($notifiable->actif) {
            $courriel->action('Voir sur la plateforme', Courriel::lien($this->lien()));
        }

        return self::joindre($courriel, $this->pv, $this->fiche);
    }

    /**
     * « deuxième année de doctorat (D2) » quand le doctorant est admis au niveau suivant (D2 ou D3, hors dérogation), sinon null.
     */
    public function niveauAdmis(): ?string
    {
        $suivante = $this->pv->admis ? $this->pv->inscriptionSuivante() : null;

        return match (true) {
            ! $suivante instanceof Inscription || $suivante->est_derogation => null,
            $suivante->niveau === NiveauDoctorat::D2 => 'deuxième année de doctorat (D2)',
            $suivante->niveau === NiveauDoctorat::D3 => 'troisième année de doctorat (D3)',
            default => null,
        };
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
