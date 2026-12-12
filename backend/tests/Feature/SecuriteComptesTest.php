<?php

use App\Models\Doctorant;
use App\Models\User;
use App\Notifications\CodeActivation;
use App\Support\JournalSecurite;
use App\Support\LienTelechargement;
use App\Support\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

/** Session ouverte sur un autre appareil. */
function sessionAilleurs(User $user, string $id): void
{
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '203.0.113.5', 'user_agent' => 'test', 'payload' => '', 'last_activity' => now()->getTimestamp()]);
}

/** Message du journal de sécurité attendu, avec son contexte. */
function journalAttendu(string $evenement, ?Closure $verifier = null): void
{
    Log::shouldHaveReceived('log')->withArgs(fn (string $niveau, string $message, array $contexte = []): bool => $message === $evenement && ($verifier === null || $verifier($contexte)))->atLeast()->once();
}

function espionnerJournal(): void
{
    Log::spy();
    Log::shouldReceive('channel')->with(JournalSecurite::CANAL)->andReturnSelf();
}

it('closes the access of an account as soon as it is disabled', function (): void {
    $doctorant = Doctorant::factory()->create();
    $this->actingAs($doctorant->user)->getJson(route('moi'))->assertOk();

    $doctorant->user->forceFill(['actif' => false])->save();

    depuisInterface()->getJson(route('moi'))->assertUnauthorized();
    $this->assertGuest('web');
});

it('closes the downloads of a disabled account too', function (): void {
    $doctorant = Doctorant::factory()->create();
    $this->actingAs($doctorant->user);
    $doctorant->user->forceFill(['actif' => false])->save();

    $this->get(route('doctorants.photo', $doctorant))->assertRedirect('/connexion');
});

it('closes the sessions of an account when it is disabled or its role changes', function (array $changement): void {
    config(['session.driver' => 'database']);
    $compte = User::factory()->membreEad()->create(['remember_token' => 'ancien-jeton']);
    $autre = User::factory()->membreEad()->create();
    sessionAilleurs($compte, 'a-fermer');
    sessionAilleurs($autre, 'a-garder');

    $this->actingAs(superAdmin())->putJson(route('comptes.update', $compte), [
        'name' => $compte->name, 'email' => $compte->email, 'role' => 'membre_ead', 'actif' => true, 'equipes' => $compte->idsEquipesSuivies(), ...$changement,
    ])->assertOk();

    expect(DB::table('sessions')->pluck('id')->all())->toContain('a-garder')->not->toContain('a-fermer')
        ->and($compte->fresh()->remember_token)->not->toBe('ancien-jeton');
})->with(['désactivé' => [['actif' => false]], 'nouveau rôle' => [['role' => 'super_admin']]]);

it('keeps the sessions when only the name of an account changes', function (): void {
    config(['session.driver' => 'database']);
    $compte = User::factory()->membreEad()->create();
    sessionAilleurs($compte, 'a-garder');

    $this->actingAs(superAdmin())->putJson(route('comptes.update', $compte), [
        'name' => 'Pr NOUVEAU Nom', 'email' => $compte->email, 'role' => 'membre_ead', 'actif' => true, 'equipes' => $compte->idsEquipesSuivies(),
    ])->assertOk();

    expect(DB::table('sessions')->where('id', 'a-garder')->exists())->toBeTrue();
});

it('closes the other sessions when the password changes or is reset', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->create(['email' => 'doc@edgvm.mg', 'password' => 'ancienMot2025', 'derniere_connexion_le' => now()]);
    sessionAilleurs($user, 'telephone-perdu');

    $this->actingAs($user)->putJson(route('moi.mot-de-passe'), ['mot_de_passe_actuel' => 'ancienMot2025', 'password' => 'NouveauMot2026', 'password_confirmation' => 'NouveauMot2026'])->assertOk();
    expect(DB::table('sessions')->where('id', 'telephone-perdu')->exists())->toBeFalse();

    sessionAilleurs($user, 'session-volee');
    $jeton = Password::broker('users')->createToken($user);
    $this->postJson(route('mot-de-passe.reinitialiser'), ['token' => $jeton, 'email' => 'doc@edgvm.mg', 'password' => 'EncoreUnMot2026', 'password_confirmation' => 'EncoreUnMot2026'])->assertOk();
    expect(DB::table('sessions')->where('id', 'session-volee')->exists())->toBeFalse();
});

