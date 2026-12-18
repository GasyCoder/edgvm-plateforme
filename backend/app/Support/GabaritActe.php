<?php

namespace App\Support;

use App\Enums\CorrectionsThese;
use App\Enums\RoleIntervenant;
use App\Enums\StatutInscription;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\ModeleActe;
use App\Models\Passage;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Variables disponibles dans les modèles d'actes (« {{nom_complet}} ») et remplacement par les valeurs du doctorant.
 */
class GabaritActe
{
    /**
     * Variable => [libellé, exemple affiché dans l'éditeur et l'aperçu]
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const VARIABLES = [
        'civilite' => ['Civilité (Mr ou Mme)', 'Mr'],
        'madame_monsieur' => ['« Monsieur » ou « Madame »', 'Monsieur'],
        'nom_complet' => ['Nom et prénoms', 'RAKOTO Jean Marie'],
        'nom' => ['Nom', 'RAKOTO'],
        'prenoms' => ['Prénoms', 'Jean Marie'],
        'matricule' => ['Matricule', 'EDGVM-2026-0001'],
        'date_naissance' => ['Date de naissance', '23/09/1991'],
        'lieu_naissance' => ['Lieu de naissance', 'Mahajanga'],
        'ne' => ['« né » ou « née »', 'né'],
        'inscrit' => ['« inscrit » ou « inscrite »', 'inscrit'],
        'admis' => ['« admis » ou « admise »', 'admis'],
        'niveau' => ['Niveau (D1, D2, D3 ou dérogation)', 'D1'],
        'annee_universitaire' => ['Année universitaire', '2026-2027'],
        'annee_debut' => ['Année de début de la formation', '2026'],
        'annee_fin' => ['Année de fin prévue (début + 3 ans)', '2029'],
        'sujet_these' => ['Titre de la thèse', 'Valorisation des plantes médicinales du Boeny'],
        'equipe' => ["Équipe d'accueil (nom)", 'Sciences des Sociétés et Sciences de l\'Homme'],
        'equipe_sigle' => ["Équipe d'accueil (sigle)", 'EAD 7'],
        'directeur_these' => ['Directeur de thèse', 'Pr RABE Hery'],
        'co_directeur' => ['Co-directeur', 'Pr RASOA Mialy'],
        'co_encadrant' => ['Co-encadrant', ''],
        'date_du_jour' => ['Date de délivrance', '02 mars 2026'],
        'ville' => ['Ville', 'Mahajanga'],
        'numero_acte' => ["Numéro de l'acte", 'EDGVM/2026/000001'],
        'autorise' => ['« autorisé » ou « autorisée »', 'autorisé'],
        'date_depot_livre' => ['Date de dépôt du livre de thèse', '05 septembre 2026'],
        'date_commission_lecture' => ['Date de la commission de lecture', '10 octobre 2026'],
        'corrections_demandees' => ['Corrections demandées par la commission de lecture', 'Corrections mineures'],
        'date_validation_corrections' => ['Date de validation des corrections', '20 novembre 2026'],
        'date_depot_livre_final' => ['Date de dépôt du livre final', '25 novembre 2026'],
        'date_soutenance' => ['Date de la soutenance', '15 décembre 2026'],
        'lieu_soutenance' => ['Lieu de la soutenance', 'Amphithéâtre A'],
        'mention_soutenance' => ['Mention', 'Très honorable'],
        'president_jury' => ['Président du jury', 'Pr RAKOTO Jean'],
        'rapporteurs' => ['Rapporteurs', 'Pr RABE Hery, Dr RASOA Mialy'],
        'examinateurs' => ['Examinateurs', 'Dr RANDRIA Paul'],
        'jury_soutenance' => ['Jury complet, avec les rôles', 'Pr RAKOTO Jean (Président du jury), Pr RABE Hery (Rapporteur)'],
    ];

    /** Variables qui exigent une thèse soutenue (mention rendue) pour délivrer l'acte. */
    public const VARIABLES_SOUTENANCE = ['date_soutenance', 'lieu_soutenance', 'mention_soutenance', 'president_jury', 'rapporteurs', 'examinateurs', 'jury_soutenance'];

    /** Variables qui exigent le passage à la commission de lecture. */
    public const VARIABLES_LECTURE = ['date_commission_lecture', 'corrections_demandees', 'date_validation_corrections'];

