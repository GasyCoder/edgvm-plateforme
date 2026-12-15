<?php

namespace App\Support;

use App\Enums\StatutDoctorant;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\Reglage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Nombre de doctorants suivis par chaque directeur de thèse, comparé à la limite de l'École (12 par défaut).
 * Les encadrants sont saisis en texte libre sur les dossiers : une même personne écrite de plusieurs façons
 * (« Professeur Tit. RAKOTO Jean », « Pr Rakoto Jean ») est reconnue en retirant titres, accents et espaces.
 * Seuls les doctorants actifs comptent ; la direction compte pour 1, la co-direction selon le réglage (0, 0,5 ou 1),
 * le co-encadrement n'est qu'indiqué. Les candidats qui proposent ce directeur sont indiqués à part.
 */
class Encadrements
{
    public const LIMITE = 12;

    /** Titres retirés en tête du nom avant de comparer */
    private const TITRES = ['professeure', 'professeur', 'prof', 'pr', 'docteure', 'docteur', 'dr', 'hdr', 'titulaire', 'tit', 'maitre', 'de', 'conferences', 'mcf', 'associe', 'associee', 'emerite', 'ingenieur', 'ing', 'mme', 'mr', 'm'];

    public const ETATS = ['atteint' => 'Limite atteinte', 'proche' => 'Proche de la limite', 'disponible' => 'Places disponibles'];

    public static function limite(): int
    {
        return max(1, (int) Reglage::valeur('encadrement.limite', (string) self::LIMITE));
    }

    /** Poids d'une co-direction dans la limite : 0, 0,5 ou 1 */
    public static function poidsCoDirection(): float
    {
        return (float) Reglage::valeur('encadrement.co_direction', '0');
    }

