<?php

use App\Jobs\EnvoyerDiffusion;
use App\Jobs\EnvoyerSmsDiffusion;
use App\Models\Diffusion;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Reglage;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\Canaux\CanalSms;
use App\Notifications\Canaux\Contrats\EnvoiSms;
use App\Notifications\Canaux\SmsImpossible;
use App\Notifications\ConvocationPassage;
use App\Notifications\InformationEcole;
use App\Notifications\RappelPaiement;
use App\Support\TexteSms;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

const CLE_ESSAI = 'msk_000000000000000000000000000000000000000000000000';

beforeEach(function (): void {
    Http::preventStrayRequests();
});

function mapiActif(int $solde = 1000): void
{
    config(['services.sms.pilote' => 'mapi', 'services.sms.cle' => CLE_ESSAI]);
    Http::fake([
        '*/smsoffer/available' => Http::response(['status' => true, 'available_sms' => $solde]),
        '*/msg/send' => Http::response(['status' => true, 'dryRun' => false, 'result' => 'ok']),
    ]);
}

function doctorantJoignable(string $telephone = '+261341234567'): Doctorant
{
    return Doctorant::factory()->for(User::factory()->doctorant()->state(['telephone' => $telephone]))->create();
}

/**
 * @param  array<string, mixed>  $champs
 */
function messageSms(array $champs = []): Diffusion
{
    return Diffusion::query()->create(['canal' => 'sms', 'texte_sms' => 'Réunion lundi à 8h.', 'sujet' => 'information', 'cible' => 'doctorants', 'statut' => 'brouillon', ...$champs]);
}

it('sends an SMS through mAPI with the key, to a local number', function (): void {
    mapiActif();

    app(EnvoiSms::class)->envoyer('+261341234567', 'Bonjour');

    Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/msg/send')
        && $r->hasHeader('Token', CLE_ESSAI) && ! $r->hasHeader('Authorization')
        && str_contains($r->body(), '0341234567') && str_contains($r->body(), 'Bonjour') && ! str_contains($r->body(), '+261'));
});

