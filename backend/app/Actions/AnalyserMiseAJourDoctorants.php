<?php

namespace App\Actions;

use App\Anomalies\ControleAnomalies;
use App\Enums\CodeRedoublement;
use App\Enums\StatutAnomalie;
use App\Enums\TypeAnomalie;
use App\Http\Requests\DoctorantRequest;
use App\Models\AnneeUniversitaire;
use App\Models\Anomalie;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Support\FichierCsv;
use App\Support\ValeursCanevas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Complète des dossiers existants depuis un fichier CSV : chaque ligne est retrouvée par l'e-mail du doctorant,
 * et seules les colonnes remplies sont mises à jour (thèse, encadrants, lieu de naissance, matricule).
 * Ce que le fichier ne permet pas de régler devient une anomalie : nom écrit autrement, carte en double, personne introuvable.
 */
class AnalyserMiseAJourDoctorants
{
    /** Champs qu'une mise à jour peut modifier */
    public const CHAMPS = [
        'matricule', 'lieu_naissance', 'sujet_these', 'directeur_these', 'co_directeur', 'co_encadrant',
        'nom_mere', 'piece_delivree_le', 'piece_delivree_a', 'bac_annee', 'bac_serie', 'taux_bourse', 'bourse_demandee_le', 'bourse_reference',
        'diplome', 'universite_diplome', 'code_redoublement',
    ];

    /** Colonnes d'identité comparées au dossier, sans le modifier */
    public const IDENTITE = ['nom', 'prenoms'];

