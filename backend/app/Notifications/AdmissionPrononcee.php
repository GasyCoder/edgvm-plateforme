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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Au candidat admis : il devient doctorant. E-mail « Notification d'admission en première année de doctorat (D1) », dans les mêmes formes
 * que pour un admis en D2 ou D3 (ResultatEvaluation). Deux pièces jointes (demandées par l'utilisateur) : la lettre d'admission
 * et la liste signée des candidats admis de l'année ; jamais la fiche d'évaluation, qui reste à l'École (ModeleActe::RESERVES_ECOLE) ;
 * les documents communs de l'École (charte, fiche d'inscription...) sont seulement cités : ils se téléchargent
 * sur la plateforme, menu « Documents », pour garder un e-mail léger.
 * Essai (`essai`, EssayerAdmission) : à la scolarité seule, objet « Essai : », lettre marquée « APERÇU » ; rien n'est enregistré.
 */
class AdmissionPrononcee extends NotificationPlateforme
{
    /** Pièces jointes lourdes : le temps de les envoyer même sur une connexion lente (secondes). */
    public int $timeout = 300;

    protected bool $parEmail = true;

    /** @var Collection<int, DocumentEcole>|null */
    private ?Collection $documentsCites = null;

    private ListeCandidats|false|null $liste = null;

    public function __construct(public Doctorant $doctorant, public ?Acte $acte, public int $droits, public bool $avecInvitation = true, public ?string $lienEnvoyeLe = null, public bool $essai = false) {}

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
     * Texte de l'École (demandé par l'utilisateur, ne pas le réécrire), puis les faits utiles en encadré.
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
            ->line(TableauCourriel::details(array_filter($this->detailsCourriel(), fn (?string $valeur): bool => filled($valeur))))
            ->line(match (true) {
                $this->avecInvitation => 'Un second e-mail vous permet de choisir votre mot de passe pour accéder à la plateforme : votre dossier, vos paiements, vos actes et les documents de l\'École (menu « Documents »).',
                $this->lienEnvoyeLe !== null => 'Pour accéder à la plateforme, choisissez votre mot de passe avec le lien reçu par e-mail le '.$this->lienEnvoyeLe.' (« Votre accès à la plateforme ») : votre dossier, vos paiements, vos actes et les documents de l\'École (menu « Documents »).',
                default => 'Connectez-vous à la plateforme avec votre adresse e-mail pour retrouver votre dossier, vos paiements, vos actes et les documents de l\'École (menu « Documents »).',
            })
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

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        return [
            'Matricule' => $this->doctorant->matricule,
            'Lettre d\'admission' => $this->acte ? ($this->essai ? 'Numérotée à l\'admission' : 'N° '.$this->acte->numero).' (jointe à cet e-mail)' : null,
            'Liste des candidats admis' => $this->liste() ? 'Signée par la direction (jointe à cet e-mail)' : null,
            'Dossier d\'inscription' => ($documents = $this->documentsCites()->pluck('titre')->implode(', ')) !== '' ? $documents.' (sur la plateforme, menu « Documents »)' : null,
            'Droits d\'inscription' => $this->droits > 0 ? self::ar($this->droits).', à régler auprès de la scolarité' : null,
        ];
    }

    /** Liste des candidats admis de l'année, telle qu'elle est au moment de l'envoi. */
    private function liste(): ?ListeCandidats
    {
        $this->liste ??= ListeCandidats::admisDeLAnnee($this->doctorant) ?? false;

        return $this->liste ?: null;
    }

    /**
     * Documents de l'École cochés « admission » et visibles (charte de thèse, fiche d'inscription...), pour tous ou pour D1, cités dans l'e-mail.
     *
     * @return Collection<int, DocumentEcole>
     */
    private function documentsCites(): Collection
    {
        return $this->documentsCites ??= DocumentEcole::query()->where('joindre_admission', true)->where('visible_doctorants', true)->dansLOrdre()->get()
            ->filter(fn (DocumentEcole $document): bool => $document->concerne(['D1']))->values();
    }

    protected function lien(): string
    {
        return $this->documentsCites()->isNotEmpty() ? '/documents' : '/';
    }

    protected function categorie(): string
    {
        return 'admission';
    }
}
