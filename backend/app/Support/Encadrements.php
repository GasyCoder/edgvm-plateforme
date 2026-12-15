<?php

namespace App\Support;

use App\Enums\StatutDoctorant;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\Reglage;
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
     * @return Collection<int, array{cle: string, nom: string, equipe: ?string, niveaux: array<string, int>, direction: int, co_direction: int, co_encadrement: int, candidats: int, charge: int|float, limite: int, places: int|float, etat: string, doctorants: array<int, array{uuid: string, nom: string, niveau: string, role: string}>}>
     */
    public static function liste(): Collection
    {
        $limite = self::limite();
        $poids = self::poidsCoDirection();
        $membres = MembreEquipe::query()->with('equipeAccueil')->orderBy('id')->get()->keyBy(fn (MembreEquipe $membre): string => self::cle($membre->nom));
        $actifs = Doctorant::query()->with(['inscriptionCourante', 'derniereInscription'])->where('statut', StatutDoctorant::Actif)->orderBy('id')
            ->get(['id', 'uuid', 'nom', 'prenoms', 'directeur_these', 'co_directeur', 'co_encadrant']);
        $candidats = Doctorant::query()->where('statut', StatutDoctorant::Candidat)->where(fn ($q) => $q->whereNull('decision_candidature')->orWhere('decision_candidature', '!=', 'non_admis'))
            ->pluck('directeur_these')->filter()->countBy(fn (string $nom): string => self::cle($nom));

        $personnes = [];
        foreach ($actifs as $doctorant) {
            foreach (['directeur_these' => 'directeur', 'co_directeur' => 'co_directeur', 'co_encadrant' => 'co_encadrant'] as $champ => $role) {
                $cle = self::cle($doctorant->{$champ});
                if ($cle === '') {
                    continue;
                }
                $personnes[$cle]['formes'][] = trim(preg_replace('/\s+/', ' ', (string) $doctorant->{$champ}));
                $personnes[$cle]['doctorants'][] = ['uuid' => $doctorant->uuid, 'nom' => $doctorant->nomComplet(), 'niveau' => $doctorant->niveauConnu(), 'role' => $role];
            }
        }

        return collect($personnes)->map(function (array $personne, string $cle) use ($membres, $candidats, $limite, $poids): array {
            $roles = collect($personne['doctorants'])->countBy('role');
            $direction = (int) $roles->get('directeur', 0);
            $niveaux = collect($personne['doctorants'])->where('role', 'directeur')->countBy(fn (array $d): string => $d['niveau'] ?: 'Autre');
            $charge = self::nombre($direction + $poids * (int) $roles->get('co_directeur', 0));
            $places = self::nombre(max(0, $limite - $charge));
            $membre = $membres->get($cle);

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
