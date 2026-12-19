<?php

namespace App\Support;

use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Enums\TypeFormulaireComite;
use App\Enums\TypeInscription;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\Reglage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Formulaires du comité de suivi de thèse, d'après les deux modèles Word de l'École (mêmes textes, même ordre, même nombre de pages) :
 * « Composition du comité » (deux pages, première année) et « Rapport du comité de thèse » (quatre pages, un par rendez-vous). Le dossier
 * remplit l'en-tête, l'encadrement et les personnalités extérieures ; l'avis, les critères, les remarques et les signatures s'écrivent à la main. En PDF ou en Word. Rien n'est enregistré.
 */
class FormulaireComite
{
    /** Formulaires par PDF : quatre pages chacun, dans la mémoire de l'hébergement */
    public const LOT_MAX = 50;

    /** Relations lues pour remplir un formulaire */
    public const RELATIONS = ['user', 'equipeAccueil', 'inscriptionCourante.anneeUniversitaire', 'derniereInscription.anneeUniversitaire', 'inscriptions.anneeUniversitaire', 'comiteSuivi.equipeAccueil'];

    public const CRITERES = [
        'Connaissance du sujet', 'Connaissances scientifiques générales', 'Curiosité scientifique et motivation', 'Capacité à formuler des hypothèses',
        'Progression du projet', 'Cohérence du projet', "Présentations orales (posters, communications orales, maîtrise de l'anglais)",
        'Présentations écrites (publications)', 'Capacité de synthèse', 'Formations complémentaires suivies', "Intégration dans l'équipe",
    ];

    private function __construct(
        private readonly TypeFormulaireComite $type,
        private readonly ?Doctorant $doctorant = null,
        private readonly ?Inscription $inscription = null,
    ) {}

    /** Le formulaire attendu d'un doctorant actif, d'après sa dernière inscription annoncée ; null sans inscription connue. */
    public static function de(Doctorant $doctorant): ?self
    {
        $inscription = $doctorant->statut === StatutDoctorant::Actif ? $doctorant->inscriptionConnue() : null;

        return $inscription === null ? null : new self(TypeFormulaireComite::pour($inscription, $doctorant->parcoursActuel() === 'nouveau'), $doctorant, $inscription);
    }

    public static function vierge(TypeFormulaireComite $type): self
    {
        return new self($type);
    }

    /** Proposé aux doctorants dans leur menu « Documents » (réglage de l'administration, éteint au départ) */
    public static function propose(): bool
    {
        return Reglage::valeur('comite_suivi.visible', '0') === '1';
    }

    /**
     * Doctorants actifs dont c'est le formulaire (tous, sans type) : la même règle que `de()`.
     *
     * @param  Builder<Doctorant>  $requete
     */
    public static function filtrer(Builder $requete, ?TypeFormulaireComite $type): void
    {
        $requete->where('doctorants.statut', StatutDoctorant::Actif->value)->where(function (Builder $q) use ($type): void {
            foreach ($type ? [$type] : TypeFormulaireComite::cases() as $cas) {
                foreach ($cas->niveaux() as $parcours => $niveaux) {
                    foreach ($niveaux as $niveau) {
                        $q->orWhere(fn (Builder $un) => $un->parcours($parcours)->niveauCourant($niveau));
                    }
                }
            }
        });
    }

    public function type(): TypeFormulaireComite
    {
        return $this->type;
    }

    /**
     * Ce que le dossier ne donne pas, à écrire à la main en plus des avis et des signatures.
     *
     * @return list<string>
     */
    public function manques(): array
    {
        $v = $this->valeurs();

        return $this->doctorant === null ? [] : collect([
            'Directeur de thèse' => $v['directeur'],
            ...($this->type->estRapport() ? [] : ['Sujet de thèse' => $v['sujet'], 'Date de première inscription' => $v['premiere_inscription']]),
            ...match (count($this->personnalites())) {
                0 => ['Personnalités extérieures' => ''],
                1 => ['Deuxième personnalité extérieure' => ''],
                default => [],
            },
        ])->filter(fn (string $valeur): bool => $valeur === '')->keys()->all();
    }

    public function nomFichier(string $format = 'pdf'): string
    {
        return Str::slug($this->type->document()).($this->type->estRapport() ? '-'.$this->type->value : '').'-'.($this->doctorant ? Str::slug($this->doctorant->nomComplet()) : 'vierge').'.'.$format;
    }

    /** Adresse du QR code : jour d'impression, inscription (0 pour un formulaire vierge) et formulaire, signés. */
    public function adresseVerification(): string
    {
        $contenu = now()->format('Ymd').'-'.($this->inscription->id ?? 0).'-'.$this->type->value;

        return rtrim((string) config('app.url'), '/').'/verifier/comite/'.$contenu.'-'.self::signature($contenu);
    }