    /**
     * @param  array<string, mixed>  $champs  valeurs des champs complémentaires du modèle
     * @return array<string, string>
     */
    public static function valeurs(Doctorant $doctorant, ?Inscription $inscription, ?AnneeUniversitaire $annee, ModeleActe $modele, array $champs, string $numero, CarbonInterface $date, string $ville): array
    {
        $feminin = $doctorant->genre === 'F';
        $inscription ??= $doctorant->inscriptionCourante;
        $premiere = $doctorant->inscriptions()
            ->where('statut', '!=', StatutInscription::Annulee->value)
            ->join('annees_universitaires', 'annees_universitaires.id', '=', 'inscriptions.annee_universitaire_id')
            ->orderBy('annees_universitaires.debut')
            ->value('annees_universitaires.debut');
        $debut = $premiere ? Carbon::parse($premiere)->year : ($annee?->debut->year ?? $date->year);

        $valeurs = [
            'civilite' => match ($doctorant->genre) {
                'F' => 'Mme',
                'M' => 'Mr',
                default => '',
            },
            'madame_monsieur' => match ($doctorant->genre) {
                'F' => 'Madame',
                'M' => 'Monsieur',
                default => 'Madame, Monsieur',
            },
            'nom_complet' => $doctorant->nomComplet(),
            'nom' => mb_strtoupper($doctorant->nom),
            'prenoms' => (string) $doctorant->prenoms,
            'matricule' => $doctorant->matricule,
            'date_naissance' => (string) $doctorant->date_naissance?->format('d/m/Y'),
            'lieu_naissance' => (string) $doctorant->lieu_naissance,
            'ne' => $feminin ? 'née' : 'né',
            'inscrit' => $feminin ? 'inscrite' : 'inscrit',
            'admis' => $feminin ? 'admise' : 'admis',
            'autorise' => $feminin ? 'autorisée' : 'autorisé',
            'niveau' => $inscription ? ($inscription->est_derogation ? 'D3 (dérogation)' : $inscription->niveau->value) : '',
            'annee_universitaire' => (string) ($annee?->libelle ?? $inscription?->anneeUniversitaire?->libelle),
            'annee_debut' => (string) $debut,
            'annee_fin' => (string) ($debut + 3),
            'sujet_these' => (string) $doctorant->sujet_these,
            'equipe' => (string) $doctorant->equipeAccueil?->nom,
            'equipe_sigle' => (string) $doctorant->equipeAccueil?->sigle,
            'directeur_these' => (string) DirecteurThese::nomOfficiel($doctorant->directeur_these),
            'co_directeur' => (string) DirecteurThese::nomOfficiel($doctorant->co_directeur),
            'co_encadrant' => (string) DirecteurThese::nomOfficiel($doctorant->co_encadrant),
            'date_du_jour' => self::dateLongue($date),
            'ville' => $ville,
            'numero_acte' => $numero,
            'date_depot_livre' => $doctorant->livre_depose_le ? self::dateLongue($doctorant->livre_depose_le) : '',
            'date_commission_lecture' => $doctorant->lecture_le ? self::dateLongue($doctorant->lecture_le) : '',
            'corrections_demandees' => (string) $doctorant->lecture_corrections?->libelle(),
            'date_validation_corrections' => match (true) {
                $doctorant->lecture_corrections === CorrectionsThese::Aucune && $doctorant->lecture_le !== null => self::dateLongue($doctorant->lecture_le),
                $doctorant->corrections_validees_le !== null => self::dateLongue($doctorant->corrections_validees_le),
                default => '',
            },
            'date_depot_livre_final' => $doctorant->livre_final_depose_le ? self::dateLongue($doctorant->livre_final_depose_le) : '',
            ...self::valeursSoutenance($doctorant->soutenance()),
        ];

        foreach ($modele->champs ?? [] as $champ) {
            $valeurs[$champ['cle']] = self::formaterChamp($champ['type'], $champs[$champ['cle']] ?? null);
        }

        return $valeurs;
    }

    /**
     * Variables de la soutenance (vides tant que la thèse n'est pas soutenue).
     *
     * @return array<string, string>
     */
    private static function valeursSoutenance(?Passage $soutenance): array
    {
        if (! $soutenance?->estSoutenue()) {
            return array_fill_keys(self::VARIABLES_SOUTENANCE, '');
        }

        return [
            'date_soutenance' => self::dateLongue($soutenance->debut),
            'lieu_soutenance' => (string) $soutenance->seance->lieu,
            'mention_soutenance' => $soutenance->mention->libelle(),
            'president_jury' => $soutenance->nomsIntervenants([RoleIntervenant::President]),
            'rapporteurs' => $soutenance->nomsIntervenants(RoleIntervenant::rapporteurs()),
            'examinateurs' => $soutenance->nomsIntervenants([RoleIntervenant::Examinateur]),
            'jury_soutenance' => $soutenance->juryDecrit(),
        ];
    }

