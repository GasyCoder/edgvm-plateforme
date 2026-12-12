<?php

namespace App\Actions;

use App\Enums\FonctionMembre;
use App\Models\EquipeAccueil;
use App\Models\MembreEquipe;
use App\Support\DirecteurThese;
use App\Support\FichierCsv;
use App\Support\Telephone;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Lit un fichier d'import de membres d'équipe et prépare chaque ligne : création, ou mise à jour de la personne
 * qui a déjà cette adresse e-mail, sinon de celle qui porte ce nom (titre, casse, accents et ordre des mots ignorés).
 * Deux personnes du même nom restent distinctes quand leurs e-mails et leurs équipes diffèrent.
 * Une colonne vide ne remplace rien lors d'une mise à jour ; à la création, la fonction par défaut est « membre ».
 */
class AnalyserImportMembresEquipe
{
    public const MAX_LIGNES = 1000;

    /** Colonnes reconnues : en-tête normalisé => champ */
    public const COLONNES = [
        'grade' => 'titre', 'titre' => 'titre',
        'nom_complet' => 'nom', 'nom' => 'nom', 'nom_et_prenoms' => 'nom', 'nom_et_prenom' => 'nom',
        'fonction' => 'fonction',
        'equipe' => 'equipe', 'equipe_d_accueil' => 'equipe', 'ead' => 'equipe',
        'specialite' => 'specialite',
        'etablissement' => 'etablissement',
        'e_mail' => 'email', 'email' => 'email', 'mail' => 'email', 'adresse_e_mail' => 'email',
        'telephone' => 'telephone', 'tel' => 'telephone', 'contact' => 'telephone',
    ];

    public const ENTETES_MODELE = ['Grade', 'Nom complet', 'Fonction', 'Équipe', 'Spécialité', 'Établissement', 'E-mail', 'Téléphone'];

    /**
     * @return array{lignes: array<int, array{ligne: int, donnees: array<string, mixed>, existant: ?MembreEquipe, erreurs: array<int, string>, libelle: string}>, erreur_fichier: ?string}
     */
    public function __invoke(string $chemin): array
    {
        $lignes = FichierCsv::lire($chemin);

        if ($lignes === []) {
            return ['lignes' => [], 'erreur_fichier' => 'Le fichier est vide ou ne contient que la ligne des titres.'];
        }

        $champs = array_filter(array_map(fn (string $entete) => self::COLONNES[$entete] ?? null, array_keys(reset($lignes))));

        if (! in_array('nom', $champs, true)) {
            return ['lignes' => [], 'erreur_fichier' => 'Colonne obligatoire absente : « Nom complet ». Partez du modèle d\'import.'];
        }

        if (count($lignes) > self::MAX_LIGNES) {
            return ['lignes' => [], 'erreur_fichier' => 'Le fichier dépasse '.self::MAX_LIGNES.' lignes : découpez-le en plusieurs fichiers.'];
        }

        $equipes = EquipeAccueil::query()->get(['id', 'sigle'])->mapWithKeys(fn (EquipeAccueil $equipe) => [self::cleSigle($equipe->sigle) => $equipe->id]);
        $membres = MembreEquipe::query()->get();
        $parNom = $membres->groupBy(fn (MembreEquipe $membre) => DirecteurThese::cle($membre->nom));
        $parEmail = $membres->filter(fn (MembreEquipe $membre) => filled($membre->email))->keyBy(fn (MembreEquipe $membre) => mb_strtolower($membre->email));
        $vus = [];
        $resultat = [];

        foreach ($lignes as $numero => $brute) {
            $valeurs = [];
            foreach ($brute as $entete => $valeur) {
                if (isset(self::COLONNES[$entete]) && $valeur !== '') {
                    $valeurs[self::COLONNES[$entete]] ??= $valeur;
                }
            }

            $erreurs = [];
            $equipeId = null;
            if (isset($valeurs['equipe'])) {
                $equipeId = $equipes[self::cleSigle($valeurs['equipe'])] ?? null;
                if ($equipeId === null) {
                    $erreurs[] = "Équipe inconnue : « {$valeurs['equipe']} ». Indiquez le sigle (EAD 1...) ou laissez vide pour une personne extérieure.";
                }
            }

            $fonction = isset($valeurs['fonction']) ? self::fonction($valeurs['fonction']) : null;
            if (isset($valeurs['fonction']) && $fonction === null) {
                $erreurs[] = "Fonction non reconnue : « {$valeurs['fonction']} ». Valeurs possibles : Responsable, Encadrant, Membre.";
            }

            $donnees = [
                'equipe_accueil_id' => $equipeId,
                'titre' => isset($valeurs['titre']) ? Str::squish($valeurs['titre']) : null,
                'nom' => isset($valeurs['nom']) ? Str::squish($valeurs['nom']) : null,
                'fonction' => $fonction?->value,
                'specialite' => isset($valeurs['specialite']) ? Str::squish($valeurs['specialite']) : null,
                'etablissement' => isset($valeurs['etablissement']) ? Str::squish($valeurs['etablissement']) : null,
                'email' => isset($valeurs['email']) ? mb_strtolower(trim($valeurs['email'])) : null,
                'telephone' => isset($valeurs['telephone']) ? Telephone::normaliser($valeurs['telephone']) : null,
            ];

            $validation = Validator::make($donnees, [
                'nom' => ['required', 'string', 'max:255'],
                'titre' => ['nullable', 'string', 'max:120'],
                'specialite' => ['nullable', 'string', 'max:255'],
                'etablissement' => ['nullable', 'string', 'max:255'],
                'email' => ['nullable', 'email', 'max:190'],
                'telephone' => ['nullable', 'string', 'regex:'.Telephone::FORMAT],
            ], [
                'nom.required' => 'Nom complet manquant.',
                'email.email' => 'Adresse e-mail non valide.',
                'telephone.regex' => 'Numéro de téléphone non reconnu. Exemple : 034 12 345 67.',
            ]);
            array_push($erreurs, ...$validation->errors()->all());

            $existant = null;
            if ($erreurs === []) {
                $existant = $parEmail[$donnees['email'] ?? ''] ?? null;

                if ($existant === null) {
                    $homonymes = self::homonymes($parNom[DirecteurThese::cle($donnees['nom'])] ?? collect(), $donnees);
                    $existant = $homonymes->count() === 1 ? $homonymes->first() : null;

                    if ($homonymes->count() > 1) {
                        $erreurs[] = 'Plusieurs personnes portent ce nom : indiquez son adresse e-mail ou son équipe.';
                    } elseif ($existant !== null) {
                        $donnees['nom'] = $existant->nom;
                    }
                }
            }

            $double = collect($vus)->first(fn (array $vu) => self::memePersonne($vu, $donnees, $existant));
            if ($double !== null) {
                $erreurs[] = "Même personne que la ligne {$double['ligne']}.";
            }
            if ($erreurs === []) {
                $vus[] = ['ligne' => $numero, 'id' => $existant?->id, ...Arr::only($donnees, ['nom', 'email', 'equipe_accueil_id'])];
            }

            $resultat[] = [
                'ligne' => $numero,
                'donnees' => $donnees,
                'existant' => $erreurs === [] ? $existant : null,
                'erreurs' => $erreurs,
                'libelle' => trim(($donnees['titre'] ? $donnees['titre'].' ' : '').($donnees['nom'] ?? '')) ?: '(sans nom)',
            ];
        }

        return ['lignes' => $resultat, 'erreur_fichier' => null];
    }