    /**
     * Ce que dit le QR code, ou null si le formulaire n'a pas été produit par la plateforme.
     *
     * @return ?array{type: TypeFormulaireComite, etabli_le: Carbon, vierge: bool, inscription: ?Inscription}
     */
    public static function verifier(string $code): ?array
    {
        if (! preg_match('/^((\d{8})-(\d{1,12})-(proposition|rdv[1-3]))-([0-9a-f]{16})$/D', $code, $m) || ! hash_equals(self::signature($m[1]), $m[5])) {
            return null;
        }

        return [
            'type' => TypeFormulaireComite::from($m[4]),
            'etabli_le' => Carbon::createFromFormat('!Ymd', $m[2]),
            'vierge' => (int) $m[3] === 0,
            'inscription' => Inscription::query()->annoncees()->with('doctorant')->where('statut', '!=', StatutInscription::Annulee->value)->find((int) $m[3]),
        ];
    }

    /**
     * @param  Collection<int, self>  $formulaires
     */
    public static function html(Collection $formulaires): string
    {
        return view('comite.formulaire', [
            ...self::contenu($formulaires),
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
        ])->render();
    }

    /**
     * Document Word à remplir à l'écran ou à imprimer, écrit dans un fichier temporaire dont il renvoie le chemin.
     *
     * @param  Collection<int, self>  $formulaires
     */
    public static function word(Collection $formulaires): string
    {
        return FormulaireComiteWord::ecrire(...self::contenu($formulaires));
    }

    /**
     * Ce qu'impriment le PDF et le document Word.
     *
     * @param  Collection<int, self>  $formulaires
     * @return array{formulaires: Collection<int, array<string, mixed>>, rendez_vous: list<TypeFormulaireComite>, criteres: list<string>, president: array{nom: string, titre: string}}
     */
    private static function contenu(Collection $formulaires): array
    {
        $membres = MembreEquipe::query()->orderBy('id')->get();

        return [
            'formulaires' => $formulaires->map(fn (self $formulaire): array => [
                'type' => $formulaire->type,
                'v' => $formulaire->valeurs($membres),
                'personnalites' => $formulaire->personnalites(),
                'adresse' => $adresse = $formulaire->adresseVerification(),
                'qr' => CodeQr::image($adresse),
            ]),
            'rendez_vous' => array_values(array_filter(TypeFormulaireComite::cases(), fn (TypeFormulaireComite $type): bool => $type->estRapport())),
            'criteres' => self::CRITERES,
            'president' => ['nom' => ReglagesActes::texte('signataire_nom'), 'titre' => ReglagesActes::texte('signataire_titre')],
        ];
    }

    /**
     * @param  Collection<int, self>  $formulaires
     */
    public static function pdf(Collection $formulaires): string
    {
        @set_time_limit(300);

        return Pdf::loadHTML(self::html($formulaires))
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica'])
            ->output();
    }

    /**
     * Valeurs imprimées ; une chaîne vide laisse la place d'écrire. Un encadrant s'écrit comme dans « Membres d'équipe » si `$membres` est donné.
     *
     * @param  Collection<int, MembreEquipe>|null  $membres
     * @return array<string, string>
     */
    private function valeurs(?Collection $membres = null): array
    {
        $d = $this->doctorant;
        $encadrant = fn (?string $saisi): string => $membres === null ? Str::squish((string) $saisi) : (string) DirecteurThese::nomOfficiel($saisi, $membres);
        $premiere = $d?->loadMissing('inscriptions')->inscriptions->first(fn (Inscription $i): bool => $i->type === TypeInscription::Premiere && $i->statut !== StatutInscription::Annulee);

        return [
            'nom' => (string) $d?->nomComplet(),
            'matricule' => (string) $d?->matricule,
            'premiere_inscription' => (string) $premiere?->date_inscription?->format('d/m/Y'),
            'sujet' => Str::squish((string) $d?->sujet_these),
            'directeur' => $encadrant($d?->directeur_these),
            'co_directeur' => $encadrant($d?->co_directeur),
            'co_encadrant' => $encadrant($d?->co_encadrant),
        ];
    }

    /**
     * Personnalités extérieures enregistrées dans le dossier, dans l'ordre ; une valeur vide laisse la place d'écrire.
     *
     * @return list<array{nom_avec_titre: string, nom: string, grade: string, etablissement: string, adresse: string, contact: string}>
     */
    private function personnalites(): array
    {
        return $this->doctorant === null ? [] : $this->doctorant->loadMissing('comiteSuivi')->comiteSuivi->map(fn (MembreEquipe $membre): array => [
            'nom_avec_titre' => $membre->nomAvecTitre(),
            'nom' => $membre->nom,
            'grade' => (string) $membre->titre,
            'etablissement' => (string) $membre->etablissement,
            'adresse' => (string) $membre->adresse,
            'contact' => implode(', ', array_filter([Telephone::lisible($membre->telephone), $membre->email])),
        ])->values()->all();
    }

    private static function signature(string $contenu): string
    {
        return substr(hash_hmac('sha256', (string) json_encode(['comite', $contenu]), (string) config('app.key')), 0, 16);
    }
}
