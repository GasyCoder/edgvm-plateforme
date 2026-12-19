<?php

namespace App\Notifications;

use App\Models\Acte;
use App\Models\Doctorant;
use App\Models\DocumentEcole;
use App\Models\User;
use App\Support\Courriel;
use App\Support\GabaritActe;
use App\Support\GenerateurPdfActes;
use App\Support\ListeCandidats;
use App\Support\ReglagesApplication;
use App\Support\TableauCourriel;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Au candidat admis : il devient doctorant. E-mail « Notification d'admission en première année de doctorat (D1) », dans les mêmes formes
 * que pour un admis en D2 ou D3 (ResultatEvaluation). Deux pièces jointes (demandées par l'utilisateur) : la lettre d'admission
 * et la liste signée des candidats admis de l'année ; jamais la fiche d'évaluation, qui reste à l'École (ModeleActe::RESERVES_ECOLE) ;
 * les documents communs de l'École (charte, fiche d'inscription...) se téléchargent sur la plateforme, menu « Documents » (bouton de l'e-mail).
 * Essai (`essai`, EssayerAdmission) : à la scolarité seule, objet « Essai : », lettre marquée « APERÇU » ; rien n'est enregistré.
 */
class AdmissionPrononcee extends NotificationPlateforme
{
    /** Pièces jointes lourdes : le temps de les envoyer même sur une connexion lente (secondes). */
    public int $timeout = 300;

    protected bool $parEmail = true;

    private ListeCandidats|false|null $liste = null;

    public function __construct(public Doctorant $doctorant, public ?Acte $acte, public int $droits, public bool $essai = false) {}

    /**
     * Essai : l'e-mail seul, à l'adresse de la scolarité.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? parent::via($notifiable) : ['mail'];
    }

    protected function titre(): string
    {
        return 'Admission en doctorat';
    }

    protected function message(): string
    {
        return 'Félicitations : le jury vous a déclaré admis(e). Vous êtes inscrit(e) en D1 (matricule '.$this->doctorant->matricule.')'
            .($this->droits > 0 ? ', droits d\'inscription à régler : '.self::ar($this->droits) : '').'.';
    }

    /**
     * Texte de l'École, seul (demandé par l'utilisateur, ne pas le réécrire). Ne rien y ajouter : avec un encadré (matricule, droits),
     * une phrase sur les pièces jointes ou sur le mot de passe, l'e-mail est jeté en route sans message de rejet alors que le serveur
     * l'a accepté (constaté le 18 décembre 2026). Matricule et droits sont dans la cloche, l'accès dans InvitationPlateforme.
     * Date limite : Paramètres > Application, comme pour les réinscriptions.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $compte = $notifiable instanceof User ? $notifiable : $this->doctorant->user;
        $appel = match ($this->doctorant->genre) {
            'F' => 'Madame',
            'M' => 'Monsieur',
            default => 'Madame, Monsieur',
        };
        $sigle = ReglagesApplication::texte('ecole.sigle');
        $ecole = ReglagesApplication::texte('ecole.nom').($sigle !== '' ? " ({$sigle})" : '');
        $limite = ReglagesApplication::texte('inscription.date_limite');

        $courriel = Courriel::message("Notification d'admission en première année de doctorat (D1)", $appel.' '.$this->doctorant->nomComplet().',', 'Admission en première année de doctorat (D1)')
            ->line(TableauCourriel::phrase("Nous avons le plaisir de vous informer que votre admission en première année de doctorat (D1) au sein de l'{$ecole} :valide.", ['valide' => 'est validée']))
            ->line('Les démarches d\'inscription administrative sont d\'ores et déjà ouvertes. Nous vous invitons à finaliser votre dossier d\'inscription auprès de la scolarité'
                .($limite !== '' ? ' avant la date limite fixée au '.GabaritActe::dateLongue(CarbonImmutable::parse($limite)) : '').'.')
            ->line("Restant à votre disposition pour tout renseignement complémentaire, nous vous prions d'agréer, {$appel}, l'expression de nos salutations distinguées.");

        if ($compte->actif) {
            $courriel->action('Voir sur la plateforme', Courriel::lien($this->lien()));
        }

        if ($this->essai) {
            $courriel->subject('Essai : '.$courriel->subject);
            array_unshift($courriel->introLines, TableauCourriel::phrase(':essai, envoyé à vous seulement : le candidat ne l\'a pas reçu et n\'est pas encore admis. Voici l\'e-mail tel qu\'il lui sera envoyé.', ['essai' => 'Ceci est un essai']));
        }

        if ($this->acte) {
            $courriel->attachData(GenerateurPdfActes::generer(collect([$this->acte]), apercu: $this->essai), 'lettre-admission-'.($this->essai ? 'essai' : str_replace('/', '-', $this->acte->numero)).'.pdf', ['mime' => 'application/pdf']);
        }

        if ($liste = $this->liste()) {
            $courriel->attachData($liste->pdfEnMemoire(), $liste->nomFichier(), ['mime' => 'application/pdf']);
        }

        return $courriel;
    }

    /** Liste des candidats admis de l'année, telle qu'elle est au moment de l'envoi. */
    private function liste(): ?ListeCandidats
    {
        $this->liste ??= ListeCandidats::admisDeLAnnee($this->doctorant) ?? false;

        return $this->liste ?: null;
    }

    /** Menu « Documents » s'il contient des pièces à fournir pour l'inscription en D1. */
    protected function lien(): string
    {
        return DocumentEcole::query()->where('visible_doctorants', true)->whereNull('archive_le')->get()->contains(fn (DocumentEcole $document): bool => $document->concerne(['D1'])) ? '/documents' : '/';
    }

    protected function categorie(): string
    {
        return 'admission';
    }
}
