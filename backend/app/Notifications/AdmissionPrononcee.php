<?php

namespace App\Notifications;

use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\DocumentEcole;
use App\Models\User;
use App\Support\GenerateurPdfActes;
use App\Support\ListeCandidats;
use App\Support\TableauCourriel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/**
 * Au candidat admis : il devient doctorant. Deux pièces jointes (demandées par l'utilisateur) : la lettre d'admission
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

    /**
     * L'objet cite les pièces jointes (demandé par l'utilisateur) :
     * « Admission en doctorat : lettre d'admission et liste des candidats admis », suivi du nom de l'École.
     */
    protected function objetCourriel(): string
    {
        $pieces = array_filter([
            $this->acte ? "lettre d'admission" : null,
            $this->liste() ? 'liste des candidats admis' : null,
        ]);

        return $this->titre().($pieces === [] ? '' : ' : '.implode(' et ', $pieces));
    }

    protected function message(): string
    {
        return 'Félicitations : le jury vous a déclaré admis(e). Vous êtes inscrit(e) en D1 (matricule '.$this->doctorant->matricule.')'
            .($this->droits > 0 ? ', droits d\'inscription à régler : '.self::ar($this->droits) : '').'.';
    }

    /**
     * Texte de l'École (demandé par l'utilisateur), en deux paragraphes ; « autorisé » ou « autorisée » selon le dossier.
     */
    protected function introductionCourriel(): HtmlString
    {
        $autorise = match ($this->doctorant->genre) {
            'F' => 'autorisée',
            'M' => 'autorisé',
            default => 'autorisé(e)',
        };

        return new HtmlString(
            TableauCourriel::phrase("À la suite de votre présentation du projet de thèse, l'École Doctorale Génie du Vivant et Modélisation a le plaisir de vous informer que votre candidature en doctorat :retenue.", [
                'retenue' => 'a été retenue',
            ])
            .'<br><br>'
            .TableauCourriel::phrase("À ce titre, vous êtes {$autorise} à vous inscrire en :niveau. Nous vous remercions de bien vouloir prendre immédiatement contact avec notre secrétariat principal afin de finaliser votre inscription.", [
                'niveau' => 'D1',
            ]),
        );
    }

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        return [
            'Matricule' => $this->doctorant->matricule,
            'Année universitaire' => AnneeUniversitaire::courante()?->libelle,
            'Équipe d\'accueil' => $this->doctorant->equipeAccueil ? $this->doctorant->equipeAccueil->sigle.', '.$this->doctorant->equipeAccueil->nom : null,
            'Sujet de thèse' => $this->doctorant->sujet_these,
            'Directeur de thèse' => $this->doctorant->directeur_these,
            'Lettre d\'admission' => $this->acte ? ($this->essai ? 'Numérotée à l\'admission' : 'N° '.$this->acte->numero).' (jointe à cet e-mail)' : null,
            'Liste des candidats admis' => $this->liste() ? 'Signée par la direction (jointe à cet e-mail)' : null,
            'Dossier d\'inscription' => ($documents = $this->documentsCites()->pluck('titre')->implode(', ')) !== '' ? $documents.' (sur la plateforme, menu « Documents »)' : null,
            'Droits d\'inscription' => $this->droits > 0 ? self::ar($this->droits).', à régler auprès de la scolarité' : null,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $courriel = parent::toMail($notifiable instanceof User ? $notifiable : $this->doctorant->user)->line(match (true) {
            $this->avecInvitation => 'Un second e-mail vous permet de choisir votre mot de passe pour accéder à la plateforme : votre dossier, vos paiements, vos actes et les documents de l\'École (menu « Documents »).',
            $this->lienEnvoyeLe !== null => 'Pour accéder à la plateforme, choisissez votre mot de passe avec le lien reçu par e-mail le '.$this->lienEnvoyeLe.' (« Votre accès à la plateforme ») : votre dossier, vos paiements, vos actes et les documents de l\'École (menu « Documents »).',
            default => 'Connectez-vous à la plateforme avec votre adresse e-mail pour retrouver votre dossier, vos paiements, vos actes et les documents de l\'École (menu « Documents »).',
        });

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
