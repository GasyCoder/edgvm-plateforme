<?php

namespace App\Support;

use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\Reglage;
use App\Models\TypeFrais;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Fiche d'inscription en doctorat (deux pages), en PDF ou en Word, remplie avec le dossier du doctorant : ce que la plateforme ne connaît
 * pas reste en pointillés, à compléter à la main. En première année, la fiche est toujours vierge (demandé par l'utilisateur) : le
 * nouveau doctorant la remplit lui-même. Une seule fiche pour tous les niveaux, d'après les deux modèles de l'École ; les pièces
 * à fournir suivent le niveau. Rien n'est enregistré.
 */
class FicheInscription
{
    /** Fiches par PDF : au-delà, la mémoire de l'hébergement (512 Mo) ne suffit plus. */
    public const LOT_MAX = 80;

    public const NIVEAUX = ['D1' => 'première année', 'D2' => 'deuxième année', 'D3' => 'troisième année'];

    /** Pièces à fournir du modèle de l'École, une par ligne ; modifiables par l'administration */
    public const PIECES = [
        'premiere' => [
            "Fiche d'inscription remplie et signée",
            "Demande d'inscription adressée au directeur de l'École",
            'Charte du doctorat signée',
            'Résumé de la proposition de protocole de recherche',
            'CV avec photo',
            'Photocopie certifiée des diplômes (Baccalauréat, Licence, Master ou DEA), légalisée depuis moins de 3 mois',
            'Photocopie légalisée de la CIN',
            "2 photos d'identité récentes",
            "1 bulletin ou extrait d'acte de naissance",
            '1 certificat de résidence',
            'Formulaire de proposition du comité de suivi de thèse',
            'Justificatif du financement de la thèse, selon la situation déclarée',
            'Chronogramme des travaux et des publications visées, proposé par le directeur de thèse',
            "Lettre d'engagement du directeur de thèse",
            "Lettre d'engagement du doctorant à finir la thèse en 3 ans",
            "Bordereau de versement du droit d'inscription",
        ],
        'reinscription' => [
            "Fiche d'inscription remplie et signée",
            'Charte du doctorat signée',
            'Formulaire de rapport du comité de suivi de thèse',
            "Rapport d'état d'avancement corrigé après les remarques du comité scientifique (10 pages au plus)",
            'Bordereau de versement du droit de réinscription',
        ],
        /* En plus de la réinscription, pour une dérogation seulement */
        'derogation' => [
            "Demande de dérogation adressée à Madame la Directrice de l'EDGVM, validée et signée par le directeur de thèse",
        ],
    ];

    /** Au-delà, le texte de la première page passe dans une présentation plus serrée, pour rester sur deux pages */
    private const SUJET_LONG = 190;

    /** De même pour une longue liste de pièces, sur la deuxième page */
    private const PIECES_LONGUES = 1100;

    private function __construct(
        private readonly NiveauDoctorat $niveau,
        private readonly ?AnneeUniversitaire $annee,
        private readonly ?Doctorant $doctorant = null,
        private readonly ?Inscription $inscription = null,
        private readonly bool $derogation = false,
    ) {}

    /**
     * La fiche d'un doctorant : celle de sa seule inscription en cours ou à venir dont le résultat est annoncé. Null sinon
     * (candidat, dossier clos, évaluation pas encore annoncée, pas réinscrit).
     */
    public static function de(Doctorant $doctorant): ?self
    {
        $inscription = self::inscriptionDe($doctorant);

        return $inscription ? new self($inscription->niveau, $inscription->anneeUniversitaire, $doctorant, $inscription, $inscription->est_derogation) : null;
    }

    /** @param  string  $niveau  « D1 », « D2 », « D3 » ou « derogation » */
    public static function vierge(string $niveau): self
    {
        return new self(NiveauDoctorat::tryFrom($niveau) ?? NiveauDoctorat::D3, AnneeUniversitaire::courante(), derogation: $niveau === 'derogation');
    }

    /** Sans le dossier : fiche vierge demandée par l'École, ou nouveau doctorant de première année */
    public function estVierge(): bool
    {
        return $this->doctorant === null || $this->niveau === NiveauDoctorat::D1;
    }

    public static function inscriptionDe(Doctorant $doctorant): ?Inscription
    {
        $inscription = $doctorant->loadMissing('derniereInscription.anneeUniversitaire')->derniereInscription;
        $courante = AnneeUniversitaire::courante();

        return $doctorant->statut === StatutDoctorant::Actif && $inscription !== null && $courante !== null
            && $inscription->anneeUniversitaire->debut->gte($courante->debut) ? $inscription : null;
    }

    /** Fiche proposée aux doctorants dans leur menu « Documents » (réglage de l'administration) */
    public static function proposee(): bool
    {
        return Reglage::valeur('fiche_inscription.visible', '1') === '1';
    }

    /**
     * @param  'premiere'|'reinscription'|'derogation'  $type
     * @return list<string>
     */
    public static function pieces(string $type): array
    {
        $saisies = self::lignes((string) Reglage::valeur("fiche_inscription.pieces_{$type}"));

        return $saisies === [] ? self::PIECES[$type] : $saisies;
    }

    /** @return list<string> */
    public static function lignes(string $texte): array
    {
        return collect(preg_split('/\R/u', $texte) ?: [])->map(fn (string $ligne): string => Str::squish($ligne))->filter()->values()->all();
    }

    public function niveau(): NiveauDoctorat
    {
        return $this->niveau;
    }

    /** « Deuxième année (D2) » ; une dérogation est une inscription en troisième année, avec sa mention. */
    public function niveauLibelle(): string
    {
        return Str::ucfirst(self::NIVEAUX[$this->niveau->value])." ({$this->niveau->value})".($this->derogation ? ', avec dérogation' : '');
    }

    public function anneeLibelle(): string
    {
        return (string) $this->annee?->libelle;
    }

    /**
     * Les pièces d'un nouveau doctorant ne sont demandées qu'en D1 ; une dérogation a les siennes en plus de la réinscription.
     *
     * @return list<string>
     */
    public function piecesAFournir(): array
    {
        return $this->niveau === NiveauDoctorat::D1 ? self::pieces('premiere') : [...self::pieces('reinscription'), ...($this->derogation ? self::pieces('derogation') : [])];
    }

    /**
     * Ce que la plateforme ne connaît pas, à compléter à la main.
     *
     * @return list<string>
     */
    public function manques(): array
    {
        if ($this->estVierge()) {
            return [];
        }
        $v = $this->valeurs();

        return collect([
            'Date de naissance' => $v['ne_le'], 'Lieu de naissance' => $v['ne_a'], 'Nationalité' => $v['nationalite'], 'Adresse' => $v['adresse'],
            'Téléphone' => $v['telephone'], 'E-mail' => $v['email'], "Diplôme d'accès" => $v['diplome'], "Établissement d'obtention" => $v['universite_diplome'],
            'Sujet de thèse' => $v['sujet'], "Équipe d'accueil" => $v['equipe'], 'Directeur de thèse' => $v['directeur'],
        ])->filter(fn (string $valeur): bool => $valeur === '')->keys()->all();
    }

    public function nomFichier(string $format = 'pdf'): string
    {
        return 'fiche-inscription-'.($this->derogation ? 'derogation' : Str::lower($this->niveau->value)).'-'.($this->estVierge() ? 'vierge' : Str::slug($this->doctorant->nomComplet())).'.'.$format;
    }

    /**
     * Adresse du QR code : jour d'impression, inscription (0 pour une fiche vierge) et niveau, signés.
     */
    public function adresseVerification(): string
    {
        $contenu = now()->format('Ymd').'-'.($this->estVierge() ? 0 : $this->inscription->id).'-'.$this->niveau->value;

        return rtrim((string) config('app.url'), '/').'/verifier/inscription/'.$contenu.'-'.self::signature($contenu);
    }

    /**
     * Ce que dit le QR code d'une fiche, ou null si elle n'a pas été produite par la plateforme.
     *
     * @return ?array{niveau: string, etablie_le: Carbon, vierge: bool, inscription: ?Inscription}
     */
    public static function verifier(string $code): ?array
    {
        if (! preg_match('/^((\d{8})-(\d{1,12})-(D[1-3]))-([0-9a-f]{16})$/D', $code, $m) || ! hash_equals(self::signature($m[1]), $m[5])) {
            return null;
        }

        return [
            'niveau' => Str::ucfirst(self::NIVEAUX[$m[4]]),
            'etablie_le' => Carbon::createFromFormat('!Ymd', $m[2]),
            'vierge' => (int) $m[3] === 0,
            'inscription' => Inscription::query()->annoncees()->with(['doctorant', 'anneeUniversitaire'])
                ->where('statut', '!=', StatutInscription::Annulee->value)->find((int) $m[3]),
        ];
    }

    /**
     * @param  Collection<int, self>  $fiches
     */
    public static function html(Collection $fiches): string
    {
        return view('inscriptions.fiche', [
            ...self::contenu($fiches),
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
        ])->render();
    }

    /**
     * Ce qu'impriment le PDF et le document Word.
     *
     * @param  Collection<int, self>  $fiches
     * @return array{fiches: Collection<int, array<string, mixed>>, sigles: Collection<int, string>, compte: ?array<string, string>, date_limite: ?Carbon}
     */
    private static function contenu(Collection $fiches): array
    {
        $tarif = TypeFrais::query()->where('code', TypeFrais::DROITS_INSCRIPTION)->first();
        $membres = MembreEquipe::query()->orderBy('id')->get();

        return [
            'fiches' => $fiches->map(fn (self $fiche): array => [
                'v' => $valeurs = $fiche->valeurs($membres),
                'premiere' => $fiche->niveau === NiveauDoctorat::D1,
                'derogation' => $fiche->derogation,
                'titre_niveau' => Str::ucfirst(self::NIVEAUX[$fiche->niveau->value]).' ('.$fiche->niveau->value.')',
                'annee' => $fiche->anneeLibelle(),
                'serre' => mb_strlen($valeurs['sujet']) > self::SUJET_LONG,
                'pieces' => $pieces = $fiche->piecesAFournir(),
                'charge' => mb_strlen(implode('', $pieces)) > self::PIECES_LONGUES,
                'droits' => $fiche->droits($tarif),
                'adresse' => $adresse = $fiche->adresseVerification(),
                'qr' => CodeQr::image($adresse),
            ]),
            'sigles' => EquipeAccueil::query()->ordonnees()->pluck('sigle'),
            'compte' => CompteVersement::donnees(),
            'date_limite' => self::dateLimite(),
        ];
    }

    /**
     * Document Word à remplir à l'écran ou à imprimer, écrit dans un fichier temporaire dont il renvoie le chemin.
     *
     * @param  Collection<int, self>  $fiches
     */
    public static function word(Collection $fiches): string
    {
        return FicheInscriptionWord::ecrire(...self::contenu($fiches));
    }

    /**
     * @param  Collection<int, self>  $fiches
     */
    public static function pdf(Collection $fiches): string
    {
        @set_time_limit(300);

        return Pdf::loadHTML(self::html($fiches))
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica'])
            ->output();
    }

    public static function dateLimite(): ?Carbon
    {
        $date = ReglagesApplication::texte('inscription.date_limite');

        return $date === '' ? null : Carbon::parse($date);
    }

    /**
     * Droits à verser : comme dans « Mes paiements », le tarif du doctorant selon son pays et son niveau (même sur la fiche vierge d'un nouveau). Une fiche sans doctorant donne les deux tarifs.
     *
     * @return array<string, int> libellé (vide s'il n'y en a qu'un) => montant en ariary
     */
    private function droits(?TypeFrais $tarif): array
    {
        if ($tarif === null) {
            return [];
        }

        $national = $tarif->montantNational($this->derogation ? 'derogation' : $this->niveau->value);

        return array_filter(match (true) {
            $this->doctorant === null && $tarif->montant_etrangers !== null => ['doctorants nationaux' => $national, 'doctorants étrangers' => $tarif->montant_etrangers],
            $this->doctorant !== null && $tarif->estTarifEtranger($this->doctorant) => ['doctorant étranger' => $tarif->montant_etrangers],
            default => ['' => $national],
        });
    }

    /**
     * Valeurs imprimées ; une chaîne vide laisse la place d'écrire.
     *
     * @param  Collection<int, MembreEquipe>|null  $membres
     * @return array<string, mixed>
     */
    private function valeurs(?Collection $membres = null): array
    {
        $d = $this->estVierge() ? null : $this->doctorant->loadMissing(['user', 'equipeAccueil']);
        $email = (string) $d?->user?->email;

        return [
            'nom' => (string) $d?->nomComplet(),
            'matricule' => (string) $d?->matricule,
            'ne_le' => (string) $d?->date_naissance?->format('d/m/Y'),
            'ne_a' => (string) $d?->lieu_naissance,
            'nationalite' => (string) $d?->nationalite,
            'adresse' => Str::squish((string) $d?->adresse),
            'telephone' => $d?->user?->telephone ? Telephone::lisible($d->user->telephone) : '',
            /* Une adresse provisoire (« ...@adresse-a-completer.invalid ») ne s'imprime pas */
            'email' => str_ends_with($email, '.invalid') ? '' : $email,
            'diplome' => (string) $d?->diplome,
            'universite_diplome' => (string) $d?->universite_diplome,
            'est_master' => (bool) preg_match('/\bmaster\b/i', (string) $d?->diplome),
            'sujet' => Str::squish((string) $d?->sujet_these),
            'equipe' => $d?->equipeAccueil ? $d->equipeAccueil->sigle.', '.$d->equipeAccueil->nom : '',
            'est_boursier' => (bool) $d?->est_boursier,
            'directeur' => Str::squish((string) $d?->directeur_these),
            'encadrement' => $membres === null ? [] : [
                'Directeur de thèse' => self::encadrant($d?->directeur_these, $membres),
                'Co-directeur' => self::encadrant($d?->co_directeur, $membres),
                'Co-encadrant' => self::encadrant($d?->co_encadrant, $membres),
            ],
        ];
    }

    /**
     * Un encadrant du dossier, avec sa fiche « Membres d'équipe » si elle existe. « Docteur » est un diplôme, pas l'un des grades
     * demandés (maître de conférences, chargé de recherche...) : la place reste libre.
     *
     * @param  Collection<int, MembreEquipe>  $membres
     * @return array{nom: string, grade: string, telephone: string, email: string, etablissement: string}
     */
    private static function encadrant(?string $saisi, Collection $membres): array
    {
        $saisi = Str::squish((string) $saisi);
        $membre = $saisi === '' ? null : DirecteurThese::trouver($saisi, $membres);
        $decoupe = DirecteurThese::decouper($saisi);
        $grade = (string) ($membre?->titre ?: $decoupe['titre']);

        return [
            'nom' => $membre->nom ?? $decoupe['nom'],
            'grade' => Str::startsWith(Str::lower(Str::ascii($grade)), 'prof') ? $grade : '',
            'telephone' => $membre?->telephone ? Telephone::lisible($membre->telephone) : '',
            'email' => (string) $membre?->email,
            'etablissement' => (string) $membre?->etablissement,
        ];
    }

    private static function signature(string $contenu): string
    {
        return substr(hash_hmac('sha256', (string) json_encode(['inscription', $contenu]), (string) config('app.key')), 0, 16);
    }
}
