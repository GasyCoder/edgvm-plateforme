<?php

namespace App\Support;

use App\Enums\RoleIntervenant;
use App\Enums\StatutSeance;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentPdf;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Fiche de programme d'une séance, à afficher ou à distribuer : en PDF (A4 paysage, en-tête officiel) et en Excel.
 * Seulement ce qui s'annonce publiquement : jamais de matricule, de coordonnées ni de paiement.
 * Un membre d'équipe n'y trouve que les passages qu'il voit dans la plateforme : la fiche est alors un extrait.
 * Jointe à un e-mail, la fiche est personnelle : le doctorant y trouve son seul passage, un modérateur les siens.
 */
class ProgrammeSeance
{
    /** Intervalle à partir duquel l'attente entre deux passages devient une ligne « Pause » (minutes) */
    private const PAUSE_AFFICHEE = 10;

    private const A_DESIGNER = 'À désigner';

    /** Mises en page du PDF, de la plus aérée à la plus serrée (styles de la vue) : la première qui tient */
    private const PRESENTATIONS = ['aere', 'serre', 'dense'];

    /** Passages par feuille quand le programme en demande plusieurs ; moins si les listes de noms sont trop longues */
    private const PAR_FEUILLE = [10, 7, 5];

    /** Au-delà, inutile d'essayer de tout mettre sur une seule feuille */
    private const MAX_UNE_FEUILLE = 20;

    private const RELATIONS = ['anneeUniversitaire', 'passages.doctorant.equipeAccueil', 'passages.doctorant.inscriptionCourante', 'passages.doctorant.derniereInscription', 'passages.intervenants'];

    /**
     * @param  Collection<int, Passage>  $passages
     * @param  ?string  $extrait  ce que contient la fiche quand elle ne donne pas tous les passages
     * @param  ?Passage  $personnel  le passage auquel la fiche est réservée
     */
    private function __construct(private readonly Seance $seance, public readonly Collection $passages, private readonly ?string $extrait = null, private readonly ?Passage $personnel = null) {}

    /** Programme entier : celui que l'École affiche. */
    public static function complet(Seance $seance): self
    {
        $seance->load(self::RELATIONS);

        return new self($seance, $seance->passages->toBase());
    }

    /** Programme d'une seule personne, joint à sa convocation : son passage, rien sur ceux des autres. */
    public static function individuel(Passage $passage): self
    {
        $passage->load(['seance.anneeUniversitaire', 'doctorant.equipeAccueil', 'doctorant.inscriptionCourante', 'doctorant.derniereInscription', 'intervenants']);

        return new self($passage->seance, collect([$passage]), personnel: $passage);
    }

    /** Programme d'un modérateur ou d'un membre du jury, joint à sa convocation : les passages où il intervient. */
    public static function deIntervenant(Seance $seance, MembreEquipe $membre): self
    {
        $seance->load(self::RELATIONS);
        $siens = $seance->passages->toBase()->filter(fn (Passage $passage): bool => $passage->intervenants->contains('id', $membre->id))->values();

        return new self($seance, $siens, $siens->count() < $seance->passages->count() ? 'Extrait : passages où vous intervenez.' : null);
    }

    public static function pour(Seance $seance, User $user): self
    {
        $seance->load(self::RELATIONS);
        $visibles = $seance->passagesVisiblesPour($user);

        return new self($seance, $visibles, $visibles->count() < $seance->passages->count() ? 'Extrait : passages de vos doctorants et ceux où vous intervenez.' : null);
    }

    public function estExtrait(): bool
    {
        return $this->extrait !== null;
    }

    /** « 08:00 à 10:30 » */
    public function horaire(): string
    {
        return $this->passages->min('debut')?->format('H:i').' à '.$this->passages->max('fin')?->format('H:i');
    }

    /** Ce qu'il faut savoir avant de distribuer la fiche. */
    public function mention(): ?string
    {
        return $this->seance->statut === StatutSeance::Annulee ? 'Séance annulée' : null;
    }

    /**
     * Adresse du QR code : la page publique de vérification, avec l'empreinte du programme au moment de l'impression.
     */
    public function adresseVerification(): string
    {
        return rtrim((string) config('app.url'), '/').'/verifier/programme/'.$this->seance->codeVerification().'?v='
            .($this->personnel ? self::empreinte($this->seance, $this->passages, $this->personnel->id).'&p='.$this->personnel->id : self::empreinte($this->seance, $this->seance->passages));
    }

