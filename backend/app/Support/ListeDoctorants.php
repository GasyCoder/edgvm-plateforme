<?php

namespace App\Support;

use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\Passage;
use App\Models\Seance;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Liste nominative à imprimer ou à afficher (doctorants, retardataires, candidats...) : numéro d'ordre, thème de thèse,
 * directeur, co-directeur et co-encadrant, en PDF et en Excel, avec l'en-tête de l'École et un QR code.
 * Jamais de matricule, de coordonnées ni de paiement.
 */
class ListeDoctorants
{
    public const RELATIONS = ['equipeAccueil', 'inscriptionCourante', 'derniereInscription'];

    /** Ordres proposés ; « programme » garde l'ordre donné (passages d'une séance) */
    public const ORDRES = ['nom', 'equipe', 'niveau', 'programme'];

    public const TITRE_MAX = 100;

    /** Groupes d'un niveau : nouveaux, anciens et détail des anciens (`Doctorant::parcours`) */
    public const array PARCOURS = ['nouveau', 'ancien', 'en_cours', 'non_evalue', 'a_reinscrire'];

    /** Niveau écrit une fois dans le titre quand toute la liste a le même, au lieu d'une colonne qui se répète */
    private const NIVEAUX = ['D1' => 'en première année', 'D2' => 'en deuxième année', 'D3' => 'en troisième année', 'Dérogation' => 'en dérogation'];

    /** Au-delà, le titre prend deux lignes dans l'en-tête du PDF */
    private const TITRE_UNE_LIGNE = 62;

    /**
     * @param  Collection<int, array{numero: int, heure: string, nom: string, retardataire: bool, candidat: bool, niveau: string, equipe: string, equipe_nom: string, theme: string, directeur: string, co_directeur: string, co_encadrant: string}>  $lignes
     */
    private function __construct(private readonly Collection $lignes, private readonly string $titre, private readonly ?Seance $seance = null) {}

    /** Personnes programmées dans une séance, avec leur heure de passage et le sujet annoncé. */
    public static function deSeance(Seance $seance, ?string $titre = null, string $ordre = 'programme'): self
    {
        $passages = $seance->passages()->with(array_map(fn (string $relation): string => 'doctorant.'.$relation, self::RELATIONS))->orderBy('debut')->get();

        return self::pour($passages->pluck('doctorant'), $titre, $ordre, $passages, $seance);
    }

    /**
     * @param  Collection<int, Doctorant>  $personnes
     * @param  ?string  $titre  sans titre, celui du groupe : « Liste des doctorants en première année »
     * @param  ?Collection<int, Passage>  $passages  heure et sujet annoncés dans la séance, à la place du sujet du dossier
     */
    public static function pour(Collection $personnes, ?string $titre = null, string $ordre = 'nom', ?Collection $passages = null, ?Seance $seance = null): self
    {
        $passages = $passages?->keyBy('doctorant_id');
        $lignes = $personnes->toBase()->map(fn (Doctorant $personne): array => [
            'heure' => (string) $passages?->get($personne->id)?->debut->format('H:i'),
            'nom' => $personne->nomComplet(),
            'retardataire' => (bool) $personne->est_retardataire,
            'candidat' => $personne->estCandidat(),
            'niveau' => $personne->niveauConnu(),
            'equipe' => (string) $personne->equipeAccueil?->sigle,
            'equipe_nom' => (string) $personne->equipeAccueil?->nom,
            'theme' => trim((string) ($passages?->get($personne->id)?->sujet ?: $personne->sujet_these)),
            'directeur' => self::encadrant($personne->directeur_these),
            'co_directeur' => self::encadrant($personne->co_directeur),
            'co_encadrant' => self::encadrant($personne->co_encadrant),
        ]);

        if ($ordre !== 'programme') {
            $lignes = $lignes->sortBy(fn (array $ligne): string => Str::lower(Str::ascii($ligne['nom'])), SORT_NATURAL);
        }
        if (in_array($ordre, ['equipe', 'niveau'], true)) {
            /* Le tri garde l'ordre alphabétique à l'intérieur de chaque groupe ; sans équipe ou sans niveau : à la fin */
            $lignes = $lignes->sortBy(fn (array $ligne): string => $ligne[$ordre] === '' ? '~' : $ligne[$ordre], SORT_NATURAL);
        }

        return new self($lignes->values()->map(fn (array $ligne, int $index): array => ['numero' => $index + 1, ...$ligne]), trim((string) $titre) ?: self::titreParDefaut($lignes), $seance);
    }

    /**
     * @return Collection<int, array{numero: int, heure: string, nom: string, retardataire: bool, candidat: bool, niveau: string, equipe: string, equipe_nom: string, theme: string, directeur: string, co_directeur: string, co_encadrant: string}>
     */
    public function lignes(): Collection
    {
        return $this->lignes;
    }

