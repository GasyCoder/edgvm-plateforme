<?php

namespace App\Support;

use App\Models\MembreEquipe;
use Illuminate\Support\Str;

/**
 * Directeur de thèse tel qu'écrit dans le dossier (texte libre, « Professeur Tit RASOANANDRASANA Emilienne »),
 * retrouvé dans le répertoire des membres d'équipe pour lui écrire.
 */
class DirecteurThese
{
    /** Titres et grades écrits devant le nom, ignorés pour comparer les personnes */
    public const TITRES = ['professeur', 'prof', 'pr', 'docteur', 'dr', 'hdr', 'titulaire', 'tit', 'maitre', 'conferences', 'de', 'monsieur', 'madame', 'mr', 'mme', 'emerite'];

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
     * Le membre d'équipe qui porte ce nom (titres, casse et accents ignorés), ou null.
     */
    public static function trouver(?string $directeur): ?MembreEquipe
    {
        $cle = self::cle((string) $directeur);

        if ($cle === '') {
            return null;
        }

        return MembreEquipe::query()->get()->first(fn (MembreEquipe $membre): bool => self::cle($membre->nom) === $cle);
    }

    /** Nom sans titre, en majuscules sans accents, mots triés : « RASOANANDRASANA Émilienne » = « Emilienne RASOANANDRASANA » */
    private static function cle(string $texte): string
    {
        $mots = collect(preg_split('/\s+/u', Str::squish($texte)) ?: [])
            ->map(fn (string $mot) => self::mot($mot))
            ->reject(fn (string $mot) => $mot === '' || in_array($mot, self::TITRES, true))
            ->sort()
            ->values();

        return mb_strtoupper($mots->implode(' '));
    }

    private static function mot(string $mot): string
    {
        return Str::lower(Str::ascii(trim($mot, ' .,;:')));
    }
}