    /**
     * Ce que dit la page de vérification d'une fiche imprimée avec cette empreinte.
     *
     * @param  Collection<int, Passage>  $passages  ceux de la fiche : tous, ou le seul passage d'une fiche personnelle
     * @param  ?int  $personnel  numéro du passage d'une fiche personnelle
     * @return array{titre: string, classe: string, explication: ?string}
     */
    public static function etatFiche(Seance $seance, mixed $empreinte, Collection $passages, ?int $personnel = null): array
    {
        return match (true) {
            $seance->statut === StatutSeance::Annulee => ['titre' => 'Séance annulée', 'classe' => 'annule', 'explication' => 'Cette séance n\'aura pas lieu.'],
            ! is_string($empreinte) || ! hash_equals(self::empreinte($seance, $passages, $personnel), $empreinte) => ['titre' => 'Programme modifié', 'classe' => 'attention', 'explication' => 'La fiche présentée ne correspond pas au programme actuel. Demandez la dernière version à la scolarité.'],
            default => ['titre' => 'Programme authentique et à jour', 'classe' => 'valide', 'explication' => null],
        };
    }

    /**
     * Passages montrés à qui scanne la fiche, sans connexion : horaire, initiales et équipe, jamais le nom.
     *
     * @param  Collection<int, Passage>  $passages
     * @return Collection<int, array{horaire: string, initiales: string, equipe: string}>
     */
    public static function passagesPublics(Collection $passages): Collection
    {
        return $passages->toBase()->map(fn (Passage $passage): array => [
            'horaire' => $passage->debut->format('H:i').' à '.$passage->fin->format('H:i'),
            'initiales' => collect(preg_split('/[\s-]+/u', $passage->doctorant->nomComplet(), -1, PREG_SPLIT_NO_EMPTY))->map(fn (string $mot) => Str::upper(Str::substr($mot, 0, 1)).'.')->implode(' '),
            'equipe' => (string) $passage->doctorant->equipeAccueil?->sigle,
        ]);
    }

    /**
     * Empreinte de tout ce que la fiche annonce (date, lieu, passages, modérateurs et jury) : elle change avec le programme.
     * Celle d'une fiche personnelle ne dépend que de son passage.
     *
     * @param  Collection<int, Passage>  $passages
     */
    private static function empreinte(Seance $seance, Collection $passages, ?int $personnel = null): string
    {
        $contenu = [
            $seance->titre, (string) $seance->lieu, $seance->date->toDateString(),
            $passages->map(fn (Passage $passage): array => [
                $passage->doctorant_id, $passage->debut->format('H:i'), $passage->fin->format('H:i'), (string) $passage->sujet,
                $passage->intervenants->map(fn (MembreEquipe $membre): string => $membre->pivot->role.':'.$membre->id)->sort()->values()->all(),
            ])->values()->all(),
            ...($personnel ? ['passage '.$personnel] : []),
        ];

        return substr(hash_hmac('sha256', (string) json_encode($contenu), (string) config('app.key')), 0, 12);
    }

    /**
     * Passages dans l'ordre, avec une ligne pour chaque vraie pause. Un extrait n'a pas de pause :
     * l'intervalle y est le plus souvent le passage d'un autre doctorant.
     *
     * @return Collection<int, array{pause: bool, numero: ?int, debut: string, fin: string, nom: string, niveau: string, equipe: string, sujet: string, moderation: array<int, string>, jury: array<int, string>}>
     */
    public function lignes(): Collection
    {
        $lignes = collect();
        $precedent = null;

        foreach ($this->passages->values() as $index => $passage) {
            $attente = $precedent ? (int) $precedent->fin->diffInMinutes($passage->debut) : 0;
            $nommee = $precedent ? ($this->seance->pauses[$precedent->fin->format('H:i')] ?? null) : null;
            if (! $this->estExtrait() && $attente > 0 && ($nommee !== null || ($attente >= self::PAUSE_AFFICHEE && $attente > (int) $this->seance->pause))) {
                $lignes->push($this->ligne(null, $precedent->fin->format('H:i'), $passage->debut->format('H:i'), ['nom' => $nommee ?? 'Pause']));
            }
            $lignes->push($this->ligne($this->rang($index), $passage->debut->format('H:i'), $passage->fin->format('H:i'), [
                'nom' => $passage->doctorant->nomComplet(),
                'niveau' => $passage->doctorant->niveauConnu(),
                'equipe' => (string) $passage->doctorant->equipeAccueil?->sigle,
                'sujet' => (string) ($passage->sujet ?: $passage->doctorant->sujet_these),
                'moderation' => self::abregerGrades($passage->listeIntervenants([RoleIntervenant::Moderateur])),
                'jury' => $this->jury($passage),
            ]));
            $precedent = $passage;
        }

        return $lignes;
    }

