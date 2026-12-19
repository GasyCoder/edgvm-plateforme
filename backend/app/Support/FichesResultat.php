<?php

namespace App\Support;

use App\Enums\DecisionCandidature;
use App\Enums\ModaliteAudition;
use App\Enums\NiveauDoctorat;
use App\Enums\RoleIntervenant;
use App\Enums\VersionFicheEvaluation;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Fiches d'évaluation remplies avec le résultat, une par page, en PDF ou en Word (Évaluations > Exporter), d'après les modèles de l'École :
 * « rapport de l'état d'avancement » pour un doctorant (tirée du PV), « candidature en doctorat » pour un candidat (tirée de la décision du jury).
 * Document de travail à signer à la main : ni numéro ni signature. Son QR code dit à qui et de quand est la fiche, et si l'évaluation a changé depuis.
 * La fiche officielle est l'acte délivré à l'envoi du résultat.
 */
class FichesResultat
{
    /** Bord gauche de « Mahajanga, le ... » et de « Le Directeur, » dans le Word (cm) */
    public const RETRAIT_SIGNATURE = 8.4;

    /** Place de « Fait à » avant ce bord (cm, Times 12) */
    public const FAIT_A = 1.15;

    /** Examinateurs nommés sur une fiche, au plus (cinq lignes sur le modèle d'acte) */
    public const EXAMINATEURS_MAX = 5;

    /** Fiches exportées d'un coup, au plus */
    public const MAX = 300;

    /** Titres des modèles de l'École, coupés comme eux : « ...DU RAPPORT DE / L'ÉTAT D'AVANCEMENT », « ...CANDIDATURE EN / DOCTORAT » */
    public const TITRE_DOCTORANT = "FICHE D'ÉVALUATION DU RAPPORT DE L'ÉTAT\u{00A0}D'AVANCEMENT";

    public const TITRE_CANDIDAT = "FICHE D'EVALUATION POUR CANDIDATURE EN DOCTORAT";

    /** Toujours sous le titre, pour un doctorant comme pour un candidat (demandé par l'utilisateur) */
    public const MENTION = '(Cette fiche sera jointe au dossier du Doctorant)';

    /** Valeur à compléter à la main */
    private const A_COMPLETER = '........................................';

    /** Au-delà de ce nombre de lignes estimé, la fiche est resserrée pour tenir sur une page avec sa signature */
    private const LIGNES_AEREES = 14;

    /** Au-delà, elle l'est encore plus : cinq examinateurs, co-directeur et co-encadrant, long titre et longues remarques */
    private const LIGNES_SERREES = 23;

    /** Caractères par ligne, pour estimer la place d'un texte long */
    private const PAR_LIGNE = 72;

    /**
     * @param  Collection<int, ProcesVerbal|Passage>  $sources  PV de doctorants ou passages de candidats
     */
    public static function pdf(Collection $sources): string
    {
        return Pdf::loadHTML(self::html($sources))
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Times-Roman'])
            ->output();
    }

    /**
     * @param  Collection<int, ProcesVerbal|Passage>  $sources
     */
    public static function html(Collection $sources): string
    {
        @set_time_limit(300);

        return view('evaluations.fiches-resultat', [
            'fiches' => array_map(fn (array $fiche): array => [...$fiche, 'qr' => CodeQr::image($fiche['adresse'])], self::fiches($sources)),
            'mention' => self::MENTION,
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
            ...self::signature(),
        ])->render();
    }

