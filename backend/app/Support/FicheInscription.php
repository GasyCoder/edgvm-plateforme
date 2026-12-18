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
 * Fiche d'inscription en doctorat (deux pages), remplie avec le dossier du doctorant : ce que la plateforme ne connaît pas reste
 * en pointillés, à compléter à la main. Une seule fiche pour tous les niveaux, d'après les deux modèles de l'École ; les pièces
 * à fournir suivent le niveau. Sans doctorant, la fiche est vierge (administration seulement). Rien n'est enregistré.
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
            'Résumé du projet de recherche',
            'CV avec photo',
            'Photocopie légalisée des diplômes (Baccalauréat, Licence, Master ou DEA)',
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
            'Bordereau de versement du droit de réinscription',
        ],
    ];

    /** Droits des doctorants étrangers (modèle de l'École) ; ceux des nationaux suivent le tarif « Droits d'inscription » */
    private const DROITS_ETRANGERS = 1_400_000;

    /** Au-delà, le texte de la première page passe dans une présentation plus serrée, pour rester sur deux pages */
    private const SUJET_LONG = 190;

    /** De même pour une longue liste de pièces, sur la deuxième page */
    private const PIECES_LONGUES = 1100;

    private function __construct(
        private readonly NiveauDoctorat $niveau,
        private readonly ?AnneeUniversitaire $annee,
        private readonly ?Doctorant $doctorant = null,
        private readonly ?Inscription $inscription = null,
    ) {}

    /**
     * La fiche d'un doctorant : celle de sa seule inscription en cours ou à venir dont le résultat est annoncé. Null sinon
     * (candidat, dossier clos, évaluation pas encore annoncée, pas réinscrit).
     */
    public static function de(Doctorant $doctorant): ?self
    {
        $inscription = self::inscriptionDe($doctorant);

        return $inscription ? new self($inscription->niveau, $inscription->anneeUniversitaire, $doctorant, $inscription) : null;
    }

    public static function vierge(NiveauDoctorat $niveau): self
    {
        return new self($niveau, AnneeUniversitaire::courante());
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
     * @param  'premiere'|'reinscription'  $type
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

    public static function droitsEtrangers(): int
    {
        return (int) Reglage::valeur('fiche_inscription.droits_etrangers', (string) self::DROITS_ETRANGERS);
    }

    public function niveau(): NiveauDoctorat
    {
        return $this->niveau;
    }

    /** « Deuxième année (D2) » ; une dérogation est une inscription en troisième année, avec sa mention. */
    public function niveauLibelle(): string
    {
        return Str::ucfirst(self::NIVEAUX[$this->niveau->value])." ({$this->niveau->value})".($this->inscription?->est_derogation ? ', avec dérogation' : '');
    }

    public function anneeLibelle(): string
    {
        return (string) $this->annee?->libelle;
    }

    /** Les pièces d'un nouveau doctorant ne sont demandées qu'en D1 */
    public function piecesAFournir(): array
    {
        return self::pieces($this->niveau === NiveauDoctorat::D1 ? 'premiere' : 'reinscription');
    }

    /**
     * Ce que la plateforme ne connaît pas, à compléter à la main.
     *
     * @return list<string>
     */
    public function manques(): array
    {
        if ($this->doctorant === null) {
            return [];
        }
        $v = $this->valeurs();

        return collect([
            'Date de naissance' => $v['ne_le'], 'Lieu de naissance' => $v['ne_a'], 'Nationalité' => $v['nationalite'], 'Adresse' => $v['adresse'],
            'Téléphone' => $v['telephone'], 'E-mail' => $v['email'], "Diplôme d'accès" => $v['diplome'], "Établissement d'obtention" => $v['universite_diplome'],
            'Sujet de thèse' => $v['sujet'], "Équipe d'accueil" => $v['equipe'], 'Directeur de thèse' => $v['directeur'],
        ])->filter(fn (string $valeur): bool => $valeur === '')->keys()->all();
    }

    public function nomFichier(): string
    {
        return 'fiche-inscription-'.Str::lower($this->niveau->value).'-'.($this->doctorant ? Str::slug($this->doctorant->nomComplet()) : 'vierge').'.pdf';
    }

    /**
     * Adresse du QR code : jour d'impression, inscription (0 pour une fiche vierge) et niveau, signés.
     */
    public function adresseVerification(): string
    {
        $contenu = now()->format('Ymd').'-'.($this->inscription->id ?? 0).'-'.$this->niveau->value;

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
        $etrangers = self::droitsEtrangers();
        $membres = MembreEquipe::query()->orderBy('id')->get();

        return view('inscriptions.fiche', [
            'fiches' => $fiches->map(fn (self $fiche): array => [
                'v' => $valeurs = $fiche->valeurs($membres),
                'vierge' => $fiche->doctorant === null,
                'premiere' => $fiche->niveau === NiveauDoctorat::D1,
                'derogation' => (bool) $fiche->inscription?->est_derogation,
                'titre_niveau' => Str::ucfirst(self::NIVEAUX[$fiche->niveau->value]).' ('.$fiche->niveau->value.')',
                'annee' => $fiche->anneeLibelle(),
                'serre' => mb_strlen($valeurs['sujet']) > self::SUJET_LONG,
                'pieces' => $pieces = $fiche->piecesAFournir(),
                'charge' => mb_strlen(implode('', $pieces)) > self::PIECES_LONGUES,
                'droits' => $fiche->droits($etrangers),
                'qr' => CodeQr::image($fiche->adresseVerification()),
            ]),
            'sigles' => EquipeAccueil::query()->ordonnees()->pluck('sigle'),
            'compte' => CompteVersement::donnees(),
            'date_limite' => self::dateLimite(),
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
        ])->render();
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
     * Droits à verser : le tarif du niveau pour un national, celui des étrangers sinon, les deux si la nationalité n'est pas connue.
     *
     * @return array<string, int> libellé (vide s'il n'y en a qu'un) => montant en ariary
     */
    private function droits(int $etrangers): array
    {
        $tarif = TypeFrais::query()->where('code', 'droits-inscription')->first();
        $cle = $this->inscription?->est_derogation ? 'derogation' : $this->niveau->value;
        $nationaux = (int) ($tarif?->montants_niveaux[$cle] ?? $tarif?->montant ?? 0);
        $national = $this->estNational();

        return array_filter(match (true) {
            $national === null => ['doctorants nationaux' => $nationaux, 'doctorants étrangers' => $etrangers],
            $national => ['' => $nationaux],
            default => ['doctorants étrangers' => $etrangers],
        });
    }

    private function estNational(): ?bool
    {
        $nationalite = Str::lower(Str::ascii(trim((string) $this->doctorant?->nationalite)));

        return $nationalite === '' ? null : Str::startsWith($nationalite, ['malagas', 'malgach', 'madagas']);
    }

    /**
     * Valeurs imprimées ; une chaîne vide laisse la place d'écrire.
     *
     * @param  Collection<int, MembreEquipe>|null  $membres
     * @return array<string, mixed>
     */
    private function valeurs(?Collection $membres = null): array
    {
        $d = $this->doctorant?->loadMissing(['user', 'equipeAccueil']);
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
