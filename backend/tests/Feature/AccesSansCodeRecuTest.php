<?php

use App\Models\CodeVerification;
use App\Models\User;
use App\Notifications\CodeActivation;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;

/** Codes envoyés à une personne, dans l'ordre (capturés par Notification::fake). */
function codesEnvoyes(User $user): array
{
    return Notification::sent($user, CodeActivation::class)->map(fn (CodeActivation $n): string => $n->code)->all();
}

/** La messagerie de l'École refuse toute connexion. */
function messagerieEnPanne(): void
{
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
}

it('sends the same code again when a person asks twice before the first e-mail arrives', function (): void {
    Notification::fake();
    $user = User::factory()->membreEad()->create();

    $this->postJson(route('activation.demande'), ['identifiant' => $user->email])->assertCreated();
    $this->travel(40)->seconds();
    $demande = $this->postJson(route('activation.demande'), ['identifiant' => $user->email])->assertCreated()->json('data.demande');
    $this->travel(61)->seconds();
    $this->postJson(route('activation.renvoyer'), ['demande' => $demande])->assertOk();

    $codes = codesEnvoyes($user);
    expect($codes)->toHaveCount(3)->and(array_unique($codes))->toHaveCount(1);
    $this->postJson(route('activation.verifier'), ['demande' => $demande, 'code' => $codes[0]])->assertOk();
});

it('draws a new code once the previous one has expired, been used up or served', function (): void {
    Notification::fake();
    $user = User::factory()->membreEad()->create();
    $cle = 'activation-code:'.$user->id;

    $demande = $this->postJson(route('activation.demande'), ['identifiant' => $user->email])->json('data.demande');
    expect(cache()->has($cle))->toBeTrue()->and(cache()->get($cle))->not->toContain(codesEnvoyes($user)[0]);
    $this->travel(11)->minutes();
    expect(cache()->has($cle))->toBeFalse();

    $this->postJson(route('activation.renvoyer'), ['demande' => $demande])->assertOk();
    $bon = codesEnvoyes($user)[1];
    foreach (range(1, 5) as $essai) {
        $this->postJson(route('activation.verifier'), ['demande' => $demande, 'code' => $bon === '0000' ? '1111' : '0000'])->assertUnprocessable();
    }
    expect(cache()->has($cle))->toBeFalse();

    $this->travel(61)->seconds();
    $this->postJson(route('activation.renvoyer'), ['demande' => $demande])->assertOk();
    $this->postJson(route('activation.verifier'), ['demande' => $demande, 'code' => codesEnvoyes($user)[2]])->assertOk();
    expect(cache()->has($cle))->toBeFalse();
});

it('says so when the code could not be sent, and lets the person try again at once', function (): void {
    messagerieEnPanne();
    $user = User::factory()->membreEad()->create();

    foreach (range(1, 8) as $essai) {
        $this->postJson(route('activation.demande'), ['identifiant' => $user->email])
            ->assertServiceUnavailable()->assertJsonPath('message', fn (string $m): bool => str_contains($m, 'n\'a pas pu être envoyé'));
        $this->travel(5)->seconds();
    }
    expect(CodeVerification::query()->count())->toBe(0);
});

it('does not count a resend that failed', function (): void {
    Notification::fake();
    $user = User::factory()->membreEad()->create();
    $demande = $this->postJson(route('activation.demande'), ['identifiant' => $user->email])->json('data.demande');
    $code = codesEnvoyes($user)[0];
    $this->travel(61)->seconds();

    Notification::clearResolvedInstances();
    app()->forgetInstance(ChannelManager::class);
    Notification::swap(app(ChannelManager::class));
    messagerieEnPanne();
    $this->postJson(route('activation.renvoyer'), ['demande' => $demande])->assertServiceUnavailable();

    expect(CodeVerification::query()->sole()->envois)->toBe(1)->and(CodeVerification::query()->sole()->attenteRenvoi())->toBe(0);
    $this->postJson(route('activation.verifier'), ['demande' => $demande, 'code' => $code])->assertOk();
});

it('warns everyone in the same words when password links cannot be sent', function (): void {
    messagerieEnPanne();
    $user = User::factory()->create();
    $message = 'La messagerie de l\'École ne répond pas pour le moment : aucun lien ne peut être envoyé. Réessayez dans quelques minutes.';

    $this->postJson(route('mot-de-passe.oublie'), ['email' => $user->email]);
    foreach ([$user->email, 'inconnu@exemple.mg'] as $email) {
        $this->postJson(route('mot-de-passe.oublie'), ['email' => $email])->assertServiceUnavailable()->assertJsonPath('message', $message);
    }

    $this->travel(4)->minutes();
    $this->postJson(route('mot-de-passe.oublie'), ['email' => 'inconnu@exemple.mg'])->assertOk();
});