    /**
     * Document Word modifiable, dans un fichier temporaire dont le chemin est renvoyé.
     *
     * @param  Collection<int, ProcesVerbal|Passage>  $sources
     */
    public static function word(Collection $sources): string
    {
        $signature = self::signature();
        $sections = [];

        foreach (self::fiches($sources) as $fiche) {
            $apres = $fiche['serree'] ? 5 : 8;
            $corps = FichierWord::paragraphe(FichierWord::morceau($fiche['titre'], ['gras' => true, 'souligne' => true, 'taille' => 15]), [
                'alignement' => 'center', 'avant' => match (true) {
                    $fiche['tres_serree'] => 14, $fiche['serree'] => 28, default => 36
                }, 'apres' => $fiche['serree'] ? 4 : 8, 'interligne' => 1.1, 'marges' => 1.5,
            ]).FichierWord::paragraphe(FichierWord::morceau(self::MENTION), ['alignement' => 'center', 'apres' => $fiche['serree'] ? 8 : 12]);
            foreach ($fiche['lignes'] as $rang => $ligne) {
                /* Une liste à puces est serrée : l'espace vient après sa dernière puce */
                $listeContinue = $ligne['puce'] && ($fiche['lignes'][$rang + 1]['puce'] ?? false);
                $corps .= FichierWord::paragraphe(
                    FichierWord::morceau($ligne['libelle'].($ligne['valeur'] === null ? '' : $ligne['separateur']), ['gras' => $ligne['section']])
                    .($ligne['valeur'] === null ? '' : FichierWord::morceau($ligne['valeur'], ['gras' => $ligne['gras']]).($ligne['suite'] === '' ? '' : FichierWord::morceau($ligne['suite']))),
                    ['apres' => $listeContinue ? 0 : $apres, 'interligne' => $fiche['serree'] ? 1 : 1.15, 'solidaire' => $ligne['section'] || $listeContinue, 'puce' => $ligne['puce']],
                );
            }
            /* « Fait à » dans le retrait suspendu, puis une tabulation : la date et « Le Directeur, » partent du même bord */
            $corps .= FichierWord::paragraphe(FichierWord::morceau('Fait à').FichierWord::tabulation().FichierWord::morceau($signature['lieu_date']), ['avant' => 12, 'apres' => 6, 'retrait' => self::RETRAIT_SIGNATURE, 'suspendu' => self::FAIT_A, 'solidaire' => true])
                .FichierWord::paragraphe(FichierWord::morceau($signature['fonction'], ['gras' => true]), ['retrait' => self::RETRAIT_SIGNATURE]);
            $sections[] = ['corps' => $corps, ...self::piedWord($fiche['adresse'])];
        }

        [$entete, $images] = self::enteteWord();

        return FichierWord::ecrire($sections, $entete, $images, $sources->count() > 1 ? "Fiches d'évaluation" : "Fiche d'évaluation");
    }

    /**
     * Nom du fichier : celui de la personne pour une seule fiche, sinon le groupe et la date du jour.
     *
     * @param  Collection<int, ProcesVerbal|Passage>  $sources
     */
    public static function nomFichier(Collection $sources, string $groupe, string $format): string
    {
        return ($sources->count() === 1
            ? 'fiche-evaluation-'.Str::slug($sources->first()->doctorant->nomComplet())
            : "fiches-evaluation-{$groupe}-".now()->toDateString()).'.'.$format;
    }

    /**
     * Adresse de vérification de chaque fiche, dans le même ordre.
     *
     * @param  Collection<int, ProcesVerbal|Passage>  $sources
     * @return array<int, string>
     */
    public static function adresses(Collection $sources): array
    {
        return array_column(self::fiches($sources), 'adresse');
    }

    /**
     * Ce que dit le QR code d'une fiche, ou null si elle ne vient pas de la plateforme ou si son évaluation n'existe plus.
     *
     * @return ?array{titre: string, qualite: string, nom: string, date: CarbonInterface, etablie_le: Carbon, a_jour: bool}
     */
    public static function verifier(string $code): ?array
    {
        if (! preg_match('/^(([dc])(\d{1,18})-(\d{8})-([0-9a-f]{12}))-([0-9a-f]{16})$/D', $code, $m) || ! hash_equals(self::signer($m[1], 16), $m[6])) {
            return null;
        }

        $doctorant = $m[2] === 'd';
        $source = $doctorant
            ? ProcesVerbal::query()->with(['doctorant.equipeAccueil', 'passage.seance', 'passage.intervenants'])->find((int) $m[3])
            : Passage::query()->with(['doctorant.equipeAccueil', 'seance', 'intervenants'])->find((int) $m[3]);
        if ($source === null) {
            return null;
        }

        return [
            'titre' => "Fiche d'évaluation ".($doctorant ? "du rapport de l'état d'avancement" : 'pour candidature en doctorat'),
            'qualite' => $doctorant ? 'Doctorant' : 'Candidat',
            'nom' => $source->doctorant->nomComplet(),
            'date' => $source instanceof ProcesVerbal ? $source->evalue_le : $source->debut,
            'etablie_le' => Carbon::createFromFormat('!Ymd', $m[4]),
            'a_jour' => hash_equals(self::empreinte(self::lignes($source, MembreEquipe::query()->orderBy('id')->get())), $m[5]),
        ];
    }