    /**
     * @return array{lignes: array<int, array{ligne: int, doctorant: ?Doctorant, inscription?: ?Inscription, code_redoublement?: ?CodeRedoublement, donnees: array<string, mixed>, identite: array<string, string>, erreurs: array<int, string>, libelle: string}>, introuvables: array<int, array{ligne: int, libelle: string, valeurs: array<string, string>}>, cartes_en_double: array<string, array<int, int>>, erreur_fichier: ?string}
     */
    public function __invoke(string $chemin): array
    {
        $lignes = FichierCsv::lire($chemin);

        if ($lignes === []) {
            return self::sansLignes('Le fichier est vide ou ne contient que la ligne des titres.');
        }

        $champs = array_values(array_unique(array_filter(array_map(fn (string $entete) => AnalyserImportDoctorants::COLONNES[$entete] ?? null, array_keys(reset($lignes))))));

        if (! in_array('email', $champs, true)) {
            return self::sansLignes('Colonne obligatoire absente : « email ». Les dossiers sont retrouvés par leur e-mail.');
        }

        if (array_intersect(self::CHAMPS, $champs) === []) {
            return self::sansLignes('Aucune colonne à mettre à jour : Matricule, Lieu de naissance, Sujet de thèse, Directeur de thèse, Co-directeur, Co-encadrant, Diplôme, Université de délivrance ou une colonne du canevas (mère, délivrance, bac, redoublement, bourse).');
        }

        if (count($lignes) > AnalyserImportDoctorants::MAX_LIGNES) {
            return self::sansLignes('Le fichier dépasse '.AnalyserImportDoctorants::MAX_LIGNES.' lignes : découpez-le en plusieurs fichiers.');
        }

        $emails = collect($lignes)->map(fn (array $brute) => mb_strtolower(trim($this->valeur($brute, 'email'))))->filter()->unique();
        $annee = AnneeUniversitaire::courante();
        $doctorants = Doctorant::query()
            ->with(['user', 'inscriptions' => fn ($requete) => $requete->where('annee_universitaire_id', $annee?->id)])
            ->whereHas('user', fn ($requete) => $requete->whereIn('email', $emails->all()))
            ->get()
            ->keyBy(fn (Doctorant $doctorant) => mb_strtolower($doctorant->user->email));

        $resultat = [];
        $introuvables = [];
        $vus = [];
        $parMatricule = [];
        $regles = DoctorantRequest::regles();

        foreach ($lignes as $numero => $brute) {
            $email = mb_strtolower(trim($this->valeur($brute, 'email')));
            $doctorant = $doctorants->get($email);
            $donnees = collect(self::CHAMPS)->mapWithKeys(fn (string $champ) => [$champ => trim($this->valeur($brute, $champ))])->filter(fn (string $valeur) => $valeur !== '')->all();
            $identite = collect(self::IDENTITE)->mapWithKeys(fn (string $champ) => [$champ => trim($this->valeur($brute, $champ))])->filter()->all();

            if (! $doctorant) {
                $libelle = trim(mb_strtoupper($identite['nom'] ?? '').' '.($identite['prenoms'] ?? ''));
                $introuvables[] = [
                    'ligne' => $numero,
                    'libelle' => $libelle !== '' ? $libelle : ($email !== '' ? $email : 'Ligne sans nom'),
                    'valeurs' => ['email' => $email, ...$identite, ...$donnees],
                ];

                continue;
            }

            $erreurs = [];
            if (isset($vus[$email])) {
                $erreurs[] = "Dossier déjà mis à jour ligne {$vus[$email]} du fichier.";
            }
            $vus[$email] ??= $numero;

            /* Colonnes du canevas : dates, taux et année du bac lus comme Excel les écrit ; le code va à l'inscription de l'année en cours. */
            [$canevas, $erreursCanevas, $signales] = ValeursCanevas::convertir($donnees);
            $donnees = [...collect($donnees)->except([...array_keys(ValeursCanevas::DATES), 'taux_bourse', 'bac_annee'])->all(), ...$canevas];
            $erreurs = [...$erreurs, ...$erreursCanevas];
            $inscription = null;
            $code = null;
            if (isset($donnees['code_redoublement'])) {
                $code = ValeursCanevas::codeRedoublement($donnees['code_redoublement']);
                $inscription = $doctorant->inscriptions->first();
                if ($code === null) {
                    $erreurs[] = "Code de redoublement inconnu : « {$donnees['code_redoublement']} » (N, R ou T+).";
                } elseif ($inscription === null) {
                    $erreurs[] = 'Code de redoublement : aucune inscription en '.($annee->libelle ?? 'année en cours').'.';
                }
                unset($donnees['code_redoublement']);
            }

            $validation = Validator::make($donnees, collect($regles)->only(array_keys($donnees))->except($signales)->map(
                fn (array $regle, string $champ) => $champ === 'matricule' ? ['string', 'max:30'] : $regle,
            )->all(), DoctorantRequest::messagesValidation(), DoctorantRequest::nomsDesChamps());

            if (isset($donnees['matricule'])) {
                $parMatricule[mb_strtolower($donnees['matricule'])][] = count($resultat);
            }

            $resultat[] = [
                'ligne' => $numero,
                'doctorant' => $doctorant,
                'inscription' => $inscription,
                'code_redoublement' => $code,
                'libelle' => trim(mb_strtoupper($doctorant->nom).' '.$doctorant->prenoms),
                'donnees' => $donnees,
                'identite' => $identite,
                'erreurs' => [...$erreurs, ...$validation->errors()->all()],
            ];
        }

        /* Une carte donnée à plusieurs lignes n'est attribuée à aucune : le choix du titulaire devient une anomalie. */
        $cartesEnDouble = [];
        foreach ($parMatricule as $indices) {
            if (count($indices) < 2) {
                continue;
            }
            $cartesEnDouble[$resultat[$indices[0]]['donnees']['matricule']] = array_map(fn (int $index) => $resultat[$index]['doctorant']->id, $indices);
            foreach ($indices as $index) {
                unset($resultat[$index]['donnees']['matricule']);
            }
        }

        return [
            'lignes' => $this->verifierMatricules($resultat),
            'introuvables' => $introuvables,
            'cartes_en_double' => $cartesEnDouble,
            'erreur_fichier' => null,
        ];
    }

    /**
     * @return array{lignes: array{}, introuvables: array{}, cartes_en_double: array{}, erreur_fichier: string}
     */
    private static function sansLignes(string $erreur): array
    {
        return ['lignes' => [], 'introuvables' => [], 'cartes_en_double' => [], 'erreur_fichier' => $erreur];
    }