it('explains why an SMS could not be sent, without sending twice', function (mixed $reponse, int $solde, string $raison): void {
    config(['services.sms.pilote' => 'mapi', 'services.sms.cle' => CLE_ESSAI]);
    Http::fake(['*/smsoffer/available' => Http::response(['status' => true, 'available_sms' => $solde]), '*/msg/send' => $reponse]);

    expect(fn () => app(EnvoiSms::class)->envoyer('+261341234567', 'Bonjour'))->toThrow(SmsImpossible::class, $raison);
    expect(Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/msg/send'))->count())->toBeLessThanOrEqual(1);
})->with([
    'solde épuisé' => [fn () => Http::response(['status' => false, 'result' => 'x'], 409), 0, 'Solde de SMS épuisé'],
    'numéro refusé' => [fn () => Http::response(['status' => false, 'result' => 'x'], 409), 50, 'Numéro refusé'],
    'clé refusée' => [fn () => Http::response(['status' => false], 401), 50, 'Clé mAPI refusée'],
    'échec annoncé' => [fn () => Http::response(['status' => false]), 50, 'SMS refusé'],
    'sans réponse' => [fn () => fn () => throw new ConnectionException('délai'), 50, 'Pas de réponse'],
]);

it('keeps texts short: accents that double the price are replaced, the rest is counted', function (): void {
    expect(TexteSms::preparer('Être reçu à l’école, c’est gratuit…'))->toBe("EDGVM : Etre recu à l'école, c'est gratuit...")
        ->and(TexteSms::preparer('EDGVM vous informe'))->toBe('EDGVM vous informe')
        ->and(TexteSms::nombre(str_repeat('a', 160)))->toBe(1)
        ->and(TexteSms::nombre(str_repeat('a', 161)))->toBe(2)
        ->and(TexteSms::nombre(str_repeat('a', 306)))->toBe(2)
        ->and(TexteSms::nombre(str_repeat('a', 307)))->toBe(3)
        ->and(TexteSms::nombre(str_repeat('€', 80)))->toBe(1)
        ->and(TexteSms::nombre(str_repeat('€', 81)))->toBe(2);
});

it('sends a message by SMS only: one per number, without any e-mail', function (): void {
    mapiActif();
    Queue::fake();
    Notification::fake();
    $joignable = doctorantJoignable();
    doctorantJoignable('+33612345678');
    doctorantJoignable('');

    $this->actingAs(superAdmin())->postJson(route('diffusions.envoyer', $diffusion = messageSms()))->assertOk()
        ->assertJsonPath('data.suivi.total', 1)->assertJsonPath('data.suivi.sms.total', 1)->assertJsonPath('data.suivi.email', null);

    $ligne = $diffusion->destinataires()->sole();
    expect($ligne->telephone)->toBe('+261341234567')->and($ligne->email)->toBeNull()->and($ligne->statut)->toBeNull()->and($ligne->statut_sms->value)->toBe('en_attente');
    Queue::assertPushed(EnvoyerSmsDiffusion::class, 1);
    Queue::assertNotPushed(EnvoyerDiffusion::class);
    Notification::assertSentTo($joignable->user, InformationEcole::class, fn (InformationEcole $n, array $canaux) => $canaux === ['database'] && str_contains($n->toArray($joignable->user)['message'], 'Réunion lundi'));
});

it('sends by e-mail and SMS, each person on the channels they can receive', function (): void {
    mapiActif();
    Queue::fake();
    doctorantJoignable();
    doctorantJoignable('');

    $this->actingAs(superAdmin())->postJson(route('diffusions.envoyer', messageSms(['canal' => 'les_deux', 'objet' => 'Réunion', 'contenu' => '<p>Venez.</p>'])))->assertOk()
        ->assertJsonPath('data.suivi.total', 2)->assertJsonPath('data.suivi.email.total', 2)->assertJsonPath('data.suivi.sms.total', 1)->assertJsonPath('data.suivi.envois', 3);
    Queue::assertPushed(EnvoyerDiffusion::class, 2);
    Queue::assertPushed(EnvoyerSmsDiffusion::class, 1);
});

it('records the result of each SMS, sends it once and resends only failures', function (): void {
    mapiActif();
    $diffusion = messageSms(['statut' => 'envoyee', 'envoyee_le' => now()]);
    $ligne = $diffusion->destinataires()->create(['type' => 'doctorant', 'nom' => 'A', 'telephone' => '+261341234567', 'statut_sms' => 'en_attente']);

    (new EnvoyerSmsDiffusion($ligne->id))->handle(app(EnvoiSms::class));
    (new EnvoyerSmsDiffusion($ligne->id))->handle(app(EnvoiSms::class));
    expect($ligne->fresh()->statut_sms->value)->toBe('envoye')
        ->and(Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/msg/send') && str_contains($r->body(), 'EDGVM : Réunion lundi à 8h.')))->toHaveCount(1);

    $echec = $diffusion->destinataires()->create(['type' => 'doctorant', 'nom' => 'B', 'telephone' => '+261320000000', 'statut_sms' => 'echec', 'erreur_sms' => 'x']);
    Queue::fake();
    $this->actingAs(superAdmin())->postJson(route('diffusions.relancer', $diffusion))->assertOk();
    Queue::assertPushed(EnvoyerSmsDiffusion::class, 1);
    expect($echec->fresh()->statut_sms->value)->toBe('en_attente');
});

it('refuses to send SMS when the balance is too low, the text is missing or the channel is off', function (): void {
    Queue::fake();
    doctorantJoignable();
    doctorantJoignable('+261320000000');
    $admin = superAdmin();

    mapiActif(solde: 1);
    $this->actingAs($admin)->postJson(route('diffusions.envoyer', messageSms()))->assertUnprocessable()
        ->assertJsonPath('errors.texte_sms.0', 'Solde insuffisant : il faut 2 SMS, il en reste 1. Rechargez votre compte mAPI.');
    $this->postJson(route('diffusions.envoyer', messageSms(['texte_sms' => ' '])))->assertUnprocessable()->assertJsonValidationErrors('texte_sms');

    config(['services.sms.cle' => null]);
    $this->postJson(route('diffusions.envoyer', messageSms()))->assertUnprocessable()->assertJsonValidationErrors('canal');
    Queue::assertNothingPushed();
});

it('counts who has a usable number, and accepts a typed number', function (): void {
    doctorantJoignable();
    doctorantJoignable('');
    MembreEquipe::factory()->create(['email' => null, 'telephone' => '+261330000000']);
    $admin = superAdmin();

    $this->actingAs($admin)->getJson(route('diffusions.destinataires', ['cible' => 'tous', 'canal' => 'sms']))->assertOk()
        ->assertJsonPath('data.total', 2)->assertJsonPath('data.sms', 2)->assertJsonPath('data.sans_numero.doctorants', 1);

    $this->post(route('diffusions.store'), ['canal' => 'sms', 'texte_sms' => 'Bonjour', 'sujet' => 'information', 'cible' => 'personnes', 'personnes' => ['numero:034 12 345 67']], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.personnes.0.cle', 'numero:+261341234567')->assertJsonPath('data.personnes.0.telephone', '+261341234567');
    $this->post(route('diffusions.store'), ['canal' => 'sms', 'sujet' => 'information', 'cible' => 'personnes', 'personnes' => ['numero:12']], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('personnes');
    $this->post(route('diffusions.store'), ['canal' => 'fax', 'sujet' => 'information', 'cible' => 'doctorants'], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('canal');
});

it('shows the SMS account to the school only, never the key', function (): void {
    mapiActif(solde: 320);
    $admin = superAdmin();

    $reponse = $this->actingAs($admin)->getJson(route('sms.show'))->assertOk()
        ->assertJsonPath('data.disponible', true)->assertJsonPath('data.solde', 320)->assertJsonPath('data.automatiques.convocation.actif', false);
    expect($reponse->getContent())->not->toContain('msk_');

    $this->putJson(route('sms.update'), ['convocation' => true, 'rappel_paiement' => false, 'document_pret' => false])->assertOk()->assertJsonPath('data.automatiques.convocation.actif', true);
    $this->postJson(route('sms.essai'), ['telephone' => '034 12 345 67'])->assertOk();
    $this->postJson(route('sms.essai'), ['telephone' => '12'])->assertUnprocessable()->assertJsonValidationErrors('telephone');

    foreach ([User::factory()->doctorant()->create(), User::factory()->membreEad()->create()] as $compte) {
        $this->actingAs($compte)->getJson(route('sms.show'))->assertForbidden();
        $this->actingAs($compte)->putJson(route('sms.update'), ['convocation' => true])->assertForbidden();
        $this->actingAs($compte)->postJson(route('sms.essai'), ['telephone' => '0341234567'])->assertForbidden();
    }
});

it('adds an SMS to a notification only when the school turned it on and the number is usable', function (): void {
    mapiActif();
    $doctorant = doctorantJoignable();
    $passage = Passage::factory()->for($doctorant)->for(Seance::factory()->create(['lieu' => 'Salle Kakal']))->entre('2026-12-16 08:00', '2026-12-16 08:30')->create();
    $convocation = new ConvocationPassage($passage);

    expect($convocation->via($doctorant->user))->not->toContain(CanalSms::class);
    Reglage::definir('sms.auto.convocation', '1');
    expect($convocation->via($doctorant->user))->toContain(CanalSms::class)
        ->and($convocation->toSms($doctorant->user))->toContain('16/12/2026')->toContain('08:00')->toContain('Salle Kakal')
        ->and((new RappelPaiement(5000, 5000))->via($doctorant->user))->not->toContain(CanalSms::class)
        ->and((new RappelPaiement(5000, 5000))->toSms($doctorant->user))->not->toContain('000');

    $doctorant->user->update(['telephone' => null]);
    expect($convocation->via($doctorant->user))->not->toContain(CanalSms::class);
});

it('never blocks a notification when the SMS fails', function (): void {
    config(['services.sms.pilote' => 'mapi', 'services.sms.cle' => CLE_ESSAI]);
    Http::fake(['*' => Http::response(['status' => false], 401)]);
    $doctorant = doctorantJoignable();

    app(CanalSms::class)->send($doctorant->user, new RappelPaiement(5000, 5000));
    Http::assertSentCount(1);
});