    public function nomFichier(string $format): string
    {
        return (Str::limit(Str::slug($this->titre), 80, '') ?: 'liste').'-'.now()->toDateString().'.'.$format;
    }

    /**
     * Adresse du QR code : la date, le nombre de personnes et le titre, signés. Rien n'est enregistré.
     */
    public function adresseVerification(): string
    {
        return self::adresseSignee($this->titre, $this->lignes->count(), $this->genre());
    }

    /**
     * Adresse de vérification d'une liste imprimée, quelle qu'elle soit : date du jour, nombre et titre signés.
     * Genre : « d » doctorants, « c » candidats, « p » personnes.
     */
    public static function adresseSignee(string $titre, int $nombre, string $genre = 'p'): string
    {
        $contenu = now()->format('Ymd').'-'.$nombre.'-'.$genre;

        return rtrim((string) config('app.url'), '/').'/verifier/liste/'.$contenu.'-'.self::signature($contenu, $titre).'?'.http_build_query(['t' => $titre]);
    }

    /**
     * Ce que dit le QR code d'une liste imprimée, ou null s'il n'a pas été produit par la plateforme.
     *
     * @return ?array{titre: string, date: Carbon, nombre: string}
     */
    public static function verifier(string $code, mixed $titre): ?array
    {
        if (! is_string($titre) || ! preg_match('/^((\d{8})-(\d{1,6})-([dcp]))-([0-9a-f]{16})$/D', $code, $morceaux)
            || ! hash_equals(self::signature($morceaux[1], $titre), $morceaux[5])) {
            return null;
        }

        return ['titre' => $titre, 'date' => Carbon::createFromFormat('!Ymd', $morceaux[2]), 'nombre' => self::compter((int) $morceaux[3], $morceaux[4])];
    }

    public function html(): string
    {
        $adresse = $this->adresseVerification();

        return view('doctorants.liste', [
            'titre' => Str::upper($this->titre),
            'titre_long' => mb_strlen($this->titre) > self::TITRE_UNE_LIGNE,
            'precisions' => $this->precisions(),
            'lignes' => $this->lignes,
            'avec_niveau' => $this->avecNiveau(),
            'avec_heure' => $this->seance !== null,
            'qui' => $this->qui(),
            'equipes' => $this->lignes->where('equipe_nom', '!=', '')->pluck('equipe_nom', 'equipe')->sortKeys(SORT_NATURAL),
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
            'qr' => CodeQr::image($adresse),
            'ville' => ReglagesActes::texte('ville'),
            'fait_le' => GabaritActe::dateLongue(now()),
            'fonction' => ReglagesActes::texte('signataire_fonction'),
            'directeur' => ReglagesApplication::directeurAvecGrade(),
        ])->render();
    }