    /**
     * Enregistre les lignes valides puis les anomalies du fichier, et recontrôle les dossiers complétés.
     * Les matricules qui changent passent d'abord par une valeur provisoire, pour que deux dossiers du fichier puissent échanger leurs numéros.
     *
     * @param  array{lignes: array<int, array{ligne: int, doctorant: ?Doctorant, inscription?: ?Inscription, code_redoublement?: ?CodeRedoublement, donnees: array<string, mixed>, identite: array<string, string>, erreurs: array<int, string>, libelle: string}>, introuvables: array<int, array{ligne: int, libelle: string, valeurs: array<string, string>}>, cartes_en_double: array<string, array<int, int>>}  $analyse
     * @return array{mis_a_jour: int, anomalies: int}
     */
    public function enregistrer(array $analyse, string $fichier): array
    {
        $valides = array_values(array_filter($analyse['lignes'], fn (array $ligne) => $ligne['erreurs'] === []));
        $avant = (int) Anomalie::query()->max('id');

        ControleAnomalies::suspendre(fn () => DB::transaction(function () use ($valides, $analyse, $fichier): void {
            foreach ($valides as $ligne) {
                if (isset($ligne['donnees']['matricule']) && $ligne['donnees']['matricule'] !== $ligne['doctorant']->matricule) {
                    $ligne['doctorant']->update(['matricule' => 'MAJ-'.$ligne['doctorant']->id]);
                }
            }

            foreach ($valides as $ligne) {
                $ligne['doctorant']->update($ligne['donnees']);
                if ($ligne['code_redoublement'] ?? null) {
                    $ligne['inscription']->update(['code_redoublement' => $ligne['code_redoublement']]);
                }
                $this->noterEcarts($ligne, $fichier);
            }

            $this->noterCartesEnDouble($analyse, $fichier);
            $this->noterIntrouvables($analyse['introuvables'], $fichier);
        }));

        foreach ($valides as $ligne) {
            app(ControleAnomalies::class)->controler($ligne['doctorant']->fresh());
        }

        return [
            'mis_a_jour' => count($valides),
            'anomalies' => Anomalie::query()->where('id', '>', $avant)->aTraiter()->count(),
        ];
    }

    /**
     * @param  array{ligne: int, doctorant: ?Doctorant, inscription?: ?Inscription, code_redoublement?: ?CodeRedoublement, donnees: array<string, mixed>, identite: array<string, string>, erreurs: array<int, string>, libelle: string}  $ligne
     */
    private function noterEcarts(array $ligne, string $fichier): void
    {
        foreach ($ligne['identite'] as $champ => $valeurFichier) {
            $valeurDossier = (string) $ligne['doctorant']->getAttribute($champ);
            if (self::comparable($valeurFichier) === self::comparable($valeurDossier)) {
                continue;
            }
            self::noter(TypeAnomalie::EcartImport, "ecart_import:{$ligne['doctorant']->id}:{$champ}:".sha1(self::comparable($valeurFichier)), [
                'champ' => $champ,
                'dossier' => $valeurDossier,
                'fichier' => $valeurFichier,
                'fichier_nom' => $fichier,
                'ligne' => $ligne['ligne'],
            ], $ligne['doctorant']->id);
        }
    }

    /**
     * @param  array{lignes: array<int, array{ligne: int, doctorant: ?Doctorant, libelle: string}>, cartes_en_double: array<string, array<int, int>>}  $analyse
     */
    private function noterCartesEnDouble(array $analyse, string $fichier): void
    {
        foreach ($analyse['cartes_en_double'] as $matricule => $ids) {
            $candidats = collect($analyse['lignes'])
                ->filter(fn (array $ligne) => in_array($ligne['doctorant']?->id, $ids, true))
                ->map(fn (array $ligne) => ['id' => $ligne['doctorant']->id, 'uuid' => $ligne['doctorant']->uuid, 'libelle' => $ligne['libelle'], 'ligne' => $ligne['ligne']])
                ->values()
                ->all();
            self::noter(TypeAnomalie::CarteEnDoubleImport, 'carte_en_double_import:'.mb_strtolower($matricule), [
                'matricule' => $matricule,
                'candidats' => $candidats,
                'fichier_nom' => $fichier,
            ], $ids[0]);
        }
    }

