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

/**
 * État de paiement des indemnités de séance (demandé par l'utilisateur) : les modérateurs, ou le jury d'une soutenance, des séances choisies,
 * une ligne par personne (N°, nom du bénéficiaire, PU en ariary, montant, CIN et émargement), en Word modifiable. Le montant est le prix unitaire
 * multiplié par le nombre de jours où la personne intervient parmi ces séances (modifiable). Rien n'est enregistré.
 */
class IndemnitesSeance
{
    /** Titre (objet) proposé, suivi de la période des séances sur la ligne suivante */
    public const TITRE = "ETAT DE PAIEMENT DE DEPENSE D'INDEMNITE DES ENSEIGNANTS ET DES PAT DURANT LA JOURNEE PORTE OUVERTE DE L'EDGVM";

    /** Montant proposé par personne, en ariary */
    public const MONTANT = 100_000;

    public const MONTANT_MAX = 10_000_000;

    public const TITRE_MAX = 250;

    public const PERIODE_MAX = 120;

    public const JOURS_MAX = 31;

    public const SEANCES_MAX = 20;

    /** Séances proposées sur la page, les plus récentes d'abord */
    public const PROPOSEES = 60;

    /** Largeurs des colonnes du Word (cm) : N°, nom du bénéficiaire, PU, montant, CIN et émargement */
    private const LARGEURS = [1.0, 6.1, 2.6, 2.8, 4.1];

