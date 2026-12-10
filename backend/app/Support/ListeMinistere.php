<?php

namespace App\Support;

use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Models\AnneeUniversitaire;
use App\Models\Inscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Liste des étudiants pour le Ministère, au format du canevas : une feuille par niveau et par équipe d'accueil,
 * en-tête du Ministère (lignes 2 à 12), titres des colonnes (ligne 14), codes (ligne 15), doctorants à partir de la ligne 16.
 * Les colonnes ont les mêmes lettres que le canevas (A : nom et prénoms, B : nom, ... T : adresse mail).
 */
class ListeMinistere
{
    public const COLONNES = [
        'NOM ET PRENOMS', 'NOM', 'PRENOMS', 'SEXE', 'DATE DE NAISSANCE', 'Nom et prénom de mère', 'CIN', 'DATE DE DELIVRANCE',
        'Lieu de délivrance', 'NATIONALITÉ', 'ANNÉE D’OBTENTION DU BACC', 'SÉRIE DU BACC', 'CODE DE REDOUBLEMENT', 'BOURSIER',
        'TAUX DE BOURSE', 'DATE DE DEPÔT DU DEMANDE DE BOURSE', 'REFERENCE DEMANDE DE BOURSE', 'ADRESSE EXACTE', 'NUMERO TELEPHONE', 'ADRESSE MAIL',
    ];

    /** Ligne des codes du canevas, colonne A à U */
    public const CODES = [
        '', '', '[ 1 ]', '[ 2 ]', '[ 3 ]', '[ 4 ]', 'Complement Nom', '[ 5 ]', '', '', '[ 6 ]', '[ 7 ]', '[ 8 ]', '[ 9 ]', '[ 10 ]', '[ 11 ]',
        '', '', '[ 12 ]', '[ 13 ] Unicité à respecter', '[ 14 ] Unicité à respecter',
    ];

    public const SEMESTRES = ['D1' => 'S11 et S12', 'D2' => 'S13 et S14', 'D3' => 'S15 et S16'];

    /** Première ligne des doctorants */
    public const PREMIERE_LIGNE = 16;

    /**
     * @return array<int, array{nom: string, lignes: array<int, array<int, mixed>>, entete: int, gras: array<int, int>, milliers: bool}>
     */
    public static function feuilles(AnneeUniversitaire $annee): array
    {
        $inscriptions = Inscription::query()
            ->with(['doctorant.user', 'doctorant.equipeAccueil'])
            ->where('annee_universitaire_id', $annee->id)
            ->where('statut', '!=', StatutInscription::Annulee->value)
            ->whereHas('doctorant', fn (Builder $requete) => $requete->where('statut', '!=', StatutDoctorant::Candidat->value))
            ->get();

        if ($inscriptions->isEmpty()) {
            return [['nom' => 'Aucun doctorant', 'lignes' => [1 => ["Aucun doctorant inscrit en {$annee->libelle}."]], 'entete' => 1, 'gras' => [], 'milliers' => false]];
        }

        return $inscriptions
            ->groupBy(fn (Inscription $inscription) => ($inscription->doctorant->equipeAccueil->sigle ?? 'Sans équipe').'|'.$inscription->niveau->value)
            ->sortKeys(SORT_NATURAL)
            ->map(fn (Collection $groupe) => self::feuille($annee, $groupe))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Inscription>  $inscriptions
     * @return array{nom: string, lignes: array<int, array<int, mixed>>, entete: int, gras: array<int, int>, milliers: bool}
     */
    private static function feuille(AnneeUniversitaire $annee, Collection $inscriptions): array
    {
        $premiere = $inscriptions->first();
        $niveau = $premiere->niveau;
        $equipe = $premiere->doctorant->equipeAccueil;
        $ecole = ReglagesApplication::texte('ecole.nom');

        $lignes = [
            2 => ['', ReglagesApplication::texte('ecole.ministere')],
            4 => ['', "LISTE DES ÉTUDIANTS AU TITRE DE L'ANNEE {$annee->libelle}"],
            5 => ['', 'Université  / Ecole / Institut :', ReglagesApplication::texte('ecole.universite').' / '.$ecole],
            6 => ['', 'Localisation : ', ReglagesApplication::texte('ministere.localisation')],
            7 => ['', 'Institution :', $ecole],
            8 => ['', 'Domaine :', ReglagesApplication::texte('ministere.domaine')],
            9 => ['', 'Mention :', ReglagesApplication::texte('ministere.mention')],
            10 => ['', 'Parcours :', $equipe?->nom ?? ''],
            11 => ['', 'Type de formation :', ReglagesApplication::texte('ministere.type_formation')],
            12 => ['', 'Semestre : ', self::SEMESTRES[$niveau->value] ?? ''],
            14 => self::COLONNES,
            15 => self::CODES,
        ];

        $numero = self::PREMIERE_LIGNE;
        foreach ($inscriptions->sortBy(fn (Inscription $inscription) => mb_strtoupper($inscription->doctorant->nom.' '.$inscription->doctorant->prenoms)) as $inscription) {
            $lignes[$numero++] = self::ligne($inscription);
        }

        return [
            'nom' => $niveau->value.' - '.($equipe->sigle ?? 'Sans équipe'),
            'lignes' => $lignes,
            'entete' => 14,
            'gras' => [2, 4, 15],
            'milliers' => false,
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private static function ligne(Inscription $inscription): array
    {
        $doctorant = $inscription->doctorant;
        $nom = mb_strtoupper($doctorant->nom);

        return [
            trim($nom.' '.$doctorant->prenoms),
            $nom,
            (string) $doctorant->prenoms,
            (string) $doctorant->genre,
            $doctorant->date_naissance?->format('d/m/Y') ?? '',
            (string) $doctorant->nom_mere,
            (string) $doctorant->numero_piece,
            $doctorant->piece_delivree_le?->format('d/m/Y') ?? '',
            (string) $doctorant->piece_delivree_a,
            (string) $doctorant->nationalite,
            $doctorant->bac_annee,
            (string) $doctorant->bac_serie,
            $inscription->code_redoublement?->libelle() ?? '',
            $doctorant->est_boursier ? 'OUI' : 'NON',
            $doctorant->taux_bourse === null ? null : ($doctorant->taux_bourse === 0 ? 0 : $doctorant->taux_bourse / 100),
            $doctorant->bourse_demandee_le?->format('d/m/Y') ?? '',
            (string) $doctorant->bourse_reference,
            (string) $doctorant->adresse,
            (string) $doctorant->user?->telephone,
            (string) $doctorant->user?->email,
        ];
    }
}
