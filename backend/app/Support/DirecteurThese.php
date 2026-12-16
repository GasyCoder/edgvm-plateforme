<?php

namespace App\Support;

use App\Models\MembreEquipe;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Directeur de thèse tel qu'écrit dans le dossier (texte libre, « Professeur Tit RASOANANDRASANA Emilienne »),
 * retrouvé dans le répertoire des membres d'équipe pour lui écrire.
 */
class DirecteurThese
{
    /** Titres et grades écrits devant le nom, ignorés pour comparer les personnes */
    public const TITRES = ['professeure', 'professeur', 'prof', 'pr', 'docteure', 'docteur', 'dr', 'hdr', 'titulaire', 'tit', 'maitre', 'conferences', 'de', 'mcf', 'associe', 'associee',
        'monsieur', 'madame', 'mr', 'mme', 'emerite', 'ingenieur', 'ing'];

    /**
     * Titre (mots de titre en tête) et nom.
     *
     * @return array{titre: ?string, nom: string}
     */
    public static function decouper(string $directeur): array
    {
        $mots = preg_split('/\s+/u', Str::squish($directeur)) ?: [];
        $titre = [];

        while ($mots !== [] && in_array(self::mot($mots[0]), self::TITRES, true)) {
            $titre[] = array_shift($mots);
        }

        return ['titre' => $titre === [] ? null : implode(' ', $titre), 'nom' => implode(' ', $mots)];
    }

    /**
     * Le membre d'équipe qui porte ce nom (titres, casse, accents et ordre des mots ignorés), ou null.
     * À défaut du nom exact, un nom avec un prénom en plus ou en moins (« ROUKIA Djoudi » pour la fiche « Pr ROUKIA »)
     * est reconnu s'il ne désigne qu'une seule personne du répertoire et que le nom de famille y figure.
     *
     * @param  Collection<int, MembreEquipe>|null  $membres  répertoire déjà lu (sinon il est lu ici)
     */
    public static function trouver(?string $directeur, ?Collection $membres = null): ?MembreEquipe
    {
        $mots = self::mots((string) $directeur);

        if ($mots === []) {
            return null;
        }

        $membres ??= MembreEquipe::query()->orderBy('id')->get();
        $cle = implode(' ', $mots);
        $exact = $membres->first(fn (MembreEquipe $membre): bool => implode(' ', self::mots($membre->nom)) === $cle);

        if ($exact !== null) {
            return $exact;
        }

        $proches = $membres->filter(function (MembreEquipe $membre) use ($mots): bool {
            $siens = self::mots($membre->nom);
            $famille = self::mots(Str::before(Str::squish($membre->nom), ' '));

            return $siens !== [] && $famille !== [] && array_diff($famille, $mots) === []
                && (array_diff($siens, $mots) === [] || array_diff($mots, $siens) === []);
        });

        return $proches->count() === 1 ? $proches->first() : null;
    }

    /**
     * Nom à imprimer : celui du répertoire des membres d'équipe, avec son grade, sinon le nom tel qu'écrit dans le dossier.
     *
     * @param  Collection<int, MembreEquipe>|null  $membres
     */
    public static function nomOfficiel(?string $directeur, ?Collection $membres = null): ?string
    {
        $saisi = Str::squish((string) $directeur);

        if ($saisi === '') {
            return null;
        }

        return self::trouver($saisi, $membres)?->nomAvecTitre() ?? $saisi;
    }

    /**
     * Personne publiée sur le site vitrine : nom et grade du répertoire des membres d'équipe, sinon le nom tel qu'écrit dans le dossier.
     *
     * @param  Collection<int, MembreEquipe>  $membres
     * @return array{nom: string, titre: ?string}|null
     */
    public static function publier(?string $directeur, Collection $membres): ?array
    {
        $saisi = Str::squish((string) $directeur);
        if ($saisi === '') {
            return null;
        }
        $membre = self::trouver($saisi, $membres);

        return $membre ? ['nom' => $membre->nom, 'titre' => $membre->titre ?: null] : ['nom' => $saisi, 'titre' => null];
    }

    /** Nom sans titre, en majuscules sans accents, mots triés : « RASOANANDRASANA Émilienne » = « Emilienne RASOANANDRASANA » */
    public static function cle(string $texte): string
    {
        return mb_strtoupper(implode(' ', self::mots($texte)));
    }

    /**
     * Mots du nom, sans titre, en minuscules sans accents, triés (« Jean-Baptiste » = « Jean Baptiste »).
     *
     * @return array<int, string>
     */
    private static function mots(string $texte): array
    {
        return collect(preg_split('/[\s.,;:()-]+/u', Str::squish($texte)) ?: [])
            ->map(fn (string $mot) => self::mot($mot))
            ->reject(fn (string $mot) => $mot === '' || in_array($mot, self::TITRES, true))
            ->sort()
            ->values()
            ->all();
    }

    private static function mot(string $mot): string
    {
        return Str::lower(Str::ascii(trim($mot, ' .,;:')));
    }
}
