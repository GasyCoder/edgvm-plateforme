<?php

use App\Models\User;
use App\Support\Turnstile;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Réponse de Cloudflare à la vérification d'un jeton.
 *
 * @param  array<string, mixed>  $reponse
 */
function cloudflareRepond(array $reponse, int $statut = 200): void
{
    Http::fake([Turnstile::ADRESSE => Http::response($reponse, $statut)]);
}

/**
 * @return array<string, mixed>
 */
function identifiants(array $plus = []): array
{
    return ['email' => 'doc@edgvm.mg', 'password' => 'motdepasse123', ...$plus];
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.turnstile.cle_site' => 'cle-publique', 'services.turnstile.cle_secrete' => 'cle-tres-secrete']);
    /* La vérification elle-même : demandée dès le premier essai (la connexion ne la demande sinon qu'après des échecs) */
    config(['services.turnstile.connexion_apres_echecs' => 0]);
    User::factory()->create(['email' => 'doc@edgvm.mg', 'password' => 'motdepasse123']);
});

it('lets a person in when Cloudflare confirms the token', function (): void {
    cloudflareRepond(['success' => true, 'action' => 'connexion', 'hostname' => 'localhost']);

    depuisInterface()->postJson(route('connexion'), identifiants(['turnstile' => 'jeton-valide']))->assertOk();

    $this->assertAuthenticated();
    Http::assertSent(fn (Request $requete): bool => $requete['secret'] === 'cle-tres-secrete' && $requete['response'] === 'jeton-valide');
});

it('refuses a missing token without asking Cloudflare', function (mixed $jeton): void {
    Http::fake();

    depuisInterface()->postJson(route('connexion'), identifiants(['turnstile' => $jeton]))
        ->assertUnprocessable()->assertJsonPath('turnstile', 'absent')->assertJsonValidationErrors('turnstile');

    $this->assertGuest();
    Http::assertNothingSent();
})->with(['vide' => '', 'nul' => null, 'tableau' => [['x']], 'trop long' => str_repeat('a', 2049)]);

it('refuses an invalid token', function (): void {
    cloudflareRepond(['success' => false, 'error-codes' => ['invalid-input-response']]);

    depuisInterface()->postJson(route('connexion'), identifiants(['turnstile' => 'faux']))
        ->assertUnprocessable()->assertJsonPath('turnstile', 'invalide');
    $this->assertGuest();
});

it('says that an expired or already used token must be renewed', function (): void {
    cloudflareRepond(['success' => false, 'error-codes' => ['timeout-or-duplicate']]);

    depuisInterface()->postJson(route('connexion'), identifiants(['turnstile' => 'ancien']))
        ->assertUnprocessable()->assertJsonPath('turnstile', 'expire');
});

it('refuses a token made for another form or another site', function (array $reponse): void {
    cloudflareRepond(['success' => true, ...$reponse]);

    depuisInterface()->postJson(route('connexion'), identifiants(['turnstile' => 'jeton']))
        ->assertUnprocessable()->assertJsonPath('turnstile', 'invalide');
})->with([
    'autre formulaire' => [['action' => 'activation', 'hostname' => 'localhost']],
    'autre site' => [['action' => 'connexion', 'hostname' => 'pirate.example']],
]);

it('keeps the platform open when Cloudflare cannot answer', function (Closure $panne): void {
    $panne();

    depuisInterface()->postJson(route('connexion'), identifiants(['turnstile' => 'jeton']))->assertOk();
})->with([
    'réseau coupé' => [fn () => Http::fake([Turnstile::ADRESSE => fn () => throw new ConnectionException('délai dépassé')])],
    'erreur 500' => [fn () => cloudflareRepond([], 500)],
    'erreur interne' => [fn () => cloudflareRepond(['success' => false, 'error-codes' => ['internal-error']])],
    'clé secrète refusée' => [fn () => cloudflareRepond(['success' => false, 'error-codes' => ['invalid-input-secret']])],
]);

it('can refuse instead when Cloudflare cannot answer', function (): void {
    config(['services.turnstile.si_indisponible' => 'refuser']);
    cloudflareRepond([], 500);

    depuisInterface()->postJson(route('connexion'), identifiants(['turnstile' => 'jeton']))
        ->assertServiceUnavailable()->assertJsonPath('turnstile', 'indisponible');
    $this->assertGuest();
});