    /**
     * Parmi les personnes de ce nom, celles qui peuvent être la ligne du fichier ; celles de la même équipe passent devant.
     *
     * @param  Collection<int, MembreEquipe>  $candidats
     * @param  array<string, mixed>  $donnees
     * @return Collection<int, MembreEquipe>
     */
    private static function homonymes(Collection $candidats, array $donnees): Collection
    {
        $possibles = $candidats->filter(fn (MembreEquipe $membre) => self::compatibles($membre->only(['email', 'equipe_accueil_id']), $donnees));
        $memeEquipe = $possibles->where('equipe_accueil_id', $donnees['equipe_accueil_id']);

        return $memeEquipe->isNotEmpty() ? $memeEquipe : $possibles;
    }

    /**
     * Une ligne déjà lue du fichier désigne la même personne.
     *
     * @param  array{ligne: int, id: ?int, nom: ?string, email: ?string, equipe_accueil_id: ?int}  $vu
     * @param  array<string, mixed>  $donnees
     */
    private static function memePersonne(array $vu, array $donnees, ?MembreEquipe $existant): bool
    {
        if ($donnees['email'] !== null && $vu['email'] === $donnees['email']) {
            return true;
        }

        if ($vu['id'] !== null && $existant !== null) {
            return $vu['id'] === $existant->id;
        }

        $cle = DirecteurThese::cle((string) $donnees['nom']);

        return $cle !== '' && DirecteurThese::cle((string) $vu['nom']) === $cle && self::compatibles($vu, $donnees);
    }

    /**
     * Même nom : c'est la même personne s'il manque un e-mail d'un côté, ou si l'équipe est la même (adresse changée).
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private static function compatibles(array $a, array $b): bool
    {
        return blank($a['email']) || blank($b['email']) || $a['equipe_accueil_id'] === $b['equipe_accueil_id'];
    }

    private static function fonction(string $valeur): ?FonctionMembre
    {
        $cle = Str::of($valeur)->ascii()->lower()->toString();

        return match (true) {
            str_contains($cle, 'responsable') => FonctionMembre::Responsable,
            str_contains($cle, 'encadr'), str_contains($cle, 'directeur') => FonctionMembre::Encadrant,
            str_contains($cle, 'membre') => FonctionMembre::Membre,
            default => null,
        };
    }

    private static function cleSigle(string $sigle): string
    {
        return Str::of($sigle)->ascii()->upper()->replaceMatches('/[^A-Z0-9]/', '')->toString();
    }
}