    /**
     * Ce qu'exige le texte d'un modèle avant délivrance, d'après les variables qu'il utilise :
     * le passage à la commission de lecture, des corrections validées, une thèse soutenue. Message d'erreur, ou null.
     */
    public static function exigenceThese(ModeleActe $modele, Doctorant $doctorant): ?string
    {
        $texte = $modele->titre.' '.$modele->corps;
        $utilise = fn (string $variable): bool => preg_match('/\{\{\s*'.$variable.'\s*\}\}/i', $texte) === 1;
        $lecture = array_filter(self::VARIABLES_LECTURE, $utilise);
        $soutenance = array_filter(self::VARIABLES_SOUTENANCE, $utilise);

        if ($lecture !== [] && $doctorant->lecture_le === null) {
            return 'Commission de lecture pas encore passée : enregistrez-la sur la fiche du doctorant.';
        }

        if ($utilise('date_validation_corrections') && ! $doctorant->correctionsTerminees()) {
            return 'Corrections demandées par la commission de lecture pas encore validées.';
        }

        if ($utilise('date_depot_livre_final') && $doctorant->livre_final_depose_le === null) {
            return 'Livre final pas encore déposé.';
        }

        if ($soutenance !== [] && ! $doctorant->soutenance()?->estSoutenue()) {
            return 'Thèse pas encore soutenue : saisissez d\'abord le résultat de la soutenance.';
        }

        return null;
    }

    /**
     * Valeurs d'exemple pour l'aperçu d'un modèle sans doctorant.
     *
     * @param  array<int, array{cle: string, libelle: string, type: string}>  $champs
     * @return array<string, string>
     */
    public static function exemples(array $champs, string $ville): array
    {
        $valeurs = array_map(fn (array $variable) => $variable[1], self::VARIABLES);
        $valeurs['date_du_jour'] = self::dateLongue(now());
        $valeurs['ville'] = $ville;

        foreach ($champs as $champ) {
            $valeurs[$champ['cle']] = '['.$champ['libelle'].']';
        }

        return $valeurs;
    }

    /**
     * Lignes facultatives : sans valeur, leur paragraphe ou leur puce entière est retirée de l'acte (« Co-Directeur : »,
     * « Examinateur 4 : », « Remarques et recommandations : », décision d'un doctorant en dérogation, heure et modalité d'un comité tenu hors séance).
     */
    private const LIGNES_FACULTATIVES = [
        'co_directeur', 'co_encadrant', 'evaluation_document', 'remarques_comite', 'decision_comite', 'heure_audition', 'modalite_audition',
        'examinateur_1', 'examinateur_2', 'examinateur_3', 'examinateur_4', 'examinateur_5',
    ];

    /**
     * Remplace les variables par leurs valeurs (échappées) ; une variable vide disparaît,
     * et le paragraphe ou la puce d'une ligne facultative vide avec elle (une liste vidée aussi).
     *
     * @param  array<string, string>  $valeurs
     */
    public static function remplir(string $texte, array $valeurs, bool $html = true): string
    {
        if ($html) {
            /* Une puce est prise en entier, avec son paragraphe intérieur (<li><p>...</p></li> de l'éditeur) */
            $texte = (string) preg_replace_callback('#<(li|p)\b[^>]*>(?:(?!</\1>).)*</\1>\n?#is', function (array $ligne) use ($valeurs): string {
                preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', $ligne[0], $trouves);
                $variables = array_map('strtolower', $trouves[1]);
                $absentes = $variables !== [] && array_diff($variables, self::LIGNES_FACULTATIVES) === []
                    && collect($variables)->every(fn (string $cle): bool => trim((string) ($valeurs[$cle] ?? '')) === '');

                return $absentes ? '' : $ligne[0];
            }, $texte);
            $texte = (string) preg_replace('#<(ul|ol)\b[^>]*>\s*</\1>\n?#i', '', $texte);
            /* « Examinateurs : » sans examinateur (comité tenu hors séance) */
            $texte = (string) preg_replace('#<p>\s*<strong>\s*Examinateurs\s*:\s*</strong>\s*</p>\n?(?!\s*<ul)#iu', '', $texte);
        }

        return preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function (array $trouve) use ($valeurs, $html): string {
            $valeur = $valeurs[strtolower($trouve[1])] ?? '';

            return $html ? nl2br(e($valeur), false) : $valeur;
        }, $texte);
    }

    /**
     * Variables utilisées dans le texte mais inconnues (ni variable du système, ni champ du modèle).
     *
     * @param  array<int, string>  $champs
     * @return array<int, string>
     */
    public static function variablesInconnues(string $texte, array $champs): array
    {
        preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', $texte, $trouves);

        return array_values(array_unique(array_filter(
            array_map('strtolower', $trouves[1]),
            fn (string $cle) => ! isset(self::VARIABLES[$cle]) && ! in_array($cle, $champs, true),
        )));
    }

    public static function dateLongue(CarbonInterface $date): string
    {
        return $date->copy()->locale('fr')->translatedFormat('d F Y');
    }

    private static function formaterChamp(string $type, mixed $valeur): string
    {
        if (blank($valeur)) {
            return '';
        }

        return match ($type) {
            'date' => self::dateLongue(Carbon::parse((string) $valeur)),
            'heure' => str_replace(':', 'h', substr((string) $valeur, 0, 5)),
            default => (string) $valeur,
        };
    }
}