    /** « Professeur Tit. Rakoto  Jéan » et « Pr RAKOTO Jean » donnent « RAKOTO JEAN » */
    public static function cle(?string $nom): string
    {
        $mots = preg_split('/[\s.,;:()]+/', Str::ascii(mb_strtolower(trim((string) $nom))), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        while ($mots !== [] && count($mots) > 1 && in_array($mots[0], self::TITRES, true)) {
            array_shift($mots);
        }

        return mb_strtoupper(implode(' ', $mots));
    }

    /**
     * Personne désignée par un nom écrit dans un dossier : la fiche « Membres d'équipe » qui lui correspond
     * (prénom en plus ou en moins, mots dans un autre ordre : `DirecteurThese::trouver`), dont le nom sert de clé ;
     * sinon le nom écrit, sans ses titres.
     *
     * @param  Collection<int, MembreEquipe>  $membres
     * @return array{cle: string, membre: ?MembreEquipe}
     */
    private static function reconnaitre(?string $nom, Collection $membres): array
    {
        if (self::cle($nom) === '') {
            return ['cle' => '', 'membre' => null];
        }
        $membre = DirecteurThese::trouver($nom, $membres);

        return ['cle' => self::cle($membre?->nom ?? $nom), 'membre' => $membre];
    }

    /**
     * @return Collection<int, array{cle: string, nom: string, equipe: ?string, niveaux: array<string, int>, direction: int, co_direction: int, co_encadrement: int, candidats: int, charge: int|float, limite: int, places: int|float, etat: string, doctorants: array<int, array{uuid: string, nom: string, niveau: string, role: string}>}>
     */
    public static function liste(): Collection
    {
        $limite = self::limite();
        $poids = self::poidsCoDirection();
        $membres = MembreEquipe::query()->with('equipeAccueil')->orderBy('id')->get();
        $reconnus = [];
        $reconnaitre = function (?string $nom) use ($membres, &$reconnus): array {
            $texte = trim(preg_replace('/\s+/', ' ', (string) $nom));

            return $reconnus[$texte] ??= self::reconnaitre($texte, $membres);
        };
        $actifs = Doctorant::query()->with(['inscriptionCourante', 'derniereInscription'])->where('statut', StatutDoctorant::Actif)->orderBy('id')
            ->get(['id', 'uuid', 'nom', 'prenoms', 'directeur_these', 'co_directeur', 'co_encadrant']);
        $candidats = Doctorant::query()->where('statut', StatutDoctorant::Candidat)->where(fn ($q) => $q->whereNull('decision_candidature')->orWhere('decision_candidature', '!=', 'non_admis'))
            ->pluck('directeur_these')->filter()->countBy(fn (string $nom): string => $reconnaitre($nom)['cle']);

        $personnes = [];
        foreach ($actifs as $doctorant) {
            foreach (['directeur_these' => 'directeur', 'co_directeur' => 'co_directeur', 'co_encadrant' => 'co_encadrant'] as $champ => $role) {
                ['cle' => $cle, 'membre' => $membre] = $reconnaitre($doctorant->{$champ});
                if ($cle === '') {
                    continue;
                }
                $personnes[$cle]['membre'] = $membre;
                $personnes[$cle]['formes'][] = trim(preg_replace('/\s+/', ' ', (string) $doctorant->{$champ}));
                $personnes[$cle]['doctorants'][] = ['uuid' => $doctorant->uuid, 'nom' => $doctorant->nomComplet(), 'niveau' => $doctorant->niveauConnu(), 'role' => $role];
            }
        }

        return collect($personnes)->map(function (array $personne, string $cle) use ($candidats, $limite, $poids): array {
            $roles = collect($personne['doctorants'])->countBy('role');
            $direction = (int) $roles->get('directeur', 0);
            $niveaux = collect($personne['doctorants'])->where('role', 'directeur')->countBy(fn (array $d): string => $d['niveau'] ?: 'Autre');
            $charge = self::nombre($direction + $poids * (int) $roles->get('co_directeur', 0));
            $places = self::nombre(max(0, $limite - $charge));
            $membre = $personne['membre'];

            return [
                'cle' => $cle,
                'nom' => $membre?->nomAvecTitre() ?? collect($personne['formes'])->countBy()->sortDesc(SORT_NUMERIC)->keys()->first(),
                'equipe' => $membre?->equipeAccueil?->sigle,
                'niveaux' => ['D1' => (int) $niveaux->get('D1', 0), 'D2' => (int) $niveaux->get('D2', 0), 'D3' => (int) $niveaux->get('D3', 0),
                    'Dérogation' => (int) $niveaux->filter(fn (int $n, string $niveau): bool => str_starts_with($niveau, 'Dérogation'))->sum(), 'Autre' => (int) $niveaux->get('Autre', 0)],
                'direction' => $direction,
                'co_direction' => (int) $roles->get('co_directeur', 0),
                'co_encadrement' => (int) $roles->get('co_encadrant', 0),
                'candidats' => (int) $candidats->get($cle, 0),
                'charge' => $charge,
                'limite' => $limite,
                'places' => $places,
                'etat' => $charge >= $limite ? 'atteint' : ($places <= 2 ? 'proche' : 'disponible'),
                'doctorants' => collect($personne['doctorants'])->sortBy(fn (array $d): string => ['directeur' => 0, 'co_directeur' => 1, 'co_encadrant' => 2][$d['role']].$d['niveau'].$d['nom'])->values()->all(),
            ];
        })->sortBy([['charge', 'desc'], ['nom', 'asc']])->values();
    }

    /**
     * Directeurs qui atteindraient ou dépasseraient la limite : le nom saisi dans un dossier (sans recompter le doctorant
     * modifié, « sauf »), ou les directeurs proposés par les candidats que l'on va admettre. Rien n'est bloqué : l'École décide.
     *
     * @param  array<int, string>  $candidats  UUID des candidats à admettre
     * @return array<int, array{nom: string, actuels: int|float, ajout: int, apres: int|float, limite: int, depasse: bool}>
     */
    public static function verifier(?string $nom, ?string $sauf = null, array $candidats = []): array
    {
        $ajouts = [];
        $membres = MembreEquipe::query()->orderBy('id')->get();
        if (($cle = self::reconnaitre($nom, $membres)['cle']) !== '') {
            $ajouts[$cle] = ['saisi' => trim(preg_replace('/\s+/', ' ', (string) $nom)), 'ajout' => 1];
        }
        $aAdmettre = $candidats === [] ? collect() : Doctorant::query()->whereIn('uuid', $candidats)->where('statut', '!=', StatutDoctorant::Actif)->get(['uuid', 'directeur_these']);
        foreach ($aAdmettre as $candidat) {
            if (($cle = self::reconnaitre($candidat->directeur_these, $membres)['cle']) !== '') {
                $ajouts[$cle] = ['saisi' => $ajouts[$cle]['saisi'] ?? trim((string) $candidat->directeur_these), 'ajout' => ($ajouts[$cle]['ajout'] ?? 0) + 1];
            }
        }
        if ($ajouts === []) {
            return [];
        }

        $liste = self::liste()->keyBy('cle');
        $limite = self::limite();

        return collect($ajouts)->map(function (array $ajout, string $cle) use ($liste, $limite, $sauf): array {
            $encadrant = $liste->get($cle);
            $dejaCompte = $sauf !== null && collect($encadrant['doctorants'] ?? [])->contains(fn (array $d): bool => $d['uuid'] === $sauf && $d['role'] === 'directeur');
            $actuels = self::nombre(($encadrant['charge'] ?? 0) - ($dejaCompte ? 1 : 0));
            $apres = self::nombre($actuels + $ajout['ajout']);

            return ['nom' => $encadrant['nom'] ?? $ajout['saisi'], 'actuels' => $actuels, 'ajout' => $ajout['ajout'], 'apres' => $apres, 'limite' => $limite, 'depasse' => $apres > $limite];
        })->filter(fn (array $v): bool => $v['apres'] >= $limite)->values()->all();
    }

    /** Titre de la liste imprimée selon l'onglet choisi */
    public const TITRES_LISTE = [
        'tous' => 'Directeurs de thèse et doctorants encadrés',
        'atteint' => 'Directeurs de thèse ayant atteint la limite',
        'proche' => 'Directeurs de thèse proches de la limite',
        'disponible' => 'Directeurs de thèse avec des places disponibles',
    ];

    /**
     * Liste filtrée par état (« atteint », « proche », « disponible ») et par texte (nom, équipe, doctorant).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function filtree(?string $etat = null, ?string $recherche = null): Collection
    {
        $terme = Str::lower(Str::ascii(trim((string) $recherche)));

        return self::liste()
            ->when(isset(self::ETATS[(string) $etat]), fn (Collection $l) => $l->where('etat', $etat))
            ->when($terme !== '', fn (Collection $l) => $l->filter(fn (array $e): bool => str_contains(
                Str::lower(Str::ascii(implode(' ', [$e['nom'], $e['equipe'], ...array_column($e['doctorants'], 'nom')]))), $terme)))
            ->values();
    }

    /** Ce que dit la colonne « Nouveaux candidats » */
    public static function libelleEtat(array $encadrant): string
    {
        $nombre = fn (int|float $v): string => str_replace('.', ',', (string) $v);

        return match ($encadrant['etat']) {
            'atteint' => $encadrant['charge'] > $encadrant['limite'] ? 'Dépassé de '.$nombre(self::nombre($encadrant['charge'] - $encadrant['limite'])) : 'Déjà atteint',
            'proche' => 'Plus que '.$nombre($encadrant['places']).' place'.($encadrant['places'] > 1 ? 's' : ''),
            default => $nombre($encadrant['places']).' places',
        };
    }

    public static function html(?string $etat = null, ?string $recherche = null): string
    {
        $liste = self::filtree($etat, $recherche);
        $titre = self::TITRES_LISTE[isset(self::ETATS[(string) $etat]) ? $etat : 'tous'];
        $adresse = ListeDoctorants::adresseSignee($titre, $liste->count());
        $poids = self::poidsCoDirection();

        return view('encadrements.liste', [
            'titre' => Str::upper($titre),
            'precisions' => 'Limite de l\'École : '.self::limite().' doctorants actifs par directeur. '
                .($poids == 0 ? 'Seule la direction compte dans la limite.' : 'Une co-direction compte pour '.($poids == 1 ? '1.' : 'moitié.'))
                .(trim((string) $recherche) !== '' ? ' Recherche : « '.trim((string) $recherche).' ».' : ''),
            'lignes' => $liste->map(fn (array $e): array => [...$e, 'libelle_etat' => self::libelleEtat($e)]),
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
    public static function pdf(?string $etat = null, ?string $recherche = null): string
    {
        $pdf = Pdf::loadHTML(self::html($etat, $recherche))
            ->setPaper('a4', 'landscape')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica']);
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(752, 572, 'Page {PAGE_NUM} sur {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('Helvetica'), 7.5, [0.35, 0.35, 0.35]);

        return $pdf->output();
    }

    /** Doctorants actifs sans directeur de thèse saisi */
    public static function sansDirecteur(): int
    {
        return Doctorant::query()->where('statut', StatutDoctorant::Actif)->where(fn ($q) => $q->whereNull('directeur_these')->orWhere('directeur_these', ''))->count();
    }

    private static function nombre(float|int $valeur): int|float
    {
        return floor($valeur) == $valeur ? (int) $valeur : round($valeur, 1);
    }
}
