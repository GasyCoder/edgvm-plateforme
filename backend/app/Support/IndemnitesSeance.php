<?php

namespace App\Support;

use App\Enums\RoleIntervenant;
use App\Enums\StatutSeance;
use App\Models\MembreEquipe;
use App\Models\Seance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * État des indemnités de séance (demandé par l'utilisateur) : les modérateurs, ou le jury d'une soutenance, des séances choisies,
 * une ligne par personne (N°, nom et prénom, montant, émargement), en Word modifiable. Rien n'est enregistré.
 */
class IndemnitesSeance
{
    public const TITRE = 'Indemnité de séance';

    /** Montant proposé par personne, en ariary */
    public const MONTANT = 100_000;

    public const MONTANT_MAX = 10_000_000;

    public const TITRE_MAX = 140;

    public const SEANCES_MAX = 20;

    /** Séances proposées sur la page, les plus récentes d'abord */
    public const PROPOSEES = 60;

    /** Largeurs des colonnes du Word (cm) : N°, nom et prénom, montant, émargement */
    private const LARGEURS = [1.2, 8.3, 3.1, 4.0];

    /**
     * @param  Collection<int, Seance>  $seances
     * @param  array<int, int>  $montants  montant d'une personne (id du membre), à la place du montant commun
     * @param  array<int, int>  $retires  personnes à ne pas mettre sur l'état
     */
    public function __construct(
        public string $titre,
        public Collection $seances,
        public int $montant = self::MONTANT,
        public array $montants = [],
        public array $retires = [],
    ) {}

    /**
     * Séances non annulées qui ont au moins un modérateur ou un membre du jury, avec le nombre de personnes.
     *
     * @return Collection<int, array{id: int, titre: string, type: string, type_libelle: string, date: string, heure_debut: ?string, lieu: ?string, personnes: int}>
     */
    public static function seancesProposees(): Collection
    {
        $seances = Seance::query()
            ->where('statut', '!=', StatutSeance::Annulee->value)
            ->whereHas('passages.intervenants')
            ->orderByDesc('date')->orderByDesc('heure_debut')->orderByDesc('id')
            ->limit(self::PROPOSEES)
            ->get();
        $nombres = DB::table('intervenants_passage')
            ->join('passages', 'passages.id', '=', 'intervenants_passage.passage_id')
            ->whereIn('passages.seance_id', $seances->pluck('id'))
            ->groupBy('passages.seance_id')
            ->selectRaw('passages.seance_id, count(distinct intervenants_passage.membre_equipe_id) as nombre')
            ->pluck('nombre', 'seance_id');

        return $seances->map(fn (Seance $seance): array => [
            'id' => $seance->id,
            'titre' => (string) $seance->titre,
            'type' => $seance->type->value,
            'type_libelle' => $seance->type->libelle(),
            'date' => $seance->date->toDateString(),
            'heure_debut' => $seance->heure_debut ? substr((string) $seance->heure_debut, 0, 5) : null,
            'lieu' => $seance->lieu,
            'personnes' => (int) ($nombres[$seance->id] ?? 0),
        ])->values();
    }

    /**
     * Modérateurs et jury des séances, une fois chacun, par ordre alphabétique, avec leurs rôles et leur nombre de passages.
     *
     * @param  array<int, int>  $seances
     * @return Collection<int, array{id: int, nom: string, titre: ?string, roles: array<int, string>, passages: int}>
     */
    public static function personnes(array $seances): Collection
    {
        $dansSeances = fn (Builder|BelongsToMany $q) => $q->whereIn('passages.seance_id', $seances);

        return MembreEquipe::query()
            ->whereHas('passages', $dansSeances)
            ->with(['passages' => $dansSeances])
            ->orderBy('nom')->orderBy('id')
            ->get()
            ->map(fn (MembreEquipe $membre): array => [
                'id' => $membre->id,
                'nom' => trim((string) $membre->nom),
                'titre' => $membre->titre,
                'roles' => $membre->passages->pluck('pivot.role')->unique()
                    ->map(fn (string $role): string => RoleIntervenant::tryFrom($role)?->libelle() ?? $role)->values()->all(),
                'passages' => $membre->passages->count(),
            ]);
    }

    /**
     * Lignes de l'état : personnes gardées, avec leur montant.
     *
     * @return Collection<int, array{nom: string, montant: int}>
     */
    public function lignes(): Collection
    {
        return self::personnes($this->seances->pluck('id')->all())
            ->reject(fn (array $personne): bool => in_array($personne['id'], $this->retires, true))
            ->map(fn (array $personne): array => ['nom' => $personne['nom'], 'montant' => $this->montants[$personne['id']] ?? $this->montant])
            ->values();
    }

    public static function montantEcrit(int $montant): string
    {
        return number_format($montant, 0, ',', "\u{00A0}")."\u{00A0}Ar";
    }

    /**
     * Ligne sous le titre pour chaque séance : titre, date, heure et lieu.
     *
     * @return array<int, string>
     */
    public function lignesSeances(): array
    {
        return $this->seances->sortBy(fn (Seance $seance): string => $seance->date->toDateString().' '.$seance->heure_debut)
            ->map(fn (Seance $seance): string => collect([
                trim((string) $seance->titre) ?: $seance->type->libelle(),
                ucfirst((string) $seance->date->copy()->locale('fr')->translatedFormat('l d F Y')).($seance->heure_debut ? ' à '.str_replace(':', 'h', substr((string) $seance->heure_debut, 0, 5)) : ''),
                $seance->lieu ? trim($seance->lieu) : null,
            ])->filter()->implode(', '))
            ->values()->all();
    }

    /**
     * Document Word dans un fichier temporaire, dont le chemin est renvoyé.
     */
    public function word(): string
    {
        $lignes = $this->lignes();
        $corps = FichierWord::paragraphe(FichierWord::morceau(mb_strtoupper($this->titre), ['gras' => true, 'souligne' => true, 'taille' => 15]), ['alignement' => 'center', 'avant' => 18, 'apres' => 8])
            .implode('', array_map(fn (string $ligne): string => FichierWord::paragraphe(FichierWord::morceau($ligne, ['taille' => 11.5]), ['alignement' => 'center', 'apres' => 2]), $this->lignesSeances()))
            .FichierWord::paragraphe('', ['apres' => 8]);

        $corps .= FichierWord::tableau(self::LARGEURS, [
            ['texte' => 'N°'], ['texte' => 'Nom et prénom'], ['texte' => 'Montant'], ['texte' => 'Émargement'],
        ], [
            ...$lignes->map(fn (array $ligne, int $rang): array => [
                ['texte' => (string) ($rang + 1), 'alignement' => 'center'],
                ['texte' => $ligne['nom']],
                ['texte' => self::montantEcrit($ligne['montant']), 'alignement' => 'right'],
                ['texte' => ''],
            ])->all(),
            [
                ['texte' => 'Total', 'gras' => true, 'alignement' => 'right', 'colonnes' => 2],
                ['texte' => self::montantEcrit((int) $lignes->sum('montant')), 'gras' => true, 'alignement' => 'right'],
                ['texte' => ''],
            ],
        ], hauteur: 1.0);

        /* « Fait à » dans le retrait suspendu, comme les fiches d'évaluation */
        $corps .= FichierWord::paragraphe(FichierWord::morceau('Fait à').FichierWord::tabulation().FichierWord::morceau(ReglagesActes::texte('ville').', le '.GabaritActe::dateLongue(now())),
            ['avant' => 18, 'apres' => 6, 'retrait' => FichesResultat::RETRAIT_SIGNATURE, 'suspendu' => FichesResultat::FAIT_A, 'solidaire' => true])
            .FichierWord::paragraphe(FichierWord::morceau(ReglagesActes::texte('signataire_fonction'), ['gras' => true]), ['retrait' => FichesResultat::RETRAIT_SIGNATURE]);

        [$entete, $images] = FichesResultat::enteteWord();

        return FichierWord::ecrire([['corps' => $corps, ...FichesResultat::piedWord(null)]], $entete, $images, $this->titre);
    }

    public function nomFichier(): string
    {
        $premiere = $this->seances->sortBy('date')->first();

        return Str::slug($this->titre).($premiere ? '-'.$premiere->date->toDateString() : '').'.docx';
    }
}