it('gives the same answer for an unknown address and for a wrong reset link', function (): void {
    User::factory()->create(['email' => 'doc@edgvm.mg', 'derniere_connexion_le' => now()]);
    $corps = ['token' => 'faux', 'password' => 'NouveauMot2026', 'password_confirmation' => 'NouveauMot2026'];

    $connu = $this->postJson(route('mot-de-passe.reinitialiser'), [...$corps, 'email' => 'doc@edgvm.mg'])->assertUnprocessable();
    $inconnu = $this->postJson(route('mot-de-passe.reinitialiser'), [...$corps, 'email' => 'inconnu@edgvm.mg'])->assertUnprocessable();

    expect($inconnu->json())->toBe($connu->json());
});

it('limits the attempts on one account, even from several addresses', function (): void {
    User::factory()->create(['email' => 'doc@edgvm.mg', 'password' => 'motdepasse123']);

    foreach (range(1, 100) as $essai) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.$essai]);
        depuisInterface()->postJson(route('connexion'), ['email' => 'doc@edgvm.mg', 'password' => 'faux'])->assertUnprocessable();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.200']);
    depuisInterface()->postJson(route('connexion'), ['email' => 'doc@edgvm.mg', 'password' => 'faux'])->assertTooManyRequests();
});

it('lets many people of the same network log in within a minute', function (): void {
    $comptes = User::factory()->count(20)->create(['password' => 'motdepasse123']);

    foreach ($comptes as $compte) {
        depuisInterface()->postJson(route('connexion'), ['email' => $compte->email, 'password' => 'motdepasse123'])->assertOk();
    }
});

it('does not count the activation codes as login attempts', function (): void {
    foreach (range(1, 8) as $essai) {
        $this->postJson(route('activation.verifier'), ['demande' => fake()->uuid(), 'code' => '1234'])->assertUnprocessable();
    }

    depuisInterface()->postJson(route('connexion'), ['email' => 'x@edgvm.mg', 'password' => 'faux'])->assertUnprocessable();
});

it('limits the two-factor codes tried on one account, even after a new password step', function (): void {
    $user = User::factory()->create(['email' => 'doc@edgvm.mg', 'password' => 'motdepasse123']);
    $user->forceFill(['deux_facteurs_secret' => Totp::nouveauSecret(), 'deux_facteurs_active_le' => now()])->save();

    foreach (range(1, 4) as $tour) {
        depuisInterface()->postJson(route('connexion'), ['email' => 'doc@edgvm.mg', 'password' => 'motdepasse123'])->assertOk();
        foreach (range(1, 5) as $essai) {
            depuisInterface()->postJson(route('connexion.deux-facteurs'), ['code' => '000000'])->assertUnprocessable();
        }
        $this->travel(61)->seconds();
    }

    depuisInterface()->postJson(route('connexion'), ['email' => 'doc@edgvm.mg', 'password' => 'motdepasse123'])->assertOk();
    depuisInterface()->postJson(route('connexion.deux-facteurs'), ['code' => '000000'])->assertTooManyRequests();
});

