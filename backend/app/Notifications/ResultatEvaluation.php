<?php

namespace App\Notifications;

use App\Enums\NiveauDoctorat;
use App\Models\Acte;
use App\Models\Inscription;
use App\Models\ProcesVerbal;
use App\Models\User;
use App\Support\Courriel;
use App\Support\FichesResultat;
use App\Support\GabaritActe;
use App\Support\GenerateurPdfActes;
use App\Support\ReglagesApplication;
use App\Support\TableauCourriel;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Au doctorant : le résultat de son évaluation (avis du comité, admission, inscription suivante, suites),
 * dans la cloche et par e-mail, avec la fiche d'évaluation rédigée, signée par le directeur de l'École (pas de lettre d'admission).
 * Sans fiche délivrée (modèle désactivé, inscription non validée), la fiche exportée au modèle de l'École est jointe, non signée.
 * L'e-mail est toujours une notification de l'École (demandé par l'utilisateur, plus de « Résultat de votre évaluation ») :
 * admis au niveau suivant (D2 ou D3, hors dérogation), notification d'admission avec la date limite des réinscriptions (Paramètres > Application) ;
 * sinon, notification de la décision du Conseil de l'École Doctorale ; sans décision saisie, ou avec une dérogation (la décision n'est
 * jamais annoncée, demandé par l'utilisateur), notification de l'avis du comité de suivi de thèse.
 * Envoyé à une autre adresse (`adresse`, saisie par la scolarité, demandé par l'utilisateur) : l'e-mail part à cette adresse seulement,
 * sans cloche sur le compte du doctorant.
 * Essai (`essai`) : à la scolarité seule, objet « Essai : », fiche marquée « APERÇU » ; rien n'est enregistré.
 */
class ResultatEvaluation extends NotificationPlateforme
{
    /** Pièces jointes lourdes : le temps de les envoyer même sur une connexion lente (secondes). */
    public int $timeout = 300;

    protected bool $parEmail = true;

    public function __construct(public ProcesVerbal $pv, public ?string $messageScolarite = null, public ?Acte $fiche = null, public ?string $adresse = null, public bool $essai = false) {}

    /**
     * Le compte reçoit la cloche et l'e-mail ; une autre adresse saisie reçoit l'e-mail seul.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? parent::via($notifiable) : ['mail'];
    }

    protected function titre(): string
    {
        return 'Résultat de votre évaluation';
    }

    protected function message(): string
    {
        return 'Évaluation du '.GabaritActe::dateLongue($this->pv->evalue_le).'. '.$this->pv->phraseResultat();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $appel = match ($this->pv->doctorant->genre) {
            'F' => 'Madame',
            'M' => 'Monsieur',
            default => 'Madame, Monsieur',
        };
        /* « Monsieur BEZARA Roussel Florent, » : le nom du doctorant après l'appel (demandé par l'utilisateur) */
        $salutation = $appel.' '.$this->pv->doctorant->nomComplet().',';
        $sigle = ReglagesApplication::texte('ecole.sigle');
        $ecole = ReglagesApplication::texte('ecole.nom').($sigle !== '' ? " ({$sigle})" : '');
        $resultat = $this->pv->detailsResultat();

        $niveau = $this->niveauAdmis();
        if ($niveau !== null) {
            $limite = ReglagesApplication::texte('inscription.date_limite');
            $courriel = Courriel::message("Notification d'admission en {$niveau}", $salutation, "Admission en {$niveau}")
                ->line(TableauCourriel::phrase("Nous avons le plaisir de vous informer que votre admission en {$niveau} au sein de l'{$ecole} :valide.", ['valide' => 'est validée']))
                ->line('Les démarches de réinscription administrative sont d\'ores et déjà ouvertes. Nous vous invitons à finaliser votre dossier de réinscription auprès de la scolarité'
                    .($limite !== '' ? ' avant la date limite fixée au '.GabaritActe::dateLongue(CarbonImmutable::parse($limite)) : '').'.')
                ->line('Veuillez consulter sur notre plateforme, dans le menu « Documents », toutes les pièces à fournir pour votre réinscription.');
            $details = ['Inscription' => $resultat['Inscription'] ?? null, 'Frais à régler' => $resultat['Frais à régler'] ?? null];
        } else {
            /* Pas d'admission au niveau suivant : la décision du Conseil, ou l'avis du comité seul (dérogation, décision pas encore saisie) */
            $decision = $this->pv->decisionSurFiche();
            $evaluation = "Au terme de l'évaluation de vos travaux de recherche doctorale, tenue le :date,";
            $courriel = $decision !== null
                ? Courriel::message("Notification de la décision du Conseil de l'École Doctorale", $salutation, 'Décision du Conseil')
                    ->line(TableauCourriel::phrase("{$evaluation} nous portons à votre connaissance la décision rendue par le Conseil de l'{$ecole} : :decision.", ['date' => GabaritActe::dateLongue($this->pv->evalue_le), 'decision' => $decision]))
                : Courriel::message("Notification de l'avis du comité de suivi de thèse", $salutation, 'Avis du comité de suivi de thèse')
                    ->line(TableauCourriel::phrase("{$evaluation} nous portons à votre connaissance l'avis émis par le comité de suivi de thèse de l'{$ecole} : :avis.", ['date' => GabaritActe::dateLongue($this->pv->evalue_le), 'avis' => $this->pv->avis_comite->libelle()]));
            if ($this->pv->concerneDerogation()) {
                $courriel->line('La poursuite de vos travaux relève de la procédure de dérogation. La scolarité de l\'École demeure à votre disposition pour toute précision relative à cette procédure.');
            }
            /* « ... dont nous vous invitons à prendre connaissance » faisait jeter l'e-mail avant Gmail, sans rejet : tout changement se vérifie par un essai reçu */
            $courriel->line(self::piecesJointes($this->fiche, 'Votre').' Elle consigne les observations et les recommandations du comité de suivi.');
            $details = ['Suites à donner' => $resultat['Suites à donner'] ?? null];
        }

        /* Les faits utiles sous le texte de l'École, puis le message de la scolarité */
        $details = array_filter([...$details, 'Message de la scolarité' => $this->messageScolarite], fn (?string $valeur): bool => filled($valeur));
        if ($details !== []) {
            $courriel->line(TableauCourriel::details($details));
        }

        $courriel->line("Restant à votre disposition pour tout renseignement complémentaire, nous vous prions d'agréer, {$appel}, l'expression de nos salutations distinguées.");

        if ($this->pv->doctorant->user?->actif) {
            $courriel->action('Voir sur la plateforme', Courriel::lien($this->lien()));
        }

        if ($this->essai) {
            $courriel->subject('Essai : '.$courriel->subject);
            array_unshift($courriel->introLines, TableauCourriel::phrase(':essai, envoyé à vous seulement : le doctorant ne l\'a pas reçu. Voici l\'e-mail tel qu\'il lui sera envoyé.', ['essai' => 'Ceci est un essai']));
        }

        return self::joindre($courriel, $this->pv, $this->fiche, $this->essai);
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
     * Joint la fiche d'évaluation signée ; sans fiche délivrée, la même fiche au modèle de l'École, non signée (jamais les remarques réservées à l'École).
     */
    public static function joindre(MailMessage $courriel, ProcesVerbal $pv, ?Acte $fiche, bool $essai = false): MailMessage
    {
        if ($fiche === null) {
            return $courriel->attachData(FichesResultat::pdf(collect([$pv])), 'fiche-evaluation-'.$pv->evalue_le->toDateString().'.pdf', ['mime' => 'application/pdf']);
        }

        return $courriel->attachData(GenerateurPdfActes::generer(collect([$fiche]), apercu: $essai), 'fiche-evaluation-'.($essai ? 'essai' : str_replace('/', '-', $fiche->numero)).'.pdf', ['mime' => 'application/pdf']);
    }

    /**
     * « Votre fiche d'évaluation, signée, est jointe à cet e-mail. »
     */
    public static function piecesJointes(?Acte $fiche, string $possessif): string
    {
        return $fiche === null
            ? "{$possessif} fiche d'évaluation est jointe à cet e-mail."
            : "{$possessif} fiche d'évaluation, signée, est jointe à cet e-mail.";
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
