<?php

use App\Enums\NiveauDoctorat;
use App\Enums\StatutEnvoi;
use App\Jobs\EnvoyerDiffusion;
use App\Models\AnneeUniversitaire;
use App\Models\Diffusion;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\Passage;
use App\Models\Seance;
use App\Notifications\ConvocationPassage;
use App\Support\RythmeEnvoi;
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
    expect($delais)->toBe([0, 3, 6, 9]);

    Queue::fake();
    EnvoyerDiffusion::etaler([1, 2]);
    $pousses = collect(Queue::pushed(EnvoyerDiffusion::class))->map(fn (EnvoyerDiffusion $job): int => (int) round(now()->diffInSeconds($job->delay)))->all();
    expect($pousses)->toBe([12, 15])
        ->and(RythmeEnvoi::prochain())->toBe(18);

    $this->travel(60)->seconds();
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
