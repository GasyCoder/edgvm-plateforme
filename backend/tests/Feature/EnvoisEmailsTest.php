<?php

use App\Enums\NiveauDoctorat;
use App\Enums\StatutEnvoi;
use App\Jobs\EnvoyerDiffusion;
use App\Jobs\Middleware\RythmeCourriel;
use App\Models\AnneeUniversitaire;
use App\Models\Diffusion;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\Passage;
use App\Models\Seance;
use App\Notifications\ConvocationPassage;
use App\Notifications\RappelDepotLivre;
use App\Support\RythmeEnvoi;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function (): void {
    $this->travelTo('2026-12-01 09:00:00');
    anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create();
    $this->admin = superAdmin();
});

/**
 * Séance du jour donné avec un passage par nom, à la suite.
 *
 * @param  array<int, string>  $noms
 * @return array{0: Seance, 1: array<int, Doctorant>}
 */
function seanceAvec(string $date, array $noms): array
{
    $seance = Seance::factory()->create(['date' => $date, 'heure_debut' => '08:00', 'duree_passage' => 10]);
    $doctorants = [];
    foreach (array_values($noms) as $rang => $nom) {
        $doctorant = Doctorant::factory()->dansEquipe(test()->equipe)->create(['nom' => $nom]);
        Inscription::factory()->for($doctorant)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();
        $debut = sprintf('%s %02d:%02d', $date, 8, $rang * 10);
        Passage::factory()->for($seance)->for($doctorant)->entre($debut, date('Y-m-d H:i', strtotime($debut) + 600))->create();
        $doctorants[] = $doctorant;
    }

    return [$seance, $doctorants];
}

it('paces every e-mail of the platform one after the other, even when several sessions and a message leave at once', function (): void {
    Notification::fake();
    [$premiere, $premiers] = seanceAvec('2026-12-10', ['Rabe', 'Soa']);
    [$seconde, $suivants] = seanceAvec('2026-12-11', ['Zafy', 'Koto']);

    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $premiere))->assertOk();
    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seconde))->assertOk();

    $delais = collect([...$premiers, ...$suivants])->map(function (Doctorant $doctorant): int {
        $delai = null;
        Notification::assertSentTo($doctorant->user, ConvocationPassage::class, function (ConvocationPassage $n) use (&$delai): bool {
            $delai = $n->delay['mail'];

            return true;
        });

        return $delai;
    })->all();
    expect($delais)->toBe([0, 30, 60, 90]);

    Queue::fake();
    EnvoyerDiffusion::etaler([1, 2]);
    $pousses = collect(Queue::pushed(EnvoyerDiffusion::class))->map(fn (EnvoyerDiffusion $job): int => (int) round(now()->diffInSeconds($job->delay)))->all();
    expect($pousses)->toBe([120, 150])
        ->and(RythmeEnvoi::restant())->toBe(180)
        ->and(RythmeEnvoi::prochain())->toBe(180);

    $this->travel(10)->minutes();
    expect(RythmeEnvoi::prochain())->toBe(0);
});

it('waits before trying a refused e-mail again, and leaves the passage to convene again when its e-mail never left', function (): void {
    Notification::fake();
    [$seance] = seanceAvec('2026-12-10', ['Rabe']);
    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seance))->assertOk();
    $passage = Passage::query()->sole();
    expect($passage->convoque_le)->not->toBeNull();

    $notification = new ConvocationPassage($passage);
    expect($notification->tries)->toBe(3)->and($notification->backoff())->toBe([120, 600]);

    $notification->failed(new TransportException('Expected response code "235" but got code "535", with message "535 Incorrect authentication data".', 535));

    expect($passage->fresh())->convoque_le->toBeNull()->convocation_empreinte->toBeNull();
    $this->actingAs($this->admin)->getJson(route('seances.show', $seance))->assertJsonPath('data.passages.0.convocation', 'jamais');
});

it('blames the mail server of the school, not the address, when the sending account is suspended or refused', function (string $erreur, int $code, string $raison): void {
    $diffusion = Diffusion::query()->create(['objet' => 'Réunion', 'contenu' => '<p>Bonjour</p>', 'sujet' => 'information', 'cible' => 'doctorants', 'statut' => 'envoyee', 'envoyee_le' => now()]);
    $destinataire = $diffusion->destinataires()->create(['type' => 'membre', 'nom' => 'A', 'email' => 'a@exemple.mg']);

    (new EnvoyerDiffusion($destinataire->id))->failed(new TransportException($erreur, $code));

    expect($destinataire->fresh())->statut->toBe(StatutEnvoi::Echec)->erreur->toBe($raison);
})->with([
    'envoi suspendu' => ['Expected response code "250/251/252" but got code "550", with message "550 Outgoing mail from "noreply@exemple.mg" has been suspended."', 550, "Messagerie de l'École indisponible, à relancer"],
    'connexion refusée' => ['Failed to authenticate on SMTP server: 535 Incorrect authentication data', 535, "Messagerie de l'École indisponible, à relancer"],
    'adresse refusée' => ['550 5.1.1 User unknown', 550, 'Adresse refusée par la messagerie'],
]);