    /** Numéro d'ordre ; sur une fiche personnelle, celui du passage dans la séance. */
    private function rang(int $index): int
    {
        return $this->personnel ? $this->seance->passages()->where('debut', '<', $this->personnel->debut)->count() + 1 : $index + 1;
    }

    /**
     * Séance, date, horaire, lieu... dans l'ordre d'affichage, sans les valeurs vides.
     *
     * @return array<string, string>
     */
    public function informations(): array
    {
        $compte = fn (int $nombre, string $qui): ?string => $nombre > 0 ? $nombre.' '.$qui.($nombre > 1 ? 's' : '') : null;
        $candidats = $this->seance->pourCandidats() ? $this->passages->where('cas_special', false)->count() : 0;
        $partage = $this->seance->deroulementPassage();
        $duree = (int) $this->personnel?->debut->diffInMinutes($this->personnel->fin);

        return array_filter([
            'Date' => Str::ucfirst($this->seance->date->locale('fr')->translatedFormat('l j F Y')),
            'Horaire' => $this->horaire(),
            'Lieu' => (string) $this->seance->lieu,
            /* Inutile quand le titre, juste au-dessus, commence déjà par le type */
            'Type de séance' => $this->seance->intitule() === $this->seance->titre ? '' : $this->seance->type->libelle(),
            'Année universitaire' => (string) $this->seance->anneeUniversitaire?->libelle,
            'Durée' => $this->personnel ? $duree.' minutes'.($partage && $duree === $this->seance->duree_passage ? ' : '.$partage : ', questions et réponses incluses') : '',
            'Passages' => $this->personnel ? '' : implode(' et ', array_filter([$compte($candidats, 'candidat'), $compte($this->passages->count() - $candidats, 'doctorant')])).', '.$this->seance->duree_passage.' minutes par passage'
                .($partage ? ' : '.$partage : ', questions et réponses incluses'),
        ], fn (string $valeur) => $valeur !== '');
    }

    /**
     * Programme complet de la séance, joint en second fichier à côté d'un programme personnel
     * (convocations, envoi depuis un passage) : dessiné une fois pour tous les e-mails (`pdfEnMemoire`).
     */
    public static function joindreComplet(MailMessage $message, Seance $seance): MailMessage
    {
        $complet = self::complet($seance);

        return $message->attachData($complet->pdfEnMemoire(), 'programme-complet-'.Str::limit(Str::slug($seance->titre), 80, '').'-'.$seance->date->toDateString().'.pdf', ['mime' => 'application/pdf']);
    }

    public function nomFichier(string $format): string
    {
        return 'programme-'.Str::limit(Str::slug($this->personnel ? $this->personnel->doctorant->nomComplet() : $this->seance->titre), 80, '').'-'.$this->seance->date->toDateString().'.'.$format;
    }

    /**
     * @param  ?int  $parFeuille  nombre de passages par feuille, au lieu d'un tableau continu
     */
    public function html(string $presentation = 'aere', ?int $parFeuille = null): string
    {
        $lignes = $this->lignes();
        $adresse = $this->adresseVerification();

        return view('seances.programme', [
            'presentation' => $presentation,
            'seance' => $this->seance,
            'titre' => $this->seance->titre,
            'mention' => $this->mention(),
            'niveau' => $this->niveauCommun(),
            'extrait' => $this->extrait,
            'personnel' => $this->personnel !== null,
            'informations' => $this->informations(),
            'feuilles' => $parFeuille ? self::feuilles($lignes, $parFeuille) : [$lignes],
            'candidats' => $this->seance->pourCandidats(),
            'cas_speciaux' => $this->aDesCasSpeciaux(),
            'soutenance' => $this->seance->estSoutenance(),
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
            'ville' => ReglagesActes::texte('ville'),
            'fait_le' => GabaritActe::dateLongue(now()),
            'adresse' => $adresse,
            'qr' => CodeQr::image($adresse),
            'fonction' => ReglagesActes::texte('signataire_fonction'),
            'directeur' => ReglagesApplication::directeurAvecGrade(),
        ])->render();
    }