    /**
     * @param  array<int, array{ligne: int, libelle: string, valeurs: array<string, string>}>  $introuvables
     */
    private function noterIntrouvables(array $introuvables, string $fichier): void
    {
        foreach ($introuvables as $introuvable) {
            ksort($introuvable['valeurs']);
            self::noter(TypeAnomalie::IntrouvableImport, 'introuvable_import:'.sha1(json_encode($introuvable['valeurs'])), [
                'libelle' => $introuvable['libelle'],
                'valeurs' => $introuvable['valeurs'],
                'ligne' => $introuvable['ligne'],
                'fichier_nom' => $fichier,
            ], null);
        }
    }

    /**
     * Crée l'anomalie d'import si elle n'existe pas ; une anomalie déjà traitée ou ignorée reste telle quelle.
     *
     * @param  array<string, mixed>  $details
     */
    private static function noter(TypeAnomalie $type, string $cle, array $details, ?int $doctorantId): void
    {
        $existante = Anomalie::query()->where('cle', $cle)->first();

        if ($existante === null) {
            Anomalie::query()->create([
                'type' => $type,
                'doctorant_id' => $doctorantId,
                'cle' => $cle,
                'details' => $details,
                'origine' => Anomalie::ORIGINE_IMPORT,
                'statut' => StatutAnomalie::ATraiter,
                'detectee_le' => now(),
            ]);
        } elseif ($existante->statut === StatutAnomalie::ATraiter) {
            $existante->update(['details' => $details]);
        }
    }

    /** « Forent » et « forent » ou « Forènt » se valent ; « Forent » et « Florent » non. */
    public static function comparable(string $valeur): string
    {
        return Str::of($valeur)->ascii()->upper()->squish()->toString();
    }

    /**
     * Un matricule ne peut être pris que s'il est libre, ou tenu par un dossier du fichier qui en change.
     * Le calcul se répète tant qu'une ligne refusée rend son ancien numéro indisponible.
     *
     * @param  array<int, array{ligne: int, doctorant: ?Doctorant, inscription?: ?Inscription, code_redoublement?: ?CodeRedoublement, donnees: array<string, mixed>, erreurs: array<int, string>, libelle: string}>  $lignes
     * @return array<int, array{ligne: int, doctorant: ?Doctorant, inscription?: ?Inscription, code_redoublement?: ?CodeRedoublement, donnees: array<string, mixed>, erreurs: array<int, string>, libelle: string}>
     */
    private function verifierMatricules(array $lignes): array
    {
        $demandes = collect($lignes)->pluck('donnees.matricule')->filter()->map(fn (string $matricule) => mb_strtolower($matricule));
        $titulaires = Doctorant::query()->whereIn('matricule', $demandes->all())->pluck('id', 'matricule')->mapWithKeys(fn (int $id, string $matricule) => [mb_strtolower($matricule) => $id]);
        $refus = [];

        do {
            $libres = collect($lignes)
                ->filter(fn (array $ligne, int $index) => $ligne['erreurs'] === [] && ! isset($refus[$index]) && isset($ligne['donnees']['matricule'])
                    && mb_strtolower($ligne['donnees']['matricule']) !== mb_strtolower($ligne['doctorant']->matricule))
                ->map(fn (array $ligne) => $ligne['doctorant']->id)
                ->flip();
            $nouveaux = 0;

            foreach ($lignes as $index => $ligne) {
                $matricule = mb_strtolower($ligne['donnees']['matricule'] ?? '');
                $titulaire = $titulaires->get($matricule);
                if ($ligne['erreurs'] !== [] || isset($refus[$index]) || $titulaire === null || $titulaire === $ligne['doctorant']->id || $libres->has($titulaire)) {
                    continue;
                }
                $refus[$index] = true;
                $nouveaux++;
            }
        } while ($nouveaux > 0);

        foreach (array_keys($refus) as $index) {
            $lignes[$index]['erreurs'][] = 'Ce matricule est déjà attribué à un autre dossier.';
        }

        return $lignes;
    }

    /**
     * Première valeur non vide de la ligne pour un champ, quel que soit l'intitulé de colonne utilisé.
     *
     * @param  array<string, string>  $brute
     */
    private function valeur(array $brute, string $champ): string
    {
        foreach ($brute as $entete => $valeur) {
            if ((AnalyserImportDoctorants::COLONNES[$entete] ?? null) === $champ && $valeur !== '') {
                return $valeur;
            }
        }

        return '';
    }
}