    /**
     * Page publique de la fiche (QR code) : évaluation, jour de l'export et empreinte du contenu, signés. Rien n'est enregistré.
     *
     * @param  array<int, array<string, mixed>>  $lignes
     */
    private static function adresseVerification(ProcesVerbal|Passage $source, array $lignes): string
    {
        $contenu = ($source instanceof ProcesVerbal ? 'd' : 'c').$source->id.'-'.now()->format('Ymd').'-'.self::empreinte($lignes);

        return rtrim((string) config('app.url'), '/').'/verifier/evaluation/'.$contenu.'-'.self::signer($contenu, 16);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lignes
     */
    private static function empreinte(array $lignes): string
    {
        return self::signer((string) json_encode($lignes), 12);
    }

    private static function signer(string $contenu, int $longueur): string
    {
        return substr(hash_hmac('sha256', 'fiche-resultat|'.$contenu, (string) config('app.key')), 0, $longueur);
    }

    /**
     * @param  Collection<int, MembreEquipe>  $membres
     *                                                  Contenu signé par le QR code (empreinte) : ne pas le changer, sinon les fiches déjà imprimées se diraient modifiées.
     *                                                  Ce que la fiche affiche vient de presentation().
     * @return array<int, array{libelle: string, valeur: ?string, gras: bool, indice: ?string, section: bool}>
     */
    private static function lignes(ProcesVerbal|Passage $source, Collection $membres): array
    {
        return $source instanceof ProcesVerbal ? self::lignesDoctorant($source, $membres) : self::lignesCandidat($source, $membres);
    }

    /**
     * @param  Collection<int, ProcesVerbal|Passage>  $sources
     * @return array<int, array{titre: string, lignes: list<array{libelle: string, separateur: string, valeur: ?string, gras: bool, suite: string, puce: bool, section: bool}>, adresse: string, serree: bool, tres_serree: bool}>
     */
    private static function fiches(Collection $sources): array
    {
        $membres = MembreEquipe::query()->orderBy('id')->get();

        return $sources->map(function (ProcesVerbal|Passage $source) use ($membres): array {
            $lignes = self::presentation($source, $membres);
            $place = array_sum(array_map(fn (array $ligne): int => (int) ceil(mb_strlen($ligne['libelle'].$ligne['valeur']) / self::PAR_LIGNE), $lignes));

            return [
                'titre' => $source instanceof ProcesVerbal ? self::TITRE_DOCTORANT : self::TITRE_CANDIDAT,
                'lignes' => $lignes,
                'adresse' => self::adresseVerification($source, self::lignes($source, $membres)),
                'serree' => $place > self::LIGNES_AEREES,
                'tres_serree' => $place > self::LIGNES_SERREES,
            ];
        })->values()->all();
    }

    /**
     * Ce que la fiche affiche, dans l'ordre et la mise en forme du modèle de l'École (demandé par l'utilisateur) :
     * encadrants et examinateurs en listes à puces ; date, heure et modalité de l'audition sur trois lignes ; valeurs en gras.
     * Les remarques réservées à l'École n'y figurent jamais.
     *
     * @param  Collection<int, MembreEquipe>  $membres
     * @return list<array{libelle: string, separateur: string, valeur: ?string, gras: bool, suite: string, puce: bool, section: bool}>
     */
    private static function presentation(ProcesVerbal|Passage $source, Collection $membres): array
    {
        $pv = $source instanceof ProcesVerbal ? $source : null;
        $passage = $pv ? $pv->passage : $source;
        $doctorant = $source->doctorant;
        $sujet = $passage?->sujet ?: $doctorant->sujet_these;
        $niveau = $pv ? GenerateurFichesEvaluation::niveauEnLettres(NiveauDoctorat::tryFrom((string) $pv->niveau), (bool) $pv->est_derogation) : null;
        $encadrants = array_filter([
            'Nom du directeur de thèse :' => DirecteurThese::nomOfficiel($doctorant->directeur_these, $membres) ?? self::A_COMPLETER,
            'Nom du co-directeur :' => DirecteurThese::nomOfficiel($doctorant->co_directeur, $membres),
            'Nom du co-encadrant :' => DirecteurThese::nomOfficiel($doctorant->co_encadrant, $membres),
        ]);
        $audition = self::audition($pv ? $pv->evalue_le : $source->debut, $passage, $pv);
        $examinateurs = self::examinateursFiche($passage);

        return array_values([
            self::affiche(($pv ? 'Doctorant(e)' : 'Candidat(e)').' :', $doctorant->nomComplet(), gras: true),
            ...($niveau ? [self::affiche('Niveau :', $niveau)] : []),
            filled($sujet) ? self::affiche('Titre de la thèse : «', $sujet, gras: true, suite: "\u{00A0}»") : self::affiche('Titre de la thèse :', '« '.self::A_COMPLETER.' »'),
            ...array_map(fn (string $libelle, string $nom): array => self::affiche($libelle, $nom, gras: true, puce: true), array_keys($encadrants), $encadrants),
            self::affiche("Équipe d'Accueil :", $doctorant->equipeAccueil->nom ?? self::A_COMPLETER),
            ...array_map(fn (string $libelle, string $valeur): array => self::affiche($libelle, $valeur), array_keys($audition), $audition),
            ...($examinateurs === [] ? [] : [
                self::affiche('Examinateurs :', null, section: true),
                ...array_map(fn (int $rang, string $nom): array => self::affiche('Examinateur '.($rang + 1).' :', $nom, puce: true), array_keys($examinateurs), $examinateurs),
            ]),
            ...($pv ? self::resultatDoctorant($pv) : self::resultatCandidat($source)),
        ]);
    }

    /**
     * @return list<array{libelle: string, separateur: string, valeur: ?string, gras: bool, suite: string, puce: bool, section: bool}>
     */
    private static function resultatDoctorant(ProcesVerbal $pv): array
    {
        $remarques = self::remarquesComite($pv);
        $document = self::evaluationDocument($pv);

        return [
            self::affiche("Évaluation du rapport d'avancement :", self::evaluationRapport($pv) ?: self::A_COMPLETER, gras: true),
            ...($document === '' ? [] : [self::affiche('Évaluation du document de la thèse :', $document, gras: true)]),
            self::affiche('Avis du comité de suivi :', $pv->avis_comite?->libelle() ?? self::A_COMPLETER, gras: true),
            ...($remarques === '' ? [] : [self::affiche('Remarques et recommandations :', $remarques, gras: true)]),
            ...($pv->concerneDerogation() ? [] : [self::affiche("Décision du Conseil de l'École Doctorale :", $pv->decisionSurFiche() ?? self::A_COMPLETER, gras: true)]),
        ];
    }

    /*
     * Lignes communes à la fiche exportée et à la fiche délivrée (acte, DelivrerActesEvaluation, AdmettreCandidat) :
     * les deux disent la même chose dans les mêmes mots.
     */

    /**
     * Lignes de l'audition, une par ligne comme sur le modèle de l'École (demandé par l'utilisateur) :
     * « Date d'audition : 16 décembre 2026 », « Heure d'audition : 17h00 », « L'audition s'est déroulée en PRESENTIEL » ;
     * la date seule sans passage.
     *
     * @return array<string, string>
     */
    public static function audition(CarbonInterface $date, ?Passage $passage, ?ProcesVerbal $pv = null): array
    {
        $modalite = $pv ? $pv->modaliteAudition() : $passage?->modaliteAudition();

        return array_filter([
            "Date d'audition :" => GabaritActe::dateLongue($date),
            "Heure d'audition :" => $passage?->debut->format('H\hi'),
            "L'audition s'est déroulée en" => $modalite?->libelle(),
        ]);
    }

    /** « PRESENTIEL » ou « VISIOCONFÉRENCE », comme sur le modèle de l'École : celle choisie dans l'évaluation, sinon d'après le lieu. */
    public static function modaliteAudition(Passage $passage): string
    {
        return $passage->modaliteAudition()->libelle();
    }

    /**
     * Les examinateurs d'un passage : son jury (anciennes affectations), sinon ses modérateurs, dans l'ordre du programme, cinq au plus.
     *
     * @return list<string>
     */
    public static function examinateursFiche(?Passage $passage): array
    {
        return array_slice(self::nomsExaminateurs($passage), 0, self::EXAMINATEURS_MAX);
    }

    public static function evaluationRapport(ProcesVerbal $pv): string
    {
        return self::enchainer([$pv->avis_rapport?->libelle(), $pv->remarques_rapport], '. ');
    }

    /**
     * « Validé. 2 formations suivies » (demandé par l'utilisateur) ; vide si rien n'est saisi, ou pour un projet de thèse (D1).
     * Les remarques réservées à l'École, dans la même partie du PV, n'y figurent jamais.
     */
    public static function evaluationDocument(ProcesVerbal $pv): string
    {
        if ($pv->version !== VersionFicheEvaluation::These) {
            return '';
        }

        return self::enchainer([$pv->avis_document?->libelle(), match (true) {
            $pv->formations_suivies === null => null,
            $pv->formations_suivies === 0 => 'Aucune formation suivie',
            default => $pv->formations_suivies.' formation'.($pv->formations_suivies > 1 ? 's suivies' : ' suivie'),
        }], '. ');
    }

    /** Ce que le comité recommande au doctorant ; jamais les remarques réservées à l'École. */
    public static function remarquesComite(ProcesVerbal $pv): string
    {
        return self::enchainer([$pv->remarques_generales, $pv->observation_comite, $pv->derogation_a_deposer ? 'Demande de dérogation à déposer' : null], '. ');
    }

    /**
     * @return list<array{libelle: string, separateur: string, valeur: ?string, gras: bool, suite: string, puce: bool, section: bool}>
     */
    private static function resultatCandidat(Passage $passage): array
    {
        return [
            self::affiche('Décision des examinateurs :', self::avisCandidat($passage) ?: self::A_COMPLETER, gras: true),
            self::affiche("Décision du Conseil de l'École Doctorale :", self::decisionConseilCandidat($passage), gras: true),
        ];
    }

    /**
     * Projet non évalué à part : « validé » ne se déduit que d'une admission.
     */
    private static function avisCandidat(Passage $passage): string
    {
        return $passage->avis_projet !== null || $passage->decision === DecisionCandidature::Admis
            ? FichesCandidature::decisionExaminateurs($passage)
            : self::enchainer([$passage->remarques_projet, $passage->decision_observation]);
    }

    private static function decisionConseilCandidat(Passage $passage): string
    {
        return match ($passage->decision) {
            DecisionCandidature::Admis => 'Admission',
            DecisionCandidature::Ajourne => 'Ajournement',
            DecisionCandidature::NonAdmis => 'Refus',
            default => self::A_COMPLETER,
        };
    }

    /**
     * @return array{libelle: string, separateur: string, valeur: ?string, gras: bool, suite: string, puce: bool, section: bool}
     */
    private static function affiche(string $libelle, ?string $valeur, bool $gras = false, string $suite = '', bool $puce = false, bool $section = false): array
    {
        return [
            'libelle' => $libelle, 'separateur' => str_ends_with($libelle, '«') ? "\u{00A0}" : ' ', 'valeur' => $valeur,
            'gras' => $gras, 'suite' => $suite, 'puce' => $puce, 'section' => $section,
        ];
    }

    /**
     * Les remarques réservées à l'École n'y figurent jamais.
     *
     * @param  Collection<int, MembreEquipe>  $membres
     * @return array<int, array{libelle: string, valeur: ?string, gras: bool, indice: ?string, section: bool}>
     */
    private static function lignesDoctorant(ProcesVerbal $pv, Collection $membres): array
    {
        [$decision, $indice] = self::decisionDoctorant($pv);

        return [
            ...self::identite('Doctorant', $pv->doctorant, $pv->passage?->sujet, $membres),
            self::ligne("Date d'audition :", GabaritActe::dateLongue($pv->evalue_le)),
            ...($pv->passage ? [self::ligne("Heure d'audition :", $pv->passage->debut->format('H\hi'))] : []),
            ...self::examinateurs($pv->passage),
            self::ligne('Observation des examinateurs :', self::observation($pv), gras: true),
            self::ligne("Décision du Conseil de l'École Doctorale :", $decision, gras: true, indice: $indice),
            ...self::modalite($pv->modaliteAudition()),
        ];
    }

    /**
     * @param  Collection<int, MembreEquipe>  $membres
     * @return array<int, array{libelle: string, valeur: ?string, gras: bool, indice: ?string, section: bool}>
     */
    private static function lignesCandidat(Passage $passage, Collection $membres): array
    {
        $avis = self::avisCandidat($passage);

        return [
            ...self::identite('Candidat', $passage->doctorant, $passage->sujet, $membres),
            self::ligne("Date d'audition :", GabaritActe::dateLongue($passage->debut)),
            self::ligne("Heure d'audition :", $passage->debut->format('H\hi')),
            ...self::examinateurs($passage),
            self::ligne('Décision des examinateurs :', $avis ?: self::A_COMPLETER, gras: true),
            self::ligne("Décision du Conseil de l'École Doctorale :", self::decisionConseilCandidat($passage), gras: true),
            ...self::modalite($passage->modaliteAudition()),
        ];
    }

    /**
     * Personne, thèse, encadrement et équipe. Sans co-directeur ni co-encadrant, leur ligne n'est pas imprimée.
     *
     * @param  Collection<int, MembreEquipe>  $membres
     * @return array<int, array{libelle: string, valeur: ?string, gras: bool, indice: ?string, section: bool}>
     */
    private static function identite(string $qualite, Doctorant $doctorant, ?string $sujetAnnonce, Collection $membres): array
    {
        $sujet = $sujetAnnonce ?: $doctorant->sujet_these;
        $coDirecteur = DirecteurThese::nomOfficiel($doctorant->co_directeur, $membres);
        $coEncadrant = DirecteurThese::nomOfficiel($doctorant->co_encadrant, $membres);

        return [
            self::ligne("{$qualite} :", $doctorant->nomComplet(), gras: true),
            self::ligne('Titre de la thèse :', filled($sujet) ? "«\u{00A0}{$sujet}\u{00A0}»" : self::A_COMPLETER),
            self::ligne('Nom du directeur de thèse :', DirecteurThese::nomOfficiel($doctorant->directeur_these, $membres) ?? self::A_COMPLETER, gras: true),
            ...($coDirecteur ? [self::ligne('Nom du co-directeur :', $coDirecteur, gras: true)] : []),
            ...($coEncadrant ? [self::ligne('Nom du co-encadrant :', $coEncadrant, gras: true)] : []),
            self::ligne("Équipe d'Accueil Doctorale :", $doctorant->equipeAccueil->nom ?? self::A_COMPLETER),
        ];
    }

    /**
     * Le jury des anciennes affectations, sinon les modérateurs du passage, dans l'ordre du programme.
     *
     * @return array<int, array{libelle: string, valeur: ?string, gras: bool, indice: ?string, section: bool}>
     */
    private static function examinateurs(?Passage $passage): array
    {
        $noms = self::nomsExaminateurs($passage);

        return $noms === [] ? [] : [
            ['libelle' => 'Examinateurs :', 'valeur' => null, 'gras' => false, 'indice' => null, 'section' => true],
            ...array_map(fn (int $rang, string $nom): array => self::ligne('Examinateur '.($rang + 1).' :', $nom), array_keys($noms), $noms),
        ];
    }

    /**
     * Le jury des anciennes affectations, sinon les modérateurs du passage, dans l'ordre du programme.
     *
     * @return list<string>
     */
    private static function nomsExaminateurs(?Passage $passage): array
    {
        return array_values($passage?->listeIntervenants([RoleIntervenant::Jury]) ?: $passage?->listeIntervenants([RoleIntervenant::Moderateur]) ?: []);
    }

    /**
     * Ce que les examinateurs ont noté sur le PV, puis leurs remarques : « Pas d'article, 2 formations, validé. Chapitre 3 à revoir ».
     */
    private static function observation(ProcesVerbal $pv): string
    {
        $releve = self::enchainer([
            match (true) {
                $pv->articles_publies === null => null,
                $pv->articles_publies === 0 => "pas d'article",
                default => $pv->articles_publies.' article'.($pv->articles_publies > 1 ? 's' : ''),
            },
            match (true) {
                $pv->formations_suivies === null => null,
                $pv->formations_suivies === 0 => 'pas de formation',
                default => $pv->formations_suivies.' formation'.($pv->formations_suivies > 1 ? 's' : ''),
            },
            $pv->credits_accordes !== null ? $pv->credits_accordes.' crédits sur '.ProcesVerbal::CREDITS_MAX : null,
            Str::lcfirst($pv->avis_comite->libelle()),
        ]);

        return self::enchainer([
            Str::ucfirst($releve), $pv->remarques_rapport, $pv->remarques_generales, $pv->observation_comite,
            $pv->derogation_a_deposer ? 'Demande de dérogation à déposer' : null,
        ], '. ');
    }

    /**
     * « Admis en D » et le chiffre du niveau en indice ; à compléter si le comité n'a pas répondu à « Admis ».
     *
     * @return array{0: string, 1: ?string}
     */
    private static function decisionDoctorant(ProcesVerbal $pv): array
    {
        if ($pv->decision_texte || $pv->ajourne) {
            return [$pv->decisionConseil(), null];
        }
        $suivante = $pv->admis ? $pv->inscriptionSuivante() : null;

        return match (true) {
            $pv->admis === null => [self::A_COMPLETER, null],
            $pv->admis === false => ['Non admis', null],
            $suivante === null => ['Admis', null],
            $suivante->est_derogation => ['Admis en année de dérogation', null],
            default => ['Admis en D', Str::after($suivante->niveau->value, 'D')],
        };
    }

    /**
     * @return array<int, array{libelle: string, valeur: ?string, gras: bool, indice: ?string, section: bool}>
     */
    private static function modalite(?ModaliteAudition $modalite): array
    {
        if ($modalite === null) {
            return [];
        }

        /* Mots d'origine de l'empreinte : une fiche déjà imprimée reste « à jour » */
        return [self::ligne("L'audition s'est déroulée ".($modalite === ModaliteAudition::Presentiel ? 'en PRESENTIEL' : 'EN LIGNE'), null)];
    }

    /**
     * @return array{libelle: string, valeur: ?string, gras: bool, indice: ?string, section: bool}
     */
    private static function ligne(string $libelle, ?string $valeur, bool $gras = false, ?string $indice = null): array
    {
        return ['libelle' => $libelle, 'valeur' => $valeur, 'gras' => $gras, 'indice' => $indice, 'section' => false];
    }

    /**
     * Textes non vides, sans répétition ni ponctuation finale en double.
     *
     * @param  array<int, ?string>  $textes
     */
    private static function enchainer(array $textes, string $separateur = ', '): string
    {
        return collect($textes)->map(fn (?string $texte): string => rtrim(trim((string) $texte), ' .,;'))->filter()->unique()->implode($separateur);
    }

    /**
     * « Fait à » d'un côté, « Mahajanga, le ... » de l'autre : « Le Directeur, » commence sous « Mahajanga ».
     *
     * @return array{lieu_date: string, fonction: string}
     */
    private static function signature(): array
    {
        return ['lieu_date' => ReglagesActes::texte('ville').', le '.GabaritActe::dateLongue(now()), 'fonction' => ReglagesActes::texte('signataire_fonction')];
    }

    /**
     * Pied de page d'une fiche : QR code, École, arrêté d'habilitation et site web (comme la vue pdf.pied-ecole).
     * Sans adresse, ni QR code ni mention de vérification.
     *
     * @return array{pied: string, images: array<int, array{extension: string, contenu: string}>}
     */
    public static function piedWord(?string $adresse, string $mention = 'Fiche vérifiable en scannant le code.', float $hauteurQr = 1.9): array
    {
        $qr = $adresse === null ? null : FichierWord::image(CodeQr::image($adresse));
        $style = ['taille' => 7.5, 'police' => 'Arial'];
        $ligne = fn (string $contenu): string => FichierWord::paragraphe($contenu);
        $site = ReglagesApplication::texte('ecole.site');

        $ecole = $ligne(FichierWord::morceau(ReglagesApplication::texte('ecole.nom').', '.ReglagesApplication::texte('ecole.universite'), [...$style, 'gras' => true]))
            .$ligne(FichierWord::morceau(ReglagesApplication::texte('ecole.arrete'), $style))
            .$ligne($site === '' ? '' : FichierWord::lien($site, FichierWord::morceau(preg_replace('#^https?://|/$#', '', $site), [...$style, 'souligne' => true])));

        return [
            'pied' => FichierWord::bandeau($adresse === null ? [['largeur' => 16.6, 'contenu' => $ecole]] : [
                ['largeur' => 2.2, 'contenu' => FichierWord::paragraphe($qr ? FichierWord::dessin($qr, 1, $hauteurQr) : '', ['avant' => 3])],
                ['largeur' => 14.4, 'contenu' => $ecole.$ligne(FichierWord::morceau($mention, $style))],
            ], pied: true).FichierWord::paragraphe(''),
            'images' => $qr ? [$qr] : [],
        ];
    }

    /**
     * En-tête officiel, le même que celui des PDF (vue pdf.entete), répété par Word sur chaque page. Compact : sans les lignes d'étoiles,
     * comme les PDF qui n'ont pas la place.
     *
     * @return array{0: string, 1: array<int, array{extension: string, contenu: string}>}
     */
    public static function enteteWord(bool $compact = false): array
    {
        $images = [];
        $logo = function (string $cle, float $hauteur) use (&$images): string {
            $image = FichierWord::image(ReglagesActes::dataUri(ReglagesActes::image($cle), $cle));
            if ($image === null) {
                return '';
            }
            $images[] = $image;

            return FichierWord::dessin($image, count($images), $hauteur);
        };
        $ligne = fn (string $texte, float $taille, bool $gras = true, bool $italique = false): string => FichierWord::paragraphe(
            FichierWord::morceau($texte, ['gras' => $gras, 'italique' => $italique, 'taille' => $taille, 'police' => 'Arial']), ['alignement' => 'center'],
        );
        $universite = ReglagesApplication::texte('ecole.universite');

        $entete = FichierWord::bandeau([
            ['largeur' => 3.6, 'contenu' => FichierWord::paragraphe($logo('logo_gauche', 1.45), ['alignement' => 'center']).$ligne($universite, 7)],
            ['largeur' => 10, 'contenu' => $ligne("REPOBLIKAN'I MADAGASIKARA", 11)
                .$ligne('Fitiavana - Tanindrazana - Fandrosoana', 7.5, gras: false, italique: true)
                .($compact ? '' : $ligne(str_repeat('*', 36), 6, gras: false))
                .$ligne(ReglagesApplication::universiteEnTete(), 11)
                .($compact ? '' : $ligne(str_repeat('*', 36), 6, gras: false))
                .implode('', array_map(fn (string $texte): string => $ligne($texte, 8.5), ReglagesApplication::ecoleEnTete()))
                .($compact ? '' : $ligne(str_repeat('*', 40), 6, gras: false))],
            ['largeur' => 3, 'contenu' => FichierWord::paragraphe($logo('logo_droite', 2), ['alignement' => 'center'])],
        ]).FichierWord::paragraphe('');

        return [$entete, $images];
    }
}
