<?php

namespace App\Support;

use App\Enums\RoleIntervenant;
use App\Enums\StatutSeance;
use App\Models\MembreEquipe;
use App\Models\Passage;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentPdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Avis de soutenance d'une thèse, selon le modèle officiel de l'École : une page A4 par doctorant, tirée de la séance
 * (titre de la thèse, date, heure, lieu, équipe, spécialité, jury), avec un QR code de vérification.
 * Seulement ce qui s'annonce publiquement : jamais de matricule ni de coordonnées.
 */
class AvisSoutenance
{
    /** Avis réunis dans un même PDF, au plus */
    public const LOT_MAX = 50;

    /** Mises en page (styles de la vue), de la plus aérée à la plus serrée : la première qui tient sur une page */
    private const PRESENTATIONS = ['', 'moyen', 'serre', 'dense', 'dense mini'];

    public const RELATIONS = ['seance', 'doctorant.equipeAccueil', 'intervenants'];

    /**
     * Ce qui manque avant de pouvoir publier l'avis.
     *
     * @return array<int, string>
     */
    public static function manques(Passage $passage): array
    {
        return array_keys(array_filter([
            'Titre de la thèse' => self::titreThese($passage) === '',
            'Lieu' => blank($passage->seance->lieu),
            'Président du jury' => $passage->nomsIntervenants([RoleIntervenant::President]) === '',
        ]));
    }

    /** Soutenance annoncée et avis complet : l'avis signé est ouvert à tous ceux qui voient la séance */
    public static function estPublic(Passage $passage): bool
    {
        return $passage->seance->estSoutenance() && $passage->seance->estModifiable() && $passage->seance->annoncee_le !== null && self::manques($passage) === [];
    }

    /** Tant que la soutenance n'est ni convoquée ni annoncée, l'avis est provisoire et n'est jamais signé. */
    public static function estProvisoire(Passage $passage): bool
    {
        return $passage->seance->statut === StatutSeance::Brouillon && $passage->seance->annoncee_le === null;
    }

    /**
     * Jury dans l'ordre officiel. Directeur, co-directeur et co-encadrant du dossier s'y ajoutent s'ils n'ont pas été
     * affectés à la séance ; personne n'est nommé deux fois.
     *
     * @return array<int, array{role: string, nom: string, qualite: string}>
     */
    public static function jury(Passage $passage): array
    {
        $membres = $passage->intervenants->filter(fn (MembreEquipe $membre) => RoleIntervenant::from($membre->pivot->role)->estJury());
        $lignes = $membres->toBase()->map(fn (MembreEquipe $membre): array => self::ligneJury(RoleIntervenant::from($membre->pivot->role), $membre->nom, $membre->titre, $membre->etablissement));

        $dossier = [
            'directeur_these' => RoleIntervenant::Directeur,
            'co_directeur' => RoleIntervenant::CoDirecteur,
            'co_encadrant' => RoleIntervenant::CoEncadrant,
        ];
        foreach ($dossier as $champ => $role) {
            $saisie = Str::squish((string) $passage->doctorant->{$champ});
            $cle = DirecteurThese::cle($saisie);
            $connu = $membres->contains(fn (MembreEquipe $membre) => $membre->pivot->role === $role->value || DirecteurThese::cle($membre->nom) === $cle);

            if ($cle !== '' && ! $connu) {
                ['titre' => $titre, 'nom' => $nom] = DirecteurThese::decouper($saisie);
                $fiche = DirecteurThese::trouver($saisie);
                $lignes->push(self::ligneJury($role, $nom, $fiche?->titre ?: $titre, $fiche?->etablissement));
            }
        }

        return $lignes->sortBy('ordre')->map(fn (array $ligne): array => ['role' => $ligne['role'], 'nom' => $ligne['nom'], 'qualite' => $ligne['qualite']])->values()->all();
    }

    /**
     * @return array{ordre: int, role: string, nom: string, qualite: string}
     */
    private static function ligneJury(RoleIntervenant $role, string $nom, ?string $titre, ?string $etablissement): array
    {
        return [
            'ordre' => (int) array_search($role, RoleIntervenant::cases(), true),
            'role' => self::role($role),
            'nom' => $nom,
            'qualite' => collect([$titre, $etablissement])->filter()->implode(', '),
        ];
    }

    public static function adresseVerification(Passage $passage): string
    {
        return rtrim((string) config('app.url'), '/').'/verifier/soutenance/'.$passage->seance->codeVerification().'/'.$passage->id.'?v='.self::empreinte($passage);
    }

    /**
     * Ce que dit la page de vérification d'un avis imprimé avec cette empreinte.
     *
     * @return array{titre: string, classe: string, explication: ?string}
     */
    public static function etat(Passage $passage, mixed $empreinte): array
    {
        return match (true) {
            $passage->seance->statut === StatutSeance::Annulee => ['titre' => 'Soutenance annulée', 'classe' => 'annule', 'explication' => 'Cette soutenance n\'aura pas lieu à la date annoncée.'],
            ! is_string($empreinte) || ! hash_equals(self::empreinte($passage), $empreinte) => ['titre' => 'Avis modifié', 'classe' => 'attention', 'explication' => 'L\'avis présenté ne correspond plus à la soutenance prévue. Voici les informations actuelles.'],
            self::estProvisoire($passage) => ['titre' => 'Avis provisoire', 'classe' => 'attention', 'explication' => 'Le document vient bien de l\'École, mais la soutenance n\'est pas encore confirmée.'],
            default => ['titre' => 'Avis authentique et à jour', 'classe' => 'valide', 'explication' => null],
        };
    }

