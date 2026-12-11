<?php

namespace App\Notifications;

use App\Models\Acte;
use App\Models\Doctorant;
use App\Models\DocumentEcole;
use App\Models\User;
use App\Support\GenerateurPdfActes;
use App\Support\TableauCourriel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/** Au candidat admis : il devient doctorant ; l'attestation d'admission est jointe à l'e-mail. */
class AdmissionPrononcee extends NotificationPlateforme
{
    /** Pièces jointes lourdes : le temps de les envoyer même sur une connexion lente (secondes). */
    public int $timeout = 300;

    protected bool $parEmail = true;

    /** @var Collection<int, DocumentEcole>|null */
    private ?Collection $documentsJoints = null;

    public function __construct(public Doctorant $doctorant, public ?Acte $acte, public int $droits, public ?Acte $fiche = null, public bool $avecInvitation = true) {}

    protected function titre(): string
    {
        return 'Admission en doctorat';
    }

    protected function message(): string
    {
        return 'Félicitations : le jury vous a déclaré admis(e). Vous êtes inscrit(e) en D1 (matricule '.$this->doctorant->matricule.')'
            .($this->droits > 0 ? ', droits d\'inscription à régler : '.self::ar($this->droits) : '').'.';
    }

    protected function introductionCourriel(): HtmlString
    {
        return TableauCourriel::phrase('Félicitations : après la présentation de votre projet de thèse, le jury vous a déclaré :admis. Vous êtes désormais doctorant(e) de l\'École, inscrit(e) en :niveau.', [
            'admis' => 'admis(e)',
            'niveau' => 'première année (D1)',
        ]);
    }

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        return [
            'Matricule' => $this->doctorant->matricule,
            'Équipe d\'accueil' => $this->doctorant->equipeAccueil?->sigle,
            'Attestation d\'admission' => $this->acte ? 'N° '.$this->acte->numero.' (jointe à cet e-mail)' : null,
            'Fiche d\'évaluation' => $this->fiche ? 'N° '.$this->fiche->numero.' (jointe à cet e-mail)' : null,
            'Dossier d\'inscription' => ($documents = $this->documentsJoints()->pluck('titre')->implode(', ')) !== '' ? $documents.' (joints à cet e-mail)' : null,
            'Droits d\'inscription' => $this->droits > 0 ? self::ar($this->droits).', à régler auprès de la scolarité' : null,
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $courriel = parent::toMail($notifiable)->line($this->avecInvitation
            ? 'Un second e-mail vous permet de choisir votre mot de passe pour accéder à la plateforme : votre dossier, vos paiements et vos actes.'
            : 'Connectez-vous à la plateforme avec votre adresse e-mail pour retrouver votre dossier, vos paiements et vos actes.');

        if ($this->acte) {
            $courriel->attachData(GenerateurPdfActes::generer(collect([$this->acte])), 'attestation-admission-'.str_replace('/', '-', $this->acte->numero).'.pdf', ['mime' => 'application/pdf']);
        }

        foreach ($this->documentsJoints() as $document) {
            if (Storage::disk(DocumentEcole::DISQUE)->exists($document->chemin)) {
                $courriel->attachData(Storage::disk(DocumentEcole::DISQUE)->get($document->chemin), $document->nom_original, ['mime' => $document->type_mime]);
            }
        }

        if ($this->fiche) {
            $courriel->attachData(GenerateurPdfActes::generer(collect([$this->fiche])), 'fiche-evaluation-'.str_replace('/', '-', $this->fiche->numero).'.pdf', ['mime' => 'application/pdf']);
        }

        return $courriel;
    }

    /**
     * Documents de l'École cochés « joindre à l'e-mail d'admission » (charte de thèse, fiche d'inscription...).
     *
     * @return Collection<int, DocumentEcole>
     */
    private function documentsJoints(): Collection
    {
        return $this->documentsJoints ??= DocumentEcole::query()->where('joindre_admission', true)->dansLOrdre()->get();
    }

    protected function lien(): string
    {
        return '/';
    }

    protected function categorie(): string
    {
        return 'admission';
    }
}