    /**
     * @param  Collection<int, Seance>  $seances
     * @param  array<int, int>  $montants  prix unitaire d'une personne (id du membre), à la place du montant commun
     * @param  array<int, int>  $retires  personnes à ne pas mettre sur l'état
     * @param  array<int, int>  $jours  nombre de jours d'une personne, à la place de celui des séances
     * @param  ?string  $periode  ligne sous le titre, à la place de celle tirée des dates des séances
     */
    public function __construct(
        public string $titre,
        public Collection $seances,
        public int $montant = self::MONTANT,
        public array $montants = [],
        public array $retires = [],
        public array $jours = [],
        public ?string $periode = null,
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
     * Modérateurs et jury des séances, une fois chacun, par ordre alphabétique, avec leurs rôles, leur nombre de passages
     * et le nombre de jours où ils interviennent.
     *
     * @param  array<int, int>  $seances
     * @return Collection<int, array{id: int, nom: string, titre: ?string, roles: array<int, string>, passages: int, jours: int}>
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
                'jours' => max(1, $membre->passages->map(fn ($passage): string => $passage->debut->toDateString())->unique()->count()),
            ]);
    }

    /**
     * Lignes de l'état : personnes gardées, avec leur prix unitaire, leurs jours et leur montant.
     *
     * @return Collection<int, array{nom: string, pu: int, jours: int, montant: int}>
     */
    public function lignes(): Collection
    {
        return self::personnes($this->seances->pluck('id')->all())
            ->reject(fn (array $personne): bool => in_array($personne['id'], $this->retires, true))
            ->map(function (array $personne): array {
                $pu = $this->montants[$personne['id']] ?? $this->montant;
                $jours = $this->jours[$personne['id']] ?? $personne['jours'];

                return ['nom' => $personne['nom'], 'pu' => $pu, 'jours' => $jours, 'montant' => $pu * $jours];
            })
            ->values();
    }

    public static function nombreEcrit(int $montant): string
    {
        return number_format($montant, 0, ',', "\u{00A0}");
    }

    public static function montantEcrit(int $montant): string
    {
        return self::nombreEcrit($montant)."\u{00A0}Ar";
    }

    /**
     * « trois millions d'Ariary », « un million six cent mille Ariary » ; null sans l'extension intl.
     */
    public static function sommeEnLettres(int $montant): ?string
    {
        if (! class_exists(\NumberFormatter::class)) {
            return null;
        }
        $mots = (string) (new \NumberFormatter('fr', \NumberFormatter::SPELLOUT))->format($montant);
        if ($mots === '') {
            return null;
        }

        return $mots.(preg_match('/(millions?|milliards?)$/u', $mots) === 1 ? " d'Ariary" : ' Ariary');
    }

    /**
     * Ligne sous le titre : celle saisie, sinon les dates des séances (« DU 16 AU 17 DÉCEMBRE 2026 », « LE 16 DÉCEMBRE 2026 »).
     */
    public function periode(): string
    {
        return $this->periode ?? self::periodeDes($this->seances);
    }

    /**
     * @param  Collection<int, Seance>  $seances
     */
    public static function periodeDes(Collection $seances): string
    {
        $dates = $seances->map(fn (Seance $seance) => $seance->date->copy()->locale('fr'))->sortBy(fn ($date) => $date->toDateString())->values();
        if ($dates->isEmpty()) {
            return '';
        }
        $debut = $dates->first();
        $fin = $dates->last();
        $jour = fn ($date): string => $date->day === 1 ? '1ER' : (string) $date->day;

        return mb_strtoupper(match (true) {
            $debut->isSameDay($fin) => 'le '.$jour($debut).' '.$debut->translatedFormat('F Y'),
            $debut->isSameMonth($fin) => 'du '.$jour($debut).' au '.$jour($fin).' '.$fin->translatedFormat('F Y'),
            $debut->isSameYear($fin) => 'du '.$jour($debut).' '.$debut->translatedFormat('F').' au '.$jour($fin).' '.$fin->translatedFormat('F Y'),
            default => 'du '.$jour($debut).' '.$debut->translatedFormat('F Y').' au '.$jour($fin).' '.$fin->translatedFormat('F Y'),
        });
    }

    /**
     * Document Word dans un fichier temporaire, dont le chemin est renvoyé.
     */
    public function word(): string
    {
        $lignes = $this->lignes();
        $periode = $this->periode();
        $corps = FichierWord::paragraphe(FichierWord::morceau(mb_strtoupper($this->titre), ['gras' => true, 'taille' => 13]), ['alignement' => 'center', 'avant' => 14, 'apres' => $periode === '' ? 12 : 2, 'interligne' => 1.1, 'marges' => 0.5])
            .($periode === '' ? '' : FichierWord::paragraphe(FichierWord::morceau($periode, ['gras' => true, 'taille' => 13]), ['alignement' => 'center', 'apres' => 12]));

        $corps .= FichierWord::tableau(self::LARGEURS, [
            ['texte' => 'N°'], ['texte' => 'Nom du bénéficiaire'], ['texte' => 'PU en Ariary'], ['texte' => 'Montant'], ['texte' => 'CIN + Émargement'],
        ], [
            ...$lignes->map(fn (array $ligne, int $rang): array => [
                ['texte' => (string) ($rang + 1), 'alignement' => 'center'],
                ['texte' => $ligne['nom']],
                ['texte' => self::nombreEcrit($ligne['pu']), 'alignement' => 'right'],
                ['texte' => self::montantEcrit($ligne['montant']), 'alignement' => 'right'],
                ['texte' => ''],
            ])->all(),
            [
                ['texte' => 'Total', 'gras' => true, 'alignement' => 'right', 'colonnes' => 3, 'solidaire' => true],
                ['texte' => self::montantEcrit((int) $lignes->sum('montant')), 'gras' => true, 'alignement' => 'right', 'solidaire' => true],
                ['texte' => '', 'solidaire' => true],
            ],
        ], hauteur: self::hauteurLigne($lignes->count()));

        /* Total en lettres, sur la même page que la signature */
        $total = (int) $lignes->sum('montant');
        $corps .= FichierWord::paragraphe(FichierWord::morceau("Arrêté le présent état à la somme de\u{00A0}: ")
            .FichierWord::morceau(mb_strtoupper(self::sommeEnLettres($total) ?? '').(self::sommeEnLettres($total) ? ' ' : '').'('.self::montantEcrit($total).')', ['gras' => true]).FichierWord::morceau('.'),
            ['avant' => 12, 'interligne' => 1.15, 'solidaire' => true]);

        /* « Fait à » dans le retrait suspendu, comme les fiches d'évaluation */
        $corps .= FichierWord::paragraphe(FichierWord::morceau('Fait à').FichierWord::tabulation().FichierWord::morceau(ReglagesActes::texte('ville').', le '.GabaritActe::dateLongue(now())),
            ['avant' => 18, 'apres' => 6, 'retrait' => FichesResultat::RETRAIT_SIGNATURE, 'suspendu' => FichesResultat::FAIT_A, 'solidaire' => true])
            .FichierWord::paragraphe(FichierWord::morceau(ReglagesActes::texte('signataire_fonction'), ['gras' => true]), ['retrait' => FichesResultat::RETRAIT_SIGNATURE]);

        [$entete, $images] = FichesResultat::enteteWord();

        return FichierWord::ecrire([['corps' => $corps, ...FichesResultat::piedWord(null)]], $entete, $images, $this->titre);
    }

    /**
     * Hauteur d'une ligne (cm) : de la place pour la CIN et la signature, resserrée pour que jusqu'à seize personnes
     * tiennent sur une page avec le total et la signature du directeur.
     */
    private static function hauteurLigne(int $personnes): float
    {
        return match (true) {
            $personnes <= 11 => 1.2,
            $personnes <= 16 => 0.95,
            default => 1.1,
        };
    }

    public function nomFichier(): string
    {
        $premiere = $this->seances->sortBy('date')->first();

        return 'etat-de-paiement-indemnites'.($premiere ? '-'.$premiere->date->toDateString() : '').'.docx';
    }
}