    /** « 14h30 » */
    public static function heure(Passage $passage): string
    {
        return $passage->debut->format('H\hi');
    }

    public static function titreThese(Passage $passage): string
    {
        return Str::squish((string) ($passage->sujet ?: $passage->doctorant->sujet_these));
    }

    /**
     * @param  Collection<int, Passage>  $passages
     * @param  array<int, string>  $presentations  Mise en page de chaque passage (par identifiant), la plus aérée par défaut
     */
    public static function html(Collection $passages, bool $signature, array $presentations = []): string
    {
        $passages->each(fn (Passage $passage) => $passage->loadMissing(self::RELATIONS));
        $ecole = ReglagesApplication::texte('ecole.nom');

        return view('seances.avis-soutenance', [
            'pages' => $passages->values()->map(fn (Passage $passage): array => self::page($passage, $signature, $presentations[$passage->id] ?? ''))->all(),
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            /* Le logo déposé par l'École porte déjà le nom de l'Université ; celui par défaut, non */
            'legende_logo' => ReglagesActes::image('logo_gauche') === null,
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
            'domaine' => preg_match('/^école doctorale\s+(.+)$/iu', $ecole, $trouve) ? $trouve[1] : '',
            'ville' => ReglagesActes::texte('ville'),
            'fait_le' => GabaritActe::dateLongue(now()),
            'fonction' => rtrim(ReglagesActes::texte('signataire_fonction'), ', '),
            'directeur' => ReglagesActes::texte('signataire_nom'),
            'grade' => ReglagesActes::texte('signataire_titre'),
            'afficher_nom' => ReglagesActes::afficherNom(),
        ])->render();
    }

    /**
     * Chaque avis tient sur une page : il prend la mise en page la plus aérée qui le permet.
     *
     * @param  Collection<int, Passage>  $passages
     */
    public static function pdf(Collection $passages, bool $signature): string
    {
        $choix = [];
        foreach ($passages as $passage) {
            foreach (self::PRESENTATIONS as $presentation) {
                $choix[$passage->id] = $presentation;
                $pdf = self::rendre(self::html(collect([$passage]), $signature, $choix));
                if ($pdf->getDomPDF()->getCanvas()->get_page_count() === 1) {
                    break;
                }
            }
        }

        return $passages->count() === 1 ? $pdf->output() : self::rendre(self::html($passages, $signature, $choix))->output();
    }

    private static function rendre(string $html): DocumentPdf
    {
        $pdf = Pdf::loadHTML($html)->setPaper('a4')->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Times-Roman']);
        $pdf->render();

        return $pdf;
    }

    /**
     * @param  Collection<int, Passage>  $passages
     */
    public static function nomFichier(Collection $passages): string
    {
        return $passages->count() === 1
            ? 'avis-soutenance-'.Str::slug($passages->first()->doctorant->nomComplet()).'.pdf'
            : 'avis-de-soutenance-'.$passages->count().'.pdf';
    }

    /**
     * @return array<string, mixed>
     */
    private static function page(Passage $passage, bool $signature, string $presentation): array
    {
        $provisoire = self::estProvisoire($passage);

        return [
            'presentation' => $presentation,
            'civilite' => match ($passage->doctorant->genre) {
                'F' => 'Mme', 'M' => 'Mr.', default => ''
            },
            'nom' => $passage->doctorant->nomComplet(),
            'titre' => mb_strtoupper(self::titreThese($passage)),
            'date' => $passage->debut->locale('fr')->translatedFormat('d F Y'),
            'heure' => self::heure($passage),
            'lieu' => self::lieu((string) $passage->seance->lieu),
            'equipe' => $passage->doctorant->equipeAccueil?->nom,
            'specialite' => $passage->specialite,
            'jury' => self::jury($passage),
            'provisoire' => $provisoire,
            'signature' => $signature && ! $provisoire ? ReglagesActes::dataUri(ReglagesActes::image('signature'), 'signature') : null,
            'qr' => CodeQr::image(self::adresseVerification($passage)),
        ];
    }

    /** « à la Salle de conférence Kakal », « à l'Amphithéâtre A » ; sinon « (Campus d'Ambondrona) » : l'article ne se devine pas */
    private static function lieu(string $lieu): string
    {
        return match (true) {
            preg_match('/^(salle|bibliothèque|faculté|maison)\b/iu', $lieu) === 1 => "à la {$lieu}",
            preg_match('/^(amphi|auditorium|école|institut|université|espace|hôtel)/iu', $lieu) === 1 => "à l'{$lieu}",
            default => "({$lieu})",
        };
    }

    /** Intitulés du modèle officiel */
    private static function role(RoleIntervenant $role): string
    {
        return match ($role) {
            RoleIntervenant::President => 'Président',
            RoleIntervenant::Directeur => 'Directeur de Thèse',
            RoleIntervenant::CoDirecteur => 'Co-Directeur',
            RoleIntervenant::CoEncadrant => 'Co-Encadrant',
            default => $role->libelle(),
        };
    }

    /**
     * Empreinte de tout ce que l'avis annonce : elle change avec la soutenance.
     */
    private static function empreinte(Passage $passage): string
    {
        $contenu = [
            $passage->id, $passage->doctorant->nomComplet(), self::titreThese($passage), (string) $passage->specialite,
            $passage->debut->format('Y-m-d H:i'), (string) $passage->seance->lieu, self::jury($passage),
        ];

        return substr(hash_hmac('sha256', (string) json_encode($contenu), (string) config('app.key')), 0, 12);
    }
}
