<?php

namespace App\Support;

use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Models\Doctorant;
use App\Models\Inscription;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Carte de doctorat (17 x 10 cm), d'après le modèle papier de l'École : planche A4 de deux cartes en taille réelle
 * avec repères de découpe, ou une carte par page au format de la carte.
 * Textes, directeur et logos viennent de Paramètres > Application : en-tête, photo et identité, numéro d'inscription
 * et QR code de vérification, années de thèse à viser chaque année.
 */
class CarteDoctorat
{
    /** Largeur et hauteur de la carte en points (1 cm = 28,3465 pt) */
    public const FORMAT = [0, 0, 481.89, 283.46];

    /** Position de chaque carte sur la feuille A4, en centimètres depuis le haut et la gauche */
    private const PLANCHE = [[4.35, 2], [15.35, 2]];

    /**
     * Présentations de l'identité, de la plus grande à la plus serrée : taille des valeurs (points) et nombre de lignes
     * qui tiennent à côté de la photo.
     */
    private const PRESENTATIONS = ['aere' => [9.2, 5], 'serre' => [7.6, 7], 'dense' => [6.2, 9]];

    /** Largeur de la colonne d'identité, en points */
    private const LARGEUR_IDENTITE = 150;

    /**
     * @param  Collection<int, Doctorant>  $doctorants
     */
    public static function generer(Collection $doctorants, bool $planche = true): string
    {
        return Pdf::loadHTML(self::html($doctorants, $planche))
            ->setPaper($planche ? 'a4' : self::FORMAT)
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica'])
            ->output();
    }

    /**
     * @param  Collection<int, Doctorant>  $doctorants
     */
    public static function html(Collection $doctorants, bool $planche = true): string
    {
        @set_time_limit(300);
        (new EloquentCollection($doctorants->all()))->loadMissing(['inscriptions.anneeUniversitaire']);

        return view('cartes.carte', [
            'planche' => $planche,
            'positions' => $planche ? self::PLANCHE : [[0, 0]],
            'cartes' => $doctorants->map(fn (Doctorant $doctorant) => [
                'doctorant' => $doctorant,
                'photo' => PhotoDoctorant::dataUri($doctorant),
                'identite' => $identite = self::identite($doctorant),
                'presentation' => self::presentation($identite),
                'annees' => self::anneesDeThese($doctorant),
                'qr' => CodeQr::image(self::adresseVerification($doctorant)),
            ]),
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
            'ministere' => ReglagesApplication::texte('ecole.ministere'),
            'arrete' => ReglagesApplication::texte('ecole.arrete'),
            'universite' => ReglagesApplication::texte('ecole.universite'),
            'ecole' => ReglagesApplication::texte('ecole.nom'),
            'directeur' => ReglagesApplication::directeurAvecGrade(),
        ])->render();
    }

    /** Adresse du QR code : la page publique de vérification de cette carte. */
    public static function adresseVerification(Doctorant $doctorant): string
    {
        return rtrim((string) config('app.url'), '/').'/verifier/carte/'.$doctorant->codeCarte();
    }

    /**
     * Ce que dit la page de vérification. La raison d'un refus (suspension, abandon) n'est jamais donnée.
     *
     * @return array{titre: string, classe: string, explication: ?string, annee: ?string}
     */
    public static function etat(Doctorant $doctorant): array
    {
        $inscription = $doctorant->inscriptionCourante;
        $inscrit = $inscription?->statut === StatutInscription::Validee;

        return match (true) {
            $doctorant->statut === StatutDoctorant::Diplome => ['titre' => 'Doctorat terminé', 'classe' => 'attention', 'explication' => "Cette carte n'est plus en usage : son titulaire a terminé son doctorat.", 'annee' => null],
            $doctorant->statut !== StatutDoctorant::Actif => ['titre' => 'Carte non valide', 'classe' => 'annule', 'explication' => "Cette carte ne prouve pas une inscription à l'École.", 'annee' => null],
            ! $inscrit => ['titre' => 'Inscription non confirmée', 'classe' => 'attention', 'explication' => "Cette carte vient bien de l'École, mais aucune inscription n'est validée pour l'année en cours.", 'annee' => null],
            default => ['titre' => 'Carte valide', 'classe' => 'valide', 'explication' => null, 'annee' => $inscription->anneeUniversitaire->libelle],
        };
    }

    /**
     * Lignes d'identité imprimées à côté de la photo.
     *
     * @return array<string, string>
     */
    private static function identite(Doctorant $doctorant): array
    {
        return [
            'Nom' => mb_strtoupper((string) $doctorant->nom),
            'Prénoms' => (string) $doctorant->prenoms,
            'Date et lieu de naissance' => implode(', ', array_filter([$doctorant->date_naissance?->format('d/m/Y'), $doctorant->lieu_naissance])),
            'Adresse' => (string) $doctorant->adresse,
        ];
    }

    /**
     * La présentation la plus grande où toute l'identité tient à côté de la photo.
     *
     * @param  array<string, string>  $identite
     */
    private static function presentation(array $identite): string
    {
        foreach (self::PRESENTATIONS as $nom => [$taille, $lignes]) {
            $besoin = collect($identite)->sum(fn (string $valeur) => max(1, (int) ceil(
                mb_strlen($valeur) * $taille * ($valeur === mb_strtoupper($valeur) ? 0.72 : 0.58) / self::LARGEUR_IDENTITE
            )));
            if ($besoin <= $lignes) {
                return $nom;
            }
        }

        return array_key_last(self::PRESENTATIONS);
    }

    /**
     * Les trois années de thèse : celles des inscriptions D1, D2, D3 quand elles existent,
     * sinon déduites de l'année connue la plus proche (D1 en 2025-2026 donne D2 en 2026-2027).
     *
     * @return array<int, array{rang: string, annee: ?string}>
     */
    public static function anneesDeThese(Doctorant $doctorant): array
    {
        $doctorant->loadMissing(['inscriptions.anneeUniversitaire']);
        $parRang = $doctorant->inscriptions
            ->filter(fn (Inscription $inscription) => ! $inscription->est_derogation && $inscription->statut !== StatutInscription::Annulee && $inscription->anneeUniversitaire)
            ->mapWithKeys(fn (Inscription $inscription) => [(int) substr($inscription->niveau->value, 1) => $inscription->anneeUniversitaire]);

        $reference = $parRang->sortKeys()->map(fn ($annee, int $rang) => $annee->debut->year - ($rang - 1))->first();

        return collect([1 => '1ère', 2 => '2ème', 3 => '3ème'])->map(fn (string $libelle, int $rang) => [
            'rang' => $libelle,
            'annee' => $parRang->get($rang)?->libelle
                ?? ($reference !== null ? ($reference + $rang - 1).'-'.($reference + $rang) : null),
        ])->values()->all();
    }
}