it('protects every public form that creates an access', function (string $route, array $corps): void {
    Http::fake();
    Notification::fake();

    depuisInterface()->postJson(route($route), $corps)->assertUnprocessable()->assertJsonPath('turnstile', 'absent');
    Notification::assertNothingSent();
})->with([
    'créer mon accès' => ['activation.demande', ['identifiant' => 'doc@edgvm.mg']],
    'mot de passe oublié' => ['mot-de-passe.oublie', ['email' => 'doc@edgvm.mg']],
    'nouveau mot de passe' => ['mot-de-passe.reinitialiser', ['token' => 'x', 'email' => 'doc@edgvm.mg', 'password' => 'NouveauMot2026', 'password_confirmation' => 'NouveauMot2026']],
]);

it('asks nothing while the keys are not set', function (?string $site, ?string $secrete): void {
    config(['services.turnstile.cle_site' => $site, 'services.turnstile.cle_secrete' => $secrete]);
    Http::fake();

    depuisInterface()->postJson(route('connexion'), identifiants())->assertOk();
    $this->getJson(route('application'))->assertOk()->assertJsonPath('data.turnstile', null);
    Http::assertNothingSent();
})->with(['aucune clé' => [null, null], 'sans clé secrète' => ['cle-publique', null], 'sans clé publique' => [null, 'cle-tres-secrete']]);

it('gives the public key to the interface, never the secret one', function (): void {
    $reponse = $this->getJson(route('application'))->assertOk()->assertJsonPath('data.turnstile', 'cle-publique');

    expect($reponse->getContent())->not->toContain('cle-tres-secrete');
});

it('asks for the check at login only after three failures for the same person', function (): void {
    config(['services.turnstile.connexion_apres_echecs' => 3]);
    User::query()->update(['derniere_connexion_le' => now()]);
    Http::fake();

    foreach ([false, false, true] as $annonce) {
        depuisInterface()->postJson(route('connexion'), identifiants(['password' => 'faux']))
            ->assertUnprocessable()->assertJsonPath('raison', 'mot_de_passe')->assertJsonPath('turnstile_requis', $annonce);
    }
    depuisInterface()->postJson(route('connexion'), identifiants())->assertUnprocessable()->assertJsonPath('turnstile', 'absent');
    /* Une autre personne derrière la même adresse IP (campus) n'est pas concernée */
    depuisInterface()->postJson(route('connexion'), identifiants(['email' => 'autre@edgvm.mg']))->assertJsonPath('raison', 'inconnu');

    $this->assertGuest();
    Http::assertNothingSent();
});

it('logs in without any check on the first try, and forgets the failures of the person who got in', function (): void {
    config(['services.turnstile.connexion_apres_echecs' => 3]);
    Http::fake();

    depuisInterface()->postJson(route('connexion'), identifiants(['password' => 'faux']))->assertUnprocessable();
    depuisInterface()->postJson(route('connexion'), identifiants())->assertOk();

    expect(RateLimiter::attempts('connexion-echecs|saisie|'.hash('sha256', 'doc@edgvm.mg')))->toBe(0);
    Http::assertNothingSent();
});

it('asks everybody for the check when the whole site receives many failures', function (): void {
    config(['services.turnstile.connexion_apres_echecs' => 3, 'services.turnstile.connexion_alerte_globale' => 2]);
    Http::fake();

    foreach (['10.0.0.1', '10.0.0.2'] as $ip) {
        depuisInterface()->withServerVariables(['REMOTE_ADDR' => $ip])->postJson(route('connexion'), identifiants(['email' => "robot{$ip}@x.mg"]))->assertJsonPath('raison', 'inconnu');
    }
    depuisInterface()->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])->postJson(route('connexion'), identifiants())->assertJsonPath('turnstile', 'absent');
});

it('asks for the check after ten failures from the same network address, whoever types', function (): void {
    config(['services.turnstile.connexion_apres_echecs' => 3]);
    Http::fake();

    foreach (range(1, 10) as $n) {
        depuisInterface()->postJson(route('connexion'), identifiants(['email' => "personne{$n}@edgvm.mg"]))->assertJsonPath('raison', 'inconnu');
    }
    depuisInterface()->postJson(route('connexion'), identifiants())->assertJsonPath('turnstile', 'absent');
});
