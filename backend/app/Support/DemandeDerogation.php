<?php

namespace App\Support;

use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Enums\TypeInscription;
use App\Http\Requests\BasculeDerogationRequest;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

/**
 * Demande de dérogation adressée à la Directrice de l'École par un doctorant au-delà de la durée normale de la thèse : une page, en PDF
 * ou en Word. Le dossier remplit l'identité, le sujet et l'encadrement ; le doctorant écrit ses motifs, l'avancement et la durée, puis
 * signe avec son directeur de thèse. Rien n'est enregistré, et aucun QR code : une dérogation ne se vérifie pas en public.
 */
class DemandeDerogation
{
    /** Au-delà, un long sujet passe dans une présentation plus serrée, pour rester sur une page */
    private const SUJET_LONG = 190;

    private function __construct(private readonly ?Doctorant $doctorant = null) {}

    /** La demande d'un doctorant actif en dérogation (niveau annoncé) ; null pour tous les autres. */
    public static function de(Doctorant $doctorant): ?self
    {
        return $doctorant->statut === StatutDoctorant::Actif && $doctorant->niveauFiltre() === 'derogation' ? new self($doctorant) : null;
    }

    public static function vierge(): self
    {
        return new self;
    }

    public function nomFichier(string $format = 'pdf'): string
    {
        return 'demande-derogation-'.($this->doctorant ? Str::slug($this->doctorant->nomComplet()) : 'vierge').'.'.$format;
    }

    public function html(): string
    {
        return view('derogations.demande', [
            ...$this->contenu(),
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
        ])->render();
    }

    public function pdf(): string
    {
        return Pdf::loadHTML($this->html())
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica'])
            ->output();
    }

    /** Document Word à remplir à l'écran ou à imprimer, écrit dans un fichier temporaire dont il renvoie le chemin. */
    public function word(): string
    {
        return DemandeDerogationWord::ecrire($this->contenu());
    }

    /**
     * Tout ce qu'impriment le PDF et le document Word, textes compris. Une valeur vide laisse la place d'écrire.
     *
     * @return array{annee: string, identite: array<string, string>, destinataire: list<string>, ville: string, objet: string, appel: string, demande: string, these: array<string, string>, motif: string, avancement: string, durees: list<int>, politesse: string, signatures: array<string, string>, serre: bool}
     */
    private function contenu(): array
    {
        $d = $this->doctorant?->loadMissing(['user', 'equipeAccueil', 'inscriptions.anneeUniversitaire']);
        $annee = (string) AnneeUniversitaire::courante()?->libelle;
        $premiere = $d?->inscriptions->sortBy('anneeUniversitaire.debut')->first(fn (Inscription $i): bool => $i->type === TypeInscription::Premiere && $i->statut !== StatutInscription::Annulee);
        $email = (string) $d?->user?->email;
        $membres = $d ? MembreEquipe::query()->orderBy('id')->get() : null;
        $encadrant = fn (?string $saisi): string => $membres === null ? '' : (string) DirecteurThese::nomOfficiel($saisi, $membres);
        $sujet = Str::squish((string) $d?->sujet_these);
        $sigle = ReglagesApplication::texte('ecole.sigle');

        return [
            'annee' => $annee,
            'identite' => [
                'Nom et prénom(s)' => (string) $d?->nomComplet(),
                "N° d'inscription" => (string) $d?->matricule,
                "Équipe d'accueil" => (string) $d?->equipeAccueil?->sigle,
                'Première inscription en doctorat' => (string) $premiere?->anneeUniversitaire?->libelle,
                'Adresse' => Str::squish((string) $d?->adresse),
                'Téléphone' => $d?->user?->telephone ? Telephone::lisible($d->user->telephone) : '',
                /* Une adresse provisoire (« ...@adresse-a-completer.invalid ») ne s'imprime pas */
                'E-mail' => str_ends_with($email, '.invalid') ? '' : $email,
            ],
            'destinataire' => ['À', 'Madame la Directrice', ReglagesApplication::texte('ecole.nom').($sigle === '' ? '' : " ({$sigle})"), ReglagesApplication::texte('ecole.universite')],
            'ville' => ReglagesActes::texte('ville'),
            'objet' => 'demande de dérogation pour poursuivre ma thèse de doctorat',
            'appel' => 'Madame la Directrice,',
            'demande' => "J'ai l'honneur de vous demander une dérogation pour poursuivre ma thèse de doctorat au-delà de la durée normale de trois ans, au titre de l'année universitaire {$annee}.",
            'these' => [
                'Sujet de thèse' => $sujet,
                'Directeur de thèse' => $encadrant($d?->directeur_these),
                ...array_filter(['Co-directeur' => $encadrant($d?->co_directeur), 'Co-encadrant' => $encadrant($d?->co_encadrant)]),
            ],
            'motif' => 'Motifs de ma demande',
            'avancement' => 'Avancement de ma thèse et travail qui reste à faire',
            'durees' => BasculeDerogationRequest::DUREES,
            'politesse' => "Je vous prie d'agréer, Madame la Directrice, l'expression de mon profond respect.",
            'signatures' => ['Doctorant(e)' => '', 'Directeur de thèse' => 'Demande lue et validée'],
            'serre' => mb_strlen($sujet) > self::SUJET_LONG,
        ];
    }
}