    /** A4 paysage ; l'en-tête, le titre et le QR code sont sur chaque feuille. */
    public function pdf(): string
    {
        $pdf = Pdf::loadHTML($this->html())
            ->setPaper('a4', 'landscape')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica']);
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(752, 572, 'Page {PAGE_NUM} sur {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('Helvetica'), 7.5, [0.35, 0.35, 0.35]);

        return $pdf->output();
    }

    /**
     * Écrit le classeur dans un fichier temporaire et renvoie son chemin.
     */
    public function excel(): string
    {
        $adresse = $this->adresseVerification();
        $colonnes = array_filter([
            'numero' => ['titre' => 'N°', 'largeur' => 6, 'centre' => true],
            'heure' => $this->seance ? ['titre' => 'Heure', 'largeur' => 9, 'centre' => true] : null,
            'nom' => ['titre' => 'Nom et prénoms', 'largeur' => 30, 'gras' => true],
            'niveau' => $this->avecNiveau() ? ['titre' => 'Niveau', 'largeur' => 12, 'centre' => true] : null,
            'equipe' => ['titre' => 'Équipe d\'accueil', 'largeur' => 46],
            'theme' => ['titre' => 'Thème de thèse', 'largeur' => 56],
            'directeur' => ['titre' => 'Directeur de thèse', 'largeur' => 28],
            'co_directeur' => ['titre' => 'Co-directeur', 'largeur' => 28],
            'co_encadrant' => ['titre' => 'Co-encadrant', 'largeur' => 28],
        ]);

        return FichierExcel::ecrireClasseur([[
            'nom' => 'Liste',
            'titres' => [
                ['style' => 'institution', 'texte' => ReglagesApplication::texte('ecole.universite')],
                ['style' => 'institution', 'texte' => ReglagesApplication::texte('ecole.nom')],
                ['style' => 'grand', 'texte' => Str::upper($this->titre)],
                ['style' => 'information', 'texte' => $this->precisions()],
            ],
            'images' => [
                ['contenu' => self::octets(ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche')), 'gauche' => 0.3, 'hauteur' => 2.2],
                ['contenu' => self::octets(ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite')), 'droite' => 3.2, 'hauteur' => 2.5],
                ['contenu' => self::octets(CodeQr::image($adresse)), 'droite' => 0.3, 'hauteur' => 2.6],
            ],
            'colonnes' => array_values($colonnes),
            'rangees' => $this->lignes->map(fn (array $ligne): array => [...$ligne, 'equipe' => implode("\n", array_filter([$ligne['equipe'], $ligne['equipe_nom']]))])
                ->map(fn (array $ligne): array => ['valeurs' => array_map(fn (string $cle): mixed => $ligne[$cle], array_keys($colonnes))])->all(),
            'note' => ['texte' => 'Vérifier l\'authenticité : '.$adresse, 'adresse' => $adresse],
            'plusieurs_pages' => true,
        ]]);
    }

    /** « Année universitaire 2026-2027, 25 doctorants, au 14 décembre 2026 » */
    private function precisions(): string
    {
        $annee = AnneeUniversitaire::courante()?->libelle;

        $niveau = self::NIVEAUX[self::niveauCommun($this->lignes) ?? ''] ?? null;
        $aPreciser = $niveau !== null && ! Str::contains($this->titre, $niveau, ignoreCase: true);

        return ($annee ? "Année universitaire {$annee} : " : '').self::compter($this->lignes->count(), $this->genre()).($aPreciser ? ' '.$niveau : '')
            .($this->seance ? ', séance du '.$this->seance->date->locale('fr')->translatedFormat('l j F Y') : ' au '.GabaritActe::dateLongue(now()));
    }

    private function qui(): string
    {
        return match ($this->genre()) {
            'd' => 'doctorants',
            'c' => 'candidats',
            default => 'personnes',
        };
    }

    /** Doctorants, candidats, ou les deux (une présentation de projet avec des cas spéciaux) */
    private function genre(): string
    {
        return self::genreDe($this->lignes);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $lignes
     */
    private static function genreDe(Collection $lignes): string
    {
        return match ($lignes->where('candidat', true)->count()) {
            0 => 'd',
            $lignes->count() => 'c',
            default => 'p',
        };
    }

    /** Colonne « Niveau » : inutile pour des candidats, qui n'en ont pas encore, ou quand tous ont le même. */
    private function avecNiveau(): bool
    {
        return $this->genre() !== 'c' && self::niveauCommun($this->lignes) === null;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $lignes
     */
    private static function niveauCommun(Collection $lignes): ?string
    {
        $niveaux = $lignes->pluck('niveau')->unique();

        return self::genreDe($lignes) === 'd' && $niveaux->count() === 1 && isset(self::NIVEAUX[$niveaux->first()]) ? $niveaux->first() : null;
    }

    /**
     * « Liste des doctorants en première année », même si tous sont retardataires : ce signalement reste à l'École.
     * Nouveaux et anciens d'un même niveau séparés (`Doctorant::parcours`) : « (2026-2027) » ou « , anciens »,
     * ou le détail choisi parmi les anciens (« , résultats en cours »...).
     */
    public static function titreNiveau(string $niveau, ?string $parcours = null): string
    {
        $titre = trim('Liste des doctorants '.(self::NIVEAUX[$niveau] ?? ''));

        return match ($parcours) {
            'nouveau' => ($annee = AnneeUniversitaire::courante()) ? "{$titre} ({$annee->libelle})" : $titre,
            'ancien' => "{$titre}, anciens",
            'en_cours' => "{$titre}, résultats en cours",
            'non_evalue' => "{$titre}, pas encore évalués",
            'a_reinscrire' => "{$titre}, à réinscrire",
            default => $titre,
        };
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $lignes
     */
    private static function titreParDefaut(Collection $lignes): string
    {
        $niveau = self::niveauCommun($lignes);

        return match (self::genreDe($lignes)) {
            'c' => 'Liste des candidats au doctorat',
            'p' => 'Liste des candidats et doctorants',
            default => 'Liste des doctorants'.($lignes->isNotEmpty() && $lignes->every('retardataire', true) ? ' retardataires' : '').($niveau ? ' '.self::NIVEAUX[$niveau] : ''),
        };
    }

    /** « Professeur Titulaire RAKOTO Jean » devient « Pr Tit. RAKOTO Jean », comme sur la fiche de programme. */
    private static function encadrant(?string $nom): string
    {
        return ProgrammeSeance::abregerGrades([trim((string) $nom)])[0];
    }

    private static function compter(int $nombre, string $genre): string
    {
        return $nombre.' '.match ($genre) {
            'd' => 'doctorant',
            'c' => 'candidat',
            default => 'personne',
        }.($nombre > 1 ? 's' : '');
    }

    private static function signature(string $contenu, string $titre): string
    {
        return substr(hash_hmac('sha256', 'liste|'.$contenu.'|'.$titre, (string) config('app.key')), 0, 16);
    }

    private static function octets(?string $dataUri): ?string
    {
        return $dataUri === null ? null : (base64_decode(Str::after($dataUri, 'base64,'), true) ?: null);
    }
}