    /**
     * Sur une seule feuille tant que c'est lisible (une quinzaine de passages avec de longs titres) ; au-delà, dix passages
     * par feuille, ou moins si des listes trop longues ne le permettent pas. Chaque feuille porte le QR code en haut à droite.
     */
    public function pdf(): string
    {
        $pdf = $this->passages->count() <= self::MAX_UNE_FEUILLE ? $this->premiereQuiTient(1) : null;
        foreach (self::PAR_FEUILLE as $parFeuille) {
            $pdf ??= $this->premiereQuiTient((int) ceil($this->passages->count() / $parFeuille), $parFeuille);
        }
        $pdf ??= $this->rendre('serre');

        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(752, 572, 'Page {PAGE_NUM} sur {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('Helvetica'), 7.5, [0.35, 0.35, 0.35]);

        return $pdf->output();
    }

    /**
     * Le même PDF pour tous les e-mails d'un envoi : dessiné une fois, puis relu tant que rien n'a changé sur la fiche.
     */
    public function pdfEnMemoire(): string
    {
        return (string) base64_decode(Cache::remember('programme-seance:'.hash('sha256', $this->html()), now()->addDay(), fn (): string => base64_encode($this->pdf())));
    }

    /** La présentation la plus aérée qui donne ce nombre de pages. */
    private function premiereQuiTient(int $pages, ?int $parFeuille = null): ?DocumentPdf
    {
        foreach (self::PRESENTATIONS as $presentation) {
            $pdf = $this->rendre($presentation, $parFeuille);
            if ($pdf->getDomPDF()->getCanvas()->get_page_count() === $pages) {
                return $pdf;
            }
        }

        return null;
    }

    private function rendre(string $presentation, ?int $parFeuille = null): DocumentPdf
    {
        $pdf = Pdf::loadHTML($this->html($presentation, $parFeuille))
            ->setPaper('a4', 'landscape')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica']);
        $pdf->render();

        return $pdf;
    }

    /**
     * Le même nombre de passages sur chaque feuille ; une pause qui tombe entre deux feuilles ouvre la suivante.
     *
     * @param  Collection<int, array<string, mixed>>  $lignes
     * @return array<int, Collection<int, array<string, mixed>>>
     */
    private static function feuilles(Collection $lignes, int $parFeuille): array
    {
        $passages = 0;

        return $lignes->groupBy(function (array $ligne) use (&$passages, $parFeuille): int {
            $feuille = intdiv($passages, $parFeuille);
            $passages += $ligne['pause'] ? 0 : 1;

            return $feuille;
        })->values()->all();
    }

    /**
     * « Doctorants en première année (D1) » quand tous les doctorants imprimés ont le même niveau, sinon rien
     * (candidats et soutenances n'ont pas de niveau à annoncer).
     */
    private function niveauCommun(): ?string
    {
        if ($this->seance->pourCandidats() || $this->seance->estSoutenance()) {
            return null;
        }

        $niveaux = $this->lignes()->reject(fn (array $ligne): bool => $ligne['pause'])->pluck('niveau')->unique();

        return $niveaux->count() === 1 ? match ($niveaux->first()) {
            'D1' => 'Doctorants en première année (D1)',
            'D2' => 'Doctorants en deuxième année (D2)',
            'D3' => 'Doctorants en troisième année (D3)',
            'Dérogation' => 'Doctorants en dérogation',
            default => null,
        } : null;
    }

    /**
     * Écrit le classeur dans un fichier temporaire et renvoie son chemin.
     */
    public function excel(): string
    {
        $candidats = $this->seance->pourCandidats();
        $melange = $this->aDesCasSpeciaux();
        $soutenance = $this->seance->estSoutenance();
        $adresse = $this->adresseVerification();
        $titres = [
            ['style' => 'institution', 'texte' => ReglagesApplication::texte('ecole.universite')],
            ['style' => 'institution', 'texte' => ReglagesApplication::texte('ecole.nom')],
            ['style' => 'grand', 'texte' => 'PROGRAMME'],
            ['style' => 'institution', 'texte' => $this->seance->titre],
            ...array_map(fn (string $niveau): array => ['style' => 'institution', 'texte' => $niveau], array_filter([$this->niveauCommun()])),
        ];
        foreach (array_filter([$this->mention(), $this->extrait]) as $avis) {
            $titres[] = ['style' => 'avis', 'texte' => $avis];
        }
        foreach ($this->informations() as $libelle => $valeur) {
            $titres[] = ['style' => 'information', 'libelle' => $libelle, 'texte' => $valeur];
        }

        $colonnes = array_filter([
            'numero' => ['titre' => 'N°', 'largeur' => 6, 'centre' => true],
            'debut' => ['titre' => 'Début', 'largeur' => 9, 'centre' => true],
            'fin' => ['titre' => 'Fin', 'largeur' => 9, 'centre' => true],
            'nom' => ['titre' => $melange ? 'Nom' : ($candidats ? 'Candidat' : 'Doctorant'), 'largeur' => 28, 'gras' => true],
            'niveau' => $candidats ? null : ['titre' => 'Niveau', 'largeur' => 12, 'centre' => true],
            'equipe' => ['titre' => 'Équipe', 'largeur' => 11, 'centre' => true],
            'sujet' => ['titre' => $candidats && ! $melange ? 'Projet de thèse' : 'Sujet', 'largeur' => 46],
            'moderation' => $soutenance ? null : ['titre' => 'Modération', 'largeur' => 44],
            'jury' => $soutenance ? ['titre' => 'Jury', 'largeur' => 44] : null,
        ]);

        return FichierExcel::ecrireClasseur([[
            'nom' => 'Programme',
            'titres' => $titres,
            'colonnes' => array_values($colonnes),
            'rangees' => $this->lignes()->map(fn (array $ligne): array => [
                'valeurs' => array_map(fn (string $cle): mixed => is_array($ligne[$cle]) ? self::enListe($ligne[$cle]) : $ligne[$cle], array_keys($colonnes)),
                'gris' => $ligne['pause'],
            ])->all(),
            'note' => ['texte' => 'Vérifier l\'authenticité : '.$adresse, 'adresse' => $adresse],
        ]]);
    }

    private function aDesCasSpeciaux(): bool
    {
        return $this->seance->pourCandidats() && $this->passages->contains('cas_special', true);
    }

    /**
     * @param  array<string, string|array<int, string>>  $valeurs
     * @return array{pause: bool, numero: ?int, debut: string, fin: string, nom: string, niveau: string, equipe: string, sujet: string, moderation: array<int, string>, jury: array<int, string>}
     */
    private function ligne(?int $numero, string $debut, string $fin, array $valeurs): array
    {
        $pause = $numero === null;

        return [
            'pause' => $pause, 'numero' => $numero, 'debut' => $debut, 'fin' => $fin, 'nom' => $valeurs['nom'],
            'niveau' => $valeurs['niveau'] ?? '', 'equipe' => $valeurs['equipe'] ?? '', 'sujet' => $valeurs['sujet'] ?? '',
            'moderation' => ($valeurs['moderation'] ?? []) ?: ($pause ? [] : [self::A_DESIGNER]),
            'jury' => ($valeurs['jury'] ?? []) ?: ($pause ? [] : [self::A_DESIGNER]),
        ];
    }

    /**
     * Jury d'une séance de communication ; pour une soutenance, chaque nom avec son rôle.
     *
     * @return array<int, string>
     */
    private function jury(Passage $passage): array
    {
        $soutenance = $this->seance->estSoutenance();
        $roles = $soutenance ? array_values(array_filter(RoleIntervenant::cases(), fn (RoleIntervenant $role) => $role->estJury())) : [RoleIntervenant::Jury];

        return self::abregerGrades($passage->listeIntervenants($roles, $soutenance));
    }

    /**
     * « Professeur Titulaire RAKOTO Jean » devient « Pr Tit. RAKOTO Jean » : un nom tient sur une ligne du tableau.
     *
     * @param  array<int, string>  $noms
     * @return array<int, string>
     */
    public static function abregerGrades(array $noms): array
    {
        return array_map(fn (string $nom): string => (string) preg_replace(
            ['/^(Professeure?|Pr)\s+Tit(ulaire\b|\.|\b)\s*/iu', '/^Professeure?\s+/iu', '/^Docteure?\s+/iu'],
            ['Pr Tit. ', 'Pr ', 'Dr '],
            $nom,
        ), $noms);
    }

    /**
     * Un nom par ligne, précédé d'un tiret dès qu'il y en a plusieurs.
     *
     * @param  array<int, string>  $noms
     */
    private static function enListe(array $noms): string
    {
        return count($noms) > 1 ? '- '.implode("\n- ", $noms) : (string) ($noms[0] ?? '');
    }
}