/** Tâche de la file qui note ses remises en attente, pour le middleware du rythme. */
function tacheEnFile(): object
{
    return new class
    {
        /** @var array<int, int> */
        public array $remises = [];

        public int $envois = 0;

        public function release(int $delai): void
        {
            $this->remises[] = $delai;
        }
    };
}

it('never sends a backlog in a burst: the pace is checked when the e-mail leaves, not only when it is queued', function (): void {
    $tache = tacheEnFile();
    $envoyer = fn () => (new RythmeCourriel(enNombre: true))->handle($tache, fn (object $t) => $t->envois++);

    foreach (range(1, 5) as $i) {
        $envoyer();
    }
    expect($tache->envois)->toBe(1)->and($tache->remises)->toHaveCount(4);

    $this->travel(30)->seconds();
    $envoyer();
    expect($tache->envois)->toBe(2);
});

it('stays under the 180 e-mails per hour of the mail server', function (): void {
    $tache = tacheEnFile();
    foreach (range(1, 3600) as $seconde) {
        if (RythmeEnvoi::attente(enNombre: true) === 0) {
            $tache->envois++;
        }
        $this->travel(1)->seconds();
    }
    expect($tache->envois)->toBe(120);
});

it('lets a single e-mail go ahead of a mass sending, which waits a little longer', function (): void {
    $tache = tacheEnFile();
    (new RythmeCourriel(enNombre: true))->handle($tache, fn (object $t) => $t->envois++);
    (new RythmeCourriel)->handle($tache, fn (object $t) => $t->envois++);

    expect($tache->envois)->toBe(2)->and(RythmeEnvoi::attente(enNombre: true))->toBe(60);
});

it('stops every sending for a while when the mail server refuses the account, without counting a failure', function (): void {
    $tache = tacheEnFile();
    $refus = new TransportException('Expected response code "250/251/252" but got code "550", with message "550 Outgoing mail from "noreply@exemple.mg" has been suspended."', 550);

    (new RythmeCourriel(enNombre: true))->handle($tache, fn () => throw $refus);
    expect($tache->remises)->toHaveCount(1)->and($tache->remises[0])->toBeGreaterThanOrEqual(RythmeEnvoi::PAUSE_SECONDES);

    (new RythmeCourriel)->handle($tache, fn (object $t) => $t->envois++);
    expect($tache->envois)->toBe(0);

    $this->travel(RythmeEnvoi::PAUSE_SECONDES)->seconds();
    (new RythmeCourriel)->handle($tache, fn (object $t) => $t->envois++);
    expect($tache->envois)->toBe(1);
});

it('still reports an address refused by the mail server', function (): void {
    (new RythmeCourriel(enNombre: true))->handle(tacheEnFile(), fn () => throw new TransportException('550 5.1.1 User unknown', 550));
})->throws(TransportException::class);

it('queues platform e-mails with the pace and a day to leave, so that waiting never uses up the attempts', function (): void {
    config(['queue.default' => 'database']);
    [$seance] = seanceAvec('2026-12-10', ['Rabe']);
    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seance))->assertOk();
    Doctorant::query()->sole()->user->notify(new RappelDepotLivre);

    $taches = DB::table('jobs')->orderBy('id')->pluck('payload')->map(fn (string $p) => json_decode($p, true));
    $enNombre = $taches->map(fn (array $t) => collect(unserialize($t['data']['command'])->middleware)->sole()->enNombre);

    expect($taches)->toHaveCount(2)
        ->and($enNombre->all())->toBe([true, false])
        ->and($taches->pluck('maxExceptions')->all())->toBe([3, 3])
        ->and($taches->pluck('retryUntil')->unique()->all())->toBe([now()->addDay()->getTimestamp()]);
});

it('sends a late queue one e-mail at a time with the real worker, whatever the number of times each one waited', function (): void {
    config(['queue.default' => 'database']);
    $diffusion = Diffusion::query()->create(['objet' => 'Réunion', 'contenu' => '<p>Bonjour</p>', 'sujet' => 'information', 'cible' => 'doctorants', 'statut' => 'envoyee', 'envoyee_le' => now()]);
    $personnes = collect(range(1, 3))->map(fn (int $i) => $diffusion->destinataires()->create(['type' => 'membre', 'nom' => "P{$i}", 'email' => "p{$i}@exemple.mg"])->id);
    EnvoyerDiffusion::etaler($personnes);
    $envoyes = fn (): int => $diffusion->destinataires()->where('statut', StatutEnvoi::Envoye->value)->count();
    $vider = fn () => Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--tries' => 3]);

    /* File arrêtée une heure : les trois e-mails sont tous en retard */
    $this->travel(1)->hours();
    foreach (range(1, 8) as $passage) {
        DB::table('jobs')->update(['available_at' => now()->getTimestamp()]);
        $vider();
    }
    expect($envoyes())->toBe(1);

    $this->travel(31)->seconds();
    DB::table('jobs')->update(['available_at' => now()->getTimestamp()]);
    $vider();
    expect($envoyes())->toBe(2)->and(DB::table('failed_jobs')->count())->toBe(0);
});
