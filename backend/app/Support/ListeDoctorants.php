<?php

namespace App\Support;

use App\Enums\DecisionCandidature;
use App\Enums\TypeSeance;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Liste nominative à imprimer ou à afficher (doctorants, retardataires, candidats...) : numéro d'ordre, thème de thèse,
 * directeur, co-directeur et co-encadrant, en PDF, en Word et en Excel, avec l'en-tête de l'École et un QR code.
 * Colonnes au choix (`COLONNES`, demandé par l'utilisateur) : téléphone, e-mail, directeur de thèse... ; sans choix, celles de `COLONNES_PAR_DEFAUT`,
 * jamais de matricule ni de coordonnées. Jamais de paiement.
 */
class ListeDoctorants
{
    public const RELATIONS = ['equipeAccueil', 'inscriptionCourante', 'derniereInscription'];

    /**
     * Colonnes à cocher, dans l'ordre de la liste ; N° et nom y sont toujours. « titre » dans Excel, « court » dans le PDF,
     * « largeur » Excel en caractères, « part » de la largeur du PDF.
     */
    public const array COLONNES = [
        'matricule' => ['titre' => 'Matricule', 'largeur' => 18, 'part' => 8.5],
        'reference' => ['titre' => 'Réf. dossier', 'largeur' => 14, 'part' => 6.5, 'centre' => true],
        'nom' => ['titre' => 'Nom et prénoms', 'largeur' => 30, 'part' => 17, 'gras' => true],
        'genre' => ['titre' => 'Genre', 'largeur' => 9, 'part' => 5.5, 'centre' => true],
        'niveau' => ['titre' => 'Niveau', 'largeur' => 12, 'part' => 7.7, 'centre' => true],
        'telephone' => ['titre' => 'Téléphone', 'largeur' => 18, 'part' => 9.5],
        'email' => ['titre' => 'E-mail', 'largeur' => 34, 'part' => 17],
        'equipe' => ['titre' => 'Équipe d\'accueil', 'court' => 'Équipe', 'largeur' => 46, 'part' => 6.5, 'centre' => true],
        'theme' => ['titre' => 'Thème de thèse', 'largeur' => 56, 'part' => 27.5],
        'directeur' => ['titre' => 'Directeur de thèse', 'court' => 'Directeur', 'largeur' => 28, 'part' => 13.5],
        'co_directeur' => ['titre' => 'Co-directeur', 'largeur' => 28, 'part' => 13.5],
        'co_encadrant' => ['titre' => 'Co-encadrant', 'largeur' => 28, 'part' => 13.5],
        'naissance' => ['titre' => 'Date et lieu de naissance', 'court' => 'Naissance', 'largeur' => 28, 'part' => 11],
        'nationalite' => ['titre' => 'Nationalité', 'largeur' => 16, 'part' => 9.5],
        'piece' => ['titre' => 'CIN ou passeport', 'largeur' => 20, 'part' => 10.5],
        'adresse' => ['titre' => 'Adresse', 'largeur' => 34, 'part' => 13],
        'diplome' => ['titre' => 'Dernier diplôme', 'court' => 'Diplôme', 'largeur' => 32, 'part' => 13],
        'universite' => ['titre' => 'Université de délivrance', 'court' => 'Université', 'largeur' => 32, 'part' => 13],
        'boursier' => ['titre' => 'Boursier', 'largeur' => 11, 'part' => 7, 'centre' => true],
        'audition' => ['titre' => 'Date d\'audition', 'court' => 'Audition', 'largeur' => 14, 'part' => 7.5, 'centre' => true],
        'decision' => ['titre' => 'Décision du jury', 'court' => 'Décision', 'largeur' => 16, 'part' => 8, 'centre' => true],
    ];

    public const array COLONNES_PAR_DEFAUT = ['nom', 'niveau', 'equipe', 'theme', 'directeur', 'co_directeur', 'co_encadrant'];

    /** Largeur du tableau dans le document Word (A4 paysage moins les marges), en centimètres */
    private const float LARGEUR_WORD = 27.7;

    /** Place que les autres colonnes laissent au thème ; au-delà, toutes se resserrent ensemble */
    private const int PART_SANS_THEME_MAX = 75;

    /** Ordres proposés ; « programme » garde l'ordre donné (passages d'une séance, dates d'audition) */
    public const ORDRES = ['nom', 'equipe', 'niveau', 'programme'];

    public const TITRE_MAX = 100;

    /** Groupes d'un niveau : nouveaux, anciens et détail des anciens (`Doctorant::parcours`) */
    public const array PARCOURS = ['nouveau', 'ancien', 'en_cours', 'non_evalue', 'a_reinscrire'];

    /** Niveau écrit une fois dans le titre quand toute la liste a le même, au lieu d'une colonne qui se répète */
    private const NIVEAUX = ['D1' => 'en première année', 'D2' => 'en deuxième année', 'D3' => 'en troisième année', 'Dérogation' => 'en dérogation'];

    /** Au-delà, le titre prend deux lignes dans l'en-tête du PDF */
    private const TITRE_UNE_LIGNE = 62;

    /**
     * @param  Collection<int, array<string, mixed>>  $lignes
     * @param  array<int, string>  $choix  clés de COLONNES
     */
    private function __construct(private readonly Collection $lignes, private readonly string $titre, private readonly ?Seance $seance = null, private readonly array $choix = self::COLONNES_PAR_DEFAUT) {}

    /**
     * Personnes programmées dans une séance, avec leur heure de passage et le sujet annoncé.
     *
     * @param  ?array<int, string>  $colonnes
     */
    public static function deSeance(Seance $seance, ?string $titre = null, string $ordre = 'programme', ?array $colonnes = null): self
    {
        $passages = $seance->passages()->with(array_map(fn (string $relation): string => 'doctorant.'.$relation, [...self::RELATIONS, 'user']))->orderBy('debut')->get();

        return self::pour($passages->pluck('doctorant'), $titre, $ordre, $passages, $seance, $colonnes);
    }

    /**
     * Doctorants déjà évalués (Évaluations > Doctorants), au niveau où ils ont été évalués, même si le résultat envoyé les a fait
     * passer au suivant. Un doctorant évalué deux fois n'a qu'une ligne : sa dernière évaluation.
     *
     * @param  Collection<int, ProcesVerbal>  $evaluations  avec passage.seance et le doctorant (RELATIONS, user)
     * @param  ?array<int, string>  $colonnes
     */
    public static function deEvaluations(Collection $evaluations, ?string $titre = null, string $ordre = 'nom', ?array $colonnes = null): self
    {
        $evaluations = $evaluations->toBase()
            ->sortBy(fn (ProcesVerbal $pv): array => [$pv->evalue_le->toDateString(), $pv->passage?->debut->toDateTimeString() ?? '9999', $pv->id])
            ->keyBy('doctorant_id');

        return self::pour($evaluations->pluck('doctorant'), trim((string) $titre) ?: self::titreEvaluations($evaluations), $ordre,
            $evaluations->pluck('passage')->filter(), colonnes: $colonnes, evaluations: $evaluations);
    }

    /**
     * @param  Collection<int, Doctorant>  $personnes
     * @param  ?string  $titre  sans titre, celui du groupe : « Liste des doctorants en première année »
     * @param  ?array<int, string>  $colonnes  clés de COLONNES (relation « user » à charger pour le téléphone et l'e-mail), sinon celles par défaut
     * @param  ?Collection<int, Passage>  $passages  heure et sujet annoncés dans la séance, à la place du sujet du dossier
     * @param  ?Collection<int, ProcesVerbal>  $evaluations  par doctorant : niveau évalué et date d'audition
     */
    public static function pour(Collection $personnes, ?string $titre = null, string $ordre = 'nom', ?Collection $passages = null, ?Seance $seance = null, ?array $colonnes = null, ?Collection $evaluations = null): self
    {
        $choix = $colonnes === null ? self::COLONNES_PAR_DEFAUT : array_values(array_intersect(array_keys(self::COLONNES), [...$colonnes, 'nom']));
        if ($evaluations === null) {
            $choix = array_values(array_diff($choix, ['audition']));
        }
        $passages = $passages?->keyBy('doctorant_id');
        $lignes = $personnes->toBase()->map(fn (Doctorant $personne): array => [
            'heure' => (string) $passages?->get($personne->id)?->debut->format('H:i'),
            'nom' => $personne->nomComplet(),
            'retardataire' => (bool) $personne->est_retardataire,
            'candidat' => $personne->estCandidat(),
            'admis' => $personne->decision_candidature === DecisionCandidature::Admis,
            'niveau' => ($pv = $evaluations?->get($personne->id)) ? ($pv->est_derogation ? 'Dérogation' : (string) $pv->niveau) : $personne->niveauConnu(),
            'audition' => (string) $pv?->evalue_le->format('d/m/Y'),
            'equipe' => (string) $personne->equipeAccueil?->sigle,
            'equipe_nom' => (string) $personne->equipeAccueil?->nom,
            'theme' => trim((string) ($passages?->get($personne->id)?->sujet ?: $personne->sujet_these)),
            'directeur' => self::encadrant($personne->directeur_these),
            'co_directeur' => self::encadrant($personne->co_directeur),
            'co_encadrant' => self::encadrant($personne->co_encadrant),
            ...self::complements($personne, array_diff($choix, self::COLONNES_PAR_DEFAUT, ['audition'])),
        ]);

        if ($ordre !== 'programme') {
            $lignes = $lignes->sortBy(fn (array $ligne): string => Str::lower(Str::ascii($ligne['nom'])), SORT_NATURAL);
        }
        if (in_array($ordre, ['equipe', 'niveau'], true)) {
            /* Le tri garde l'ordre alphabétique à l'intérieur de chaque groupe ; sans équipe ou sans niveau : à la fin */
            $lignes = $lignes->sortBy(fn (array $ligne): string => $ligne[$ordre] === '' ? '~' : $ligne[$ordre], SORT_NATURAL);
        }

        return new self($lignes->values()->map(fn (array $ligne, int $index): array => ['numero' => $index + 1, ...$ligne]), trim((string) $titre) ?: self::titreParDefaut($lignes), $seance, $choix);
    }

    /**
     * Valeurs des colonnes ajoutées : lues seulement si elles sont demandées.
     *
     * @param  array<int, string>  $colonnes
     * @return array<string, string>
     */
    private static function complements(Doctorant $personne, array $colonnes): array
    {
        $valeurs = [];
        foreach ($colonnes as $colonne) {
            $valeurs[$colonne] = trim((string) match ($colonne) {
                'matricule' => $personne->matricule,
                'reference' => $personne->reference_dossier,
                'genre' => $personne->genre,
                'telephone' => Telephone::lisible($personne->user?->telephone),
                'email' => $personne->user?->email,
                'naissance' => implode(', ', array_filter([$personne->date_naissance?->format('d/m/Y'), $personne->lieu_naissance])),
                'nationalite' => $personne->nationalite,
                'piece' => $personne->numero_piece,
                'adresse' => $personne->adresse,
                'diplome' => $personne->diplome,
                'universite' => $personne->universite_diplome,
                'boursier' => $personne->est_boursier ? 'Oui' : 'Non',
                'decision' => $personne->decision_candidature?->libelle(),
            });
        }

        return $valeurs;
    }

    /**
     * Colonnes imprimées : N°, heure d'une séance, puis celles choisies. Le niveau commun à tous se lit dans le titre.
     *
     * @return array<string, array{titre: string, court?: string, largeur: int, part: float|int, centre?: bool, gras?: bool}>
     */
    private function colonnes(): array
    {
        $colonnes = [
            'numero' => ['titre' => 'N°', 'largeur' => 6, 'part' => 3, 'centre' => true],
            ...($this->seance ? ['heure' => ['titre' => 'Heure', 'largeur' => 9, 'part' => 5, 'centre' => true, 'gras' => true]] : []),
            ...array_intersect_key(self::COLONNES, array_flip($this->choix)),
        ];
        if (! $this->avecNiveau()) {
            unset($colonnes['niveau']);
        }
        if (isset($colonnes['matricule']) && $this->genre() === 'c') {
            $colonnes['matricule']['titre'] = 'N° candidat';
        }

        return $colonnes;
    }

    /**
     * Largeurs du PDF en pourcentage : le thème prend ce qui reste, sinon toutes les colonnes se partagent la page.
     *
     * @param  array<string, array{part: float|int}>  $colonnes
     * @return array<string, float>
     */
    private static function largeurs(array $colonnes): array
    {
        $parts = array_map(fn (array $colonne): float => (float) $colonne['part'], $colonnes);
        if (! isset($parts['niveau'])) {
            $parts['nom'] += 4;
        }
        $autres = array_sum(array_diff_key($parts, ['theme' => true]));
        if (isset($parts['theme']) && $autres <= self::PART_SANS_THEME_MAX) {
            return [...$parts, 'theme' => 100 - $autres];
        }
        $total = array_sum($parts);

        return array_map(fn (float $part): float => round($part * 100 / $total, 2), $parts);
    }

    /**
     * @return Collection<int, array<string, mixed>>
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
        $colonnes = $this->colonnes();

        return view('doctorants.liste', [
            'titre' => Str::upper($this->titre),
            'titre_long' => mb_strlen($this->titre) > self::TITRE_UNE_LIGNE,
            'precisions' => $this->precisions(),
            'lignes' => $this->lignes,
            'colonnes' => $colonnes,
            'largeurs' => self::largeurs($colonnes),
            /* Beaucoup de colonnes : texte plus petit, pour garder des lignes courtes */
            'taille' => match (true) {
                count($colonnes) > 12 => 6.4,
                count($colonnes) > 9 => 7.4,
                default => null,
            },
            'qui' => $this->qui(),
            'equipes' => (isset($colonnes['equipe']) ? $this->lignes : collect())->where('equipe_nom', '!=', '')->pluck('equipe_nom', 'equipe')->sortKeys(SORT_NATURAL),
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
     * Document Word A4 paysage, la même liste que le PDF, écrit dans un fichier temporaire dont il renvoie le chemin.
     */
    public function word(): string
    {
        $colonnes = $this->colonnes();
        $largeurs = array_map(fn (float $part): float => round(self::LARGEUR_WORD * $part / 100, 2), self::largeurs($colonnes));
        $style = ['police' => 'Arial', 'taille' => match (true) {
            count($colonnes) > 12 => 6,
            count($colonnes) > 9 => 7.5,
            default => 9,
        }];
        $ligne = fn (string $texte, array $plus = [], array $options = []): string => FichierWord::paragraphe(FichierWord::morceau($texte, [...$style, ...$plus]), $options);
        $cellule = fn (string $cle, array $colonne, string $texte, array $plus = []): array => ['contenu' => $ligne($texte, $plus, ['alignement' => ($colonne['centre'] ?? false) ? 'center' : 'left', 'avant' => 1.5, 'apres' => 1.5])];
        $equipes = (isset($colonnes['equipe']) ? $this->lignes : collect())->where('equipe_nom', '!=', '')->pluck('equipe_nom', 'equipe')->sortKeys(SORT_NATURAL);
        $signature = ['retrait' => 17.5, 'solidaire' => true];

        $corps = $ligne(Str::upper($this->titre), ['gras' => true, 'taille' => 13], ['alignement' => 'center'])
            .$ligne($this->precisions(), ['taille' => 9], ['alignement' => 'center', 'avant' => 2, 'apres' => 6])
            .FichierWord::grille(array_values($largeurs), [
                ['entete' => true, 'cellules' => array_map(fn (string $cle, array $colonne): array => [...$cellule($cle, $colonne, $colonne['court'] ?? $colonne['titre'], ['gras' => true, 'couleur' => 'FFFFFF']), 'fond' => '14563F'], array_keys($colonnes), $colonnes)],
                ...$this->lignes->map(fn (array $personne): array => ['cellules' => array_map(fn (string $cle, array $colonne): array => $cellule($cle, $colonne, (string) $personne[$cle], ['gras' => $colonne['gras'] ?? false]), array_keys($colonnes), $colonnes)])->all(),
            ], 'B9C2BD', count($colonnes) > 9 ? 0.06 : 0.18)
            .$equipes->map(fn (string $nom, string $sigle): string => $ligne("{$sigle} : {$nom}", ['taille' => 8]))->prepend($equipes->isEmpty() ? '' : $ligne("Équipes d'accueil", ['gras' => true, 'taille' => 8], ['avant' => 8]))->implode('')
            .$ligne('Liste arrêtée à '.self::compter($this->lignes->count(), $this->genre()).'.', ['taille' => 9], ['avant' => 10, 'solidaire' => true])
            .$ligne('Fait à '.ReglagesActes::texte('ville').', le '.GabaritActe::dateLongue(now()), ['taille' => 9], $signature)
            .$ligne(ReglagesActes::texte('signataire_fonction'), ['taille' => 9], $signature)
            .$ligne(ReglagesApplication::directeurAvecGrade(), ['taille' => 9, 'gras' => true], ['retrait' => 17.5, 'avant' => 45]);
        [$entete, $images] = FichesResultat::enteteWord(compact: true);

        return FichierWord::ecrire([[
            'corps' => $corps, 'paysage' => true, 'marges' => ['haut' => 0.8, 'bas' => 2.3, 'cotes' => 1.0],
            ...FichesResultat::piedWord($this->adresseVerification(), 'Liste vérifiable en scannant le code.', 1.35),
        ]], $entete, $images, $this->titre);
    }

    /**
     * Écrit le classeur dans un fichier temporaire et renvoie son chemin.
     */
    public function excel(): string
    {
        $adresse = $this->adresseVerification();
        $colonnes = $this->colonnes();
        if (isset($colonnes['equipe'])) {
            $colonnes['equipe']['centre'] = false;
        }
        $colonnes = $this->elargir($colonnes);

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

    /**
     * Peu de colonnes : elles s'élargissent (sauf le N°) pour que le titre tienne entre les logos et le QR code de la feuille Excel.
     *
     * @param  array<string, array{titre: string, largeur: int}>  $colonnes
     * @return array<string, array{titre: string, largeur: int}>
     */
    private function elargir(array $colonnes): array
    {
        $voulue = 64 + (int) round(2.2 * min(Str::length($this->titre), 45));
        $fixe = $colonnes['numero']['largeur'];
        $autres = array_sum(array_column($colonnes, 'largeur')) - $fixe;
        if ($fixe + $autres >= $voulue) {
            return $colonnes;
        }

        return [
            'numero' => $colonnes['numero'],
            ...array_map(fn (array $colonne): array => [...$colonne, 'largeur' => (int) ceil($colonne['largeur'] * ($voulue - $fixe) / $autres)], array_diff_key($colonnes, ['numero' => true])),
        ];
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
     * « Liste des doctorants en D2 et D3, état d'avancement, novembre 2026 » ou « Liste des doctorants retardataires, 17 décembre 2026 »
     * (séances nommées ainsi). Le jour ou le mois n'est écrit que s'il est commun à tous. Recopié dans `ChoixSeancesEvaluees`.
     *
     * @param  Collection<int, ProcesVerbal>  $evaluations
     */
    private static function titreEvaluations(Collection $evaluations): string
    {
        $niveaux = $evaluations->pluck('niveau')->filter()->unique()->sort()->values();
        $seances = $evaluations->map(fn (ProcesVerbal $pv): ?Seance => $pv->passage?->seance);
        $retardataires = $seances->every(fn (?Seance $seance): bool => (bool) $seance?->pourRetardataires());
        $dates = $evaluations->pluck('evalue_le');

        return 'Liste des doctorants'.match (true) {
            $retardataires => ' retardataires',
            $niveaux->count() === 1 => ' '.(self::NIVEAUX[$niveaux->first()] ?? ''),
            $niveaux->count() === 2 => ' en '.$niveaux->implode(' et '),
            default => '',
        }.(! $retardataires && $seances->every(fn (?Seance $seance): bool => $seance?->type === TypeSeance::EtatAvancement) ? ', état d\'avancement' : '')
            .match (true) {
                $dates->unique(fn ($date): string => $date->format('Y-m-d'))->count() === 1 => ', '.GabaritActe::dateLongue($dates->first()),
                $dates->unique(fn ($date): string => $date->format('Y-m'))->count() === 1 => ', '.$dates->first()->locale('fr')->translatedFormat('F Y'),
                default => '',
            };
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $lignes
     */
    private static function titreParDefaut(Collection $lignes): string
    {
        $niveau = self::niveauCommun($lignes);

        return match (self::genreDe($lignes)) {
            'c' => $lignes->every('admis', true) ? 'Liste des candidats admis au doctorat' : 'Liste des candidats au doctorat',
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
