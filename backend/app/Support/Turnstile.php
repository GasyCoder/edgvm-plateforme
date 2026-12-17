<?php

namespace App\Support;

use App\Enums\ResultatTurnstile;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Protection anti-robot Cloudflare Turnstile : chaque jeton envoyé par un formulaire est vérifié auprès de Cloudflare.
 * Inactive tant que les deux clés ne sont pas renseignées. La clé secrète ne quitte jamais le serveur.
 */
class Turnstile
{
    public const ADRESSE = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Nom du champ envoyé par les formulaires */
    public const CHAMP = 'turnstile';

    private const LONGUEUR_MAX = 2048;

    /** Erreurs qui viennent de Cloudflare ou de nos clés, pas du visiteur */
    private const ERREURS_SERVICE = ['missing-input-secret', 'invalid-input-secret', 'internal-error'];

    public static function actif(): bool
    {
        return filled(config('services.turnstile.cle_site')) && filled(config('services.turnstile.cle_secrete'));
    }

    /**
     * La connexion ne demande la vérification qu'après des échecs : un doctorant sur une liaison lente n'attend pas
     * Cloudflare à chaque essai. Elle est exigée après 3 échecs pour le même identifiant ou 10 depuis la même adresse IP
     * (un campus la partage ; 15 min), et pour tout le monde quand le site entier reçoit beaucoup d'échecs (attaque répartie sur des IP).
     */
    public static function exigePourConnexion(Request $request): bool
    {
        $seuil = (int) config('services.turnstile.connexion_apres_echecs', 3);
        if ($seuil <= 0) {
            return true;
        }

        return RateLimiter::attempts(self::cleEchecs('ip', (string) $request->ip())) >= max($seuil, (int) config('services.turnstile.connexion_apres_echecs_ip', 10))
            || RateLimiter::attempts(self::cleEchecs('saisie', self::saisie($request))) >= $seuil
            || RateLimiter::attempts(self::cleEchecs('site', '-')) >= (int) config('services.turnstile.connexion_alerte_globale', 30);
    }

    /** Connexion refusée : compte pour les prochaines demandes de vérification. */
    public static function noterEchecConnexion(Request $request): void
    {
        RateLimiter::hit(self::cleEchecs('ip', (string) $request->ip()), 900);
        RateLimiter::hit(self::cleEchecs('saisie', self::saisie($request)), 900);
        RateLimiter::hit(self::cleEchecs('site', '-'), 600);
    }

    /** Connexion réussie : l'identifiant repart de zéro (l'adresse IP, partagée sur un campus, garde ses échecs). */
    public static function oublierEchecsConnexion(Request $request): void
    {
        RateLimiter::clear(self::cleEchecs('saisie', self::saisie($request)));
    }

    private static function cleEchecs(string $portee, string $valeur): string
    {
        return "connexion-echecs|{$portee}|{$valeur}";
    }

    private static function saisie(Request $request): string
    {
        $saisie = $request->input('email');

        return hash('sha256', is_string($saisie) ? mb_strtolower(trim($saisie)) : '-');
    }

    /** Clé publique pour l'interface, ou null si la protection est inactive */
    public static function cleSite(): ?string
    {
        return self::actif() ? (string) config('services.turnstile.cle_site') : null;
    }

    /**
     * @param  string  $action  formulaire attendu : un jeton obtenu sur un autre formulaire est refusé
     */
    public static function verifier(mixed $jeton, string $action): ResultatTurnstile
    {
        if (! is_string($jeton) || $jeton === '' || strlen($jeton) > self::LONGUEUR_MAX) {
            return ResultatTurnstile::Absent;
        }

        $reponse = self::interroger($jeton);
        if ($reponse === null || ! is_bool($reponse->json('success'))) {
            JournalSecurite::noter('turnstile_indisponible', ['formulaire' => $action, 'statut' => $reponse?->status()], 'error');

            return ResultatTurnstile::Indisponible;
        }

        if (! $reponse->json('success')) {
            return self::refus((array) $reponse->json('error-codes', []), $action);
        }

        /* Les clés de test de Cloudflare ne renvoient ni le formulaire ni le site */
        if ($reponse->json('metadata.result_with_testing_key') === true) {
            return ResultatTurnstile::Valide;
        }

        return $reponse->json('action') === $action && in_array($reponse->json('hostname'), self::hotes(), true)
            ? ResultatTurnstile::Valide
            : ResultatTurnstile::Invalide;
    }

    /** Si Cloudflare ne répond pas, laisse-t-on passer ? (les limites de débit restent actives) */
    public static function accepteSiIndisponible(): bool
    {
        return config('services.turnstile.si_indisponible') !== 'refuser';
    }

    /**
     * Deux essais au plus, quelques secondes chacun. La même clé d'idempotence évite qu'un jeton déjà lu soit refusé au second.
     */
    private static function interroger(string $jeton): ?Response
    {
        try {
            return Http::asForm()->acceptJson()->connectTimeout(3)->timeout(5)
                ->retry(2, 200, throw: false)
                ->post(self::ADRESSE, [
                    'secret' => (string) config('services.turnstile.cle_secrete'),
                    'response' => $jeton,
                    'idempotency_key' => (string) Str::uuid(),
                ]);
        } catch (ConnectionException) {
            return null;
        }
    }

    /**
     * @param  array<int, string>  $erreurs
     */
    private static function refus(array $erreurs, string $action): ResultatTurnstile
    {
        if (array_intersect($erreurs, self::ERREURS_SERVICE) !== []) {
            JournalSecurite::noter('turnstile_indisponible', ['formulaire' => $action, 'erreurs' => $erreurs], 'error');

            return ResultatTurnstile::Indisponible;
        }

        return in_array('timeout-or-duplicate', $erreurs, true) ? ResultatTurnstile::Expire : ResultatTurnstile::Invalide;
    }

    /**
     * Sites depuis lesquels un jeton est accepté : l'adresse de la plateforme, et ceux ajoutés dans TURNSTILE_HOTES.
     *
     * @return array<int, string>
     */
    private static function hotes(): array
    {
        return collect([config('app.url'), config('app.frontend_url')])
            ->map(fn (?string $adresse) => parse_url((string) $adresse, PHP_URL_HOST))
            ->merge((array) config('services.turnstile.hotes'))
            ->filter()->values()->all();
    }
}