it('limits the activation codes tried on one account, even with new requests', function (): void {
    Notification::fake();
    $user = User::factory()->membreEad()->create();

    foreach (range(1, 4) as $tour) {
        $demande = $this->postJson(route('activation.demande'), ['identifiant' => $user->email])->assertCreated()->json('data.demande');
        $bon = Notification::sent($user, CodeActivation::class)->last()->code;
        foreach (range(1, 5) as $essai) {
            $this->postJson(route('activation.verifier'), ['demande' => $demande, 'code' => $bon === '0000' ? '1111' : '0000'])->assertUnprocessable();
        }
        $this->travel(61)->minutes();
    }

    $this->postJson(route('activation.demande'), ['identifiant' => $user->email])->assertTooManyRequests()->assertJsonPath('message', fn (string $m): bool => str_contains($m, 'scolarité'));
});

it('limits the attempts to guess the password of an open session', function (): void {
    $user = User::factory()->create(['password' => 'ancienMot2025']);
    $this->actingAs($user);
    foreach (range(1, 6) as $essai) {
        $this->putJson(route('moi.mot-de-passe'), ['mot_de_passe_actuel' => 'faux'.$essai, 'password' => 'NouveauMot2026', 'password_confirmation' => 'NouveauMot2026'])->assertUnprocessable();
    }

    $this->deleteJson(route('deux-facteurs.desactiver'), ['password' => 'ancienMot2025'])->assertTooManyRequests();
});

it('writes the logins in the security log without the password or the full address', function (): void {
    espionnerJournal();
    $user = User::factory()->create(['email' => 'fanja.rabe@edgvm.mg', 'password' => 'motdepasse123']);

    depuisInterface()->postJson(route('connexion'), ['email' => 'fanja.rabe@edgvm.mg', 'password' => 'un-mauvais-secret']);
    depuisInterface()->postJson(route('connexion'), ['email' => 'fanja.rabe@edgvm.mg', 'password' => 'motdepasse123']);

    journalAttendu('connexion_refusee', function (array $contexte): bool {
        $texte = json_encode($contexte, JSON_UNESCAPED_UNICODE);

        return ! str_contains($texte, 'un-mauvais-secret') && ! str_contains($texte, 'fanja.rabe@') && $contexte['ip'] === '127.0.0.1';
    });
    journalAttendu('connexion_reussie', fn (array $contexte): bool => $contexte['utilisateur'] === $user->id);
});

it('writes refused accesses and account changes in the security log', function (): void {
    espionnerJournal();
    $doctorant = Doctorant::factory()->create();
    $autre = Doctorant::factory()->create();
    $this->actingAs($doctorant->user)->getJson(route('doctorants.show', $autre))->assertForbidden();
    journalAttendu('acces_refuse', fn (array $c): bool => $c['utilisateur'] === $doctorant->user_id && $c['route'] === 'doctorants.show');

    $compte = User::factory()->membreEad()->create();
    $this->actingAs($admin = superAdmin())->putJson(route('comptes.update', $compte), [
        'name' => $compte->name, 'email' => $compte->email, 'role' => 'super_admin', 'actif' => true,
    ])->assertOk();
    journalAttendu('compte_droits_modifies', fn (array $c): bool => $c['compte'] === $compte->id && $c['role'] === 'super_admin' && $c['utilisateur'] === $admin->id);
});

it('writes the reached limits in the security log and says how long to wait', function (): void {
    espionnerJournal();
    foreach (range(1, 6) as $essai) {
        depuisInterface()->postJson(route('connexion'), ['email' => 'x@edgvm.mg', 'password' => 'faux']);
    }

    depuisInterface()->postJson(route('connexion'), ['email' => 'x@edgvm.mg', 'password' => 'faux'])
        ->assertTooManyRequests()->assertJsonPath('message', 'Trop de tentatives. Patientez une minute.')->assertHeader('Retry-After');
    journalAttendu('limite_atteinte', fn (array $c): bool => $c['route'] === 'connexion');
});

it('does not let a signed link open anything for a disabled account', function (): void {
    $doctorant = Doctorant::factory()->create();
    $url = LienTelechargement::signer('/telechargements/doctorants/'.$doctorant->uuid.'/photo', $doctorant->user);
    $doctorant->user->forceFill(['actif' => false])->save();

    $this->get($url)->assertForbidden();
});
