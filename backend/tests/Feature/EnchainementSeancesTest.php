<?php

use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Support\ProgrammeSeance;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
});

/**
 * Séance du 20 janvier 2027, salle Kakal, avec un passage de 10 minutes par horaire donné.
 *
 * @param  array<int, string>  $horaires
 */
function seanceDuJour(string $heure, array $horaires = [], array $valeurs = []): Seance
{
    $seance = Seance::factory()->create(['date' => '2027-01-20', 'heure_debut' => $heure, 'duree_passage' => 10, 'pause' => 0, 'lieu' => 'Salle Kakal', ...$valeurs]);

    foreach ($horaires as $debut) {
        Passage::factory()->for($seance)->for(Doctorant::factory()->dansEquipe(test()->equipe))
            ->entre("2027-01-20 {$debut}", '2027-01-20 '.CarbonImmutable::parse("2027-01-20 {$debut}")->addMinutes(10)->format('H:i'))->create();
    }

    return $seance;
}

/**
 * @return array<int, string>
 */
function horairesDuJour(Seance $seance): array
{
    return $seance->passages()->reorder('debut')->get()->map(fn (Passage $p): string => $p->debut->format('H:i'))->all();
}

function corpsSeance(Seance $seance, array $valeurs = []): array
{
    return [
        'type' => $seance->type->value, 'titre' => $seance->titre, 'lieu' => $seance->lieu, 'date' => $seance->date->toDateString(),
        'heure_debut' => substr((string) $seance->heure_debut, 0, 5), 'duree_passage' => $seance->duree_passage, 'pause' => $seance->pause, ...$valeurs,
    ];
}

it('starts a session ten minutes after the end of the previous one on the same day', function (): void {
    $matin = seanceDuJour('07:30', ['07:30', '07:40', '07:50']);
    $suite = seanceDuJour('16:40', ['16:40', '16:50'], ['type' => 'presentation_projet', 'titre' => 'Candidats']);

    $this->actingAs($this->admin)->putJson(route('seances.update', $suite), corpsSeance($suite, ['suit_seance_id' => $matin->id]))
        ->assertOk()->assertJsonPath('data.heure_debut', '08:10')->assertJsonPath('data.ecart_suite', 10)
        ->assertJsonPath('data.precedente.id', $matin->id)->assertJsonPath('data.precedente.heure_fin', '08:00');

    expect(horairesDuJour($suite))->toBe(['08:10', '08:20']);
    $this->actingAs($this->admin)->getJson(route('seances.show', $matin))->assertJsonPath('data.suivante.id', $suite->id)->assertJsonPath('data.suivante.heure_debut', '08:10');
});

it('also places a new session right after the chosen one', function (): void {
    $matin = seanceDuJour('07:30', ['07:30', '07:40']);

    $this->actingAs($this->admin)->postJson(route('seances.store'), [
        'type' => 'presentation_projet', 'titre' => 'Candidats', 'date' => '2027-01-20', 'heure_debut' => '16:40', 'duree_passage' => 10, 'suit_seance_id' => $matin->id, 'ecart_suite' => 20,
    ])->assertCreated()->assertJsonPath('data.heure_debut', '08:10');
});

it('moves the following sessions earlier or later whenever the previous one changes, keeping their own breaks', function (): void {
    $matin = seanceDuJour('07:30', ['07:30', '07:40', '07:50']);
    $apres = seanceDuJour('08:10', ['08:10', '08:20', '08:50'], ['suit_seance_id' => $matin->id]);
    $soir = seanceDuJour('09:10', ['09:10'], ['suit_seance_id' => $apres->id, 'ecart_suite' => 10]);
    $dernier = $matin->passages()->reorder('debut', 'desc')->first();

    $this->actingAs($this->admin)->deleteJson(route('passages.destroy', $dernier))->assertOk();

    expect(horairesDuJour($apres))->toBe(['08:00', '08:10', '08:40'])
        ->and($apres->fresh()->commencement()->format('H:i'))->toBe('08:00')
        ->and(horairesDuJour($soir))->toBe(['09:00']);

    $nouveau = Doctorant::factory()->dansEquipe($this->equipe)->create();
    $this->actingAs($this->admin)->postJson(route('seances.passages', $matin), ['doctorants' => [$nouveau->uuid]])->assertOk();

    expect(horairesDuJour($apres))->toBe(['08:10', '08:20', '08:50'])->and(horairesDuJour($soir))->toBe(['09:10']);
});

it('adds a named break after a passage and moves everything after it, the next session included', function (): void {
    $matin = seanceDuJour('07:30', ['07:30', '07:40', '07:50']);
    $suite = seanceDuJour('08:10', ['08:10'], ['suit_seance_id' => $matin->id]);
    $deuxieme = $matin->passages()->reorder('debut')->skip(1)->first();

    $this->actingAs($this->admin)->putJson(route('passages.pause', $deuxieme), ['duree' => 60, 'libelle' => 'Déjeuner'])
        ->assertOk()->assertJsonPath('data.pauses.07:50', 'Déjeuner');

    expect(horairesDuJour($matin))->toBe(['07:30', '07:40', '08:50'])->and(horairesDuJour($suite))->toBe(['09:10']);
    expect(ProgrammeSeance::complet($matin->fresh())->html())->toContain('Déjeuner')->toContain('07:50 - 08:50');

    $this->actingAs($this->admin)->putJson(route('passages.pause', $deuxieme), ['duree' => 20])->assertOk()->assertJsonPath('data.pauses.07:50', 'Pause');
    expect(horairesDuJour($matin))->toBe(['07:30', '07:40', '08:10'])->and(horairesDuJour($suite))->toBe(['08:30']);

    $this->actingAs($this->admin)->putJson(route('passages.pause', $deuxieme), ['duree' => 0])->assertOk()->assertJsonMissingPath('data.pauses.07:50');
    expect(horairesDuJour($matin))->toBe(['07:30', '07:40', '07:50'])->and(horairesDuJour($suite))->toBe(['08:10']);
});

it('keeps the breaks when only the start time of a session changes', function (): void {
    $seance = seanceDuJour('07:30', ['07:30', '07:40', '08:40']);

    $this->actingAs($this->admin)->putJson(route('seances.update', $seance), corpsSeance($seance, ['heure_debut' => '08:00']))->assertOk();

    expect(horairesDuJour($seance))->toBe(['08:00', '08:10', '09:10']);
});

it('changes nothing when a moved passage would meet a busy moderator', function (): void {
    $matin = seanceDuJour('07:30', ['07:30', '07:40']);
    $suite = seanceDuJour('08:00', ['08:00'], ['suit_seance_id' => $matin->id]);
    $membre = MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RAKOTO Eliot', 'titre' => 'Pr']);
    $suite->passages()->first()->intervenants()->attach($membre->id, ['role' => 'moderateur']);
    $ailleurs = seanceDuJour('08:30', ['08:30'], ['lieu' => 'Amphi B', 'titre' => 'Autre séance']);
    $ailleurs->passages()->first()->intervenants()->attach($membre->id, ['role' => 'moderateur']);

    $this->actingAs($this->admin)->putJson(route('passages.pause', $matin->passages()->reorder('debut')->first()), ['duree' => 30])
        ->assertUnprocessable()->assertJsonPath('conflits.0', fn (string $texte) => str_contains($texte, 'Pr RAKOTO Eliot est déjà pris'));

    expect(horairesDuJour($matin))->toBe(['07:30', '07:40'])->and(horairesDuJour($suite))->toBe(['08:00'])->and($matin->fresh()->pauses)->toBeNull();
});

it('refuses a chain that makes no sense', function (Closure $choix, string $champ): void {
    $matin = seanceDuJour('07:30', ['07:30']);
    $suite = seanceDuJour('09:00', [], ['suit_seance_id' => $matin->id]);
    $libre = seanceDuJour('11:00');
    $autreJour = seanceDuJour('07:30', [], ['date' => '2027-01-21']);
    $annulee = seanceDuJour('13:00', [], ['statut' => 'annulee']);

    [$cible, $valeurs] = $choix($matin, $suite, $libre, $autreJour, $annulee);

    $this->actingAs($this->admin)->putJson(route('seances.update', $cible), corpsSeance($cible, $valeurs))->assertUnprocessable()->assertJsonValidationErrors($champ);
})->with([
    'itself' => [fn ($matin, $suite, $libre) => [$libre, ['suit_seance_id' => $libre->id]], 'suit_seance_id'],
    'another day' => [fn ($matin, $suite, $libre, $autreJour) => [$libre, ['suit_seance_id' => $autreJour->id]], 'suit_seance_id'],
    'already followed' => [fn ($matin, $suite, $libre) => [$libre, ['suit_seance_id' => $matin->id]], 'suit_seance_id'],
    'a loop' => [fn ($matin, $suite) => [$matin, ['suit_seance_id' => $suite->id]], 'suit_seance_id'],
    'cancelled' => [fn ($matin, $suite, $libre, $autreJour, $annulee) => [$libre, ['suit_seance_id' => $annulee->id]], 'suit_seance_id'],
    'negative gap' => [fn ($matin, $suite, $libre) => [$libre, ['suit_seance_id' => $matin->id, 'ecart_suite' => -5]], 'ecart_suite'],
]);

it('refuses a break after the last passage or of a silly length', function (array $corps, bool $dernier): void {
    $seance = seanceDuJour('07:30', ['07:30', '07:40']);
    $passage = $seance->passages()->reorder('debut', $dernier ? 'desc' : 'asc')->first();

    $this->actingAs($this->admin)->putJson(route('passages.pause', $passage), $corps)->assertUnprocessable();
    expect(horairesDuJour($seance))->toBe(['07:30', '07:40']);
})->with([
    'after the last passage' => [['duree' => 30], true],
    'too long' => [['duree' => 600], false],
    'negative' => [['duree' => -10], false],
    'missing' => [[], false],
]);

it('lists the other sessions of the same day to follow', function (): void {
    $matin = seanceDuJour('07:30', ['07:30', '07:40']);
    $suite = seanceDuJour('09:00', [], ['suit_seance_id' => $matin->id]);
    seanceDuJour('07:30', [], ['date' => '2027-01-21']);

    $reponse = $this->actingAs($this->admin)->getJson(route('seances.meme-jour', ['date' => '2027-01-20', 'sauf' => $suite->id]))->assertOk();

    expect($reponse->json('data'))->toHaveCount(1)
        ->and($reponse->json('data.0'))->toMatchArray(['id' => $matin->id, 'heure_fin' => '07:50', 'suivie_par' => $suite->id]);
});

it('forbids anyone but the school from chaining sessions or adding a break', function (string $role): void {
    $matin = seanceDuJour('07:30', ['07:30', '07:40']);
    $utilisateur = User::factory()->{$role}()->create();

    $this->actingAs($utilisateur)->putJson(route('passages.pause', $matin->passages()->reorder('debut')->first()), ['duree' => 30])->assertForbidden();
    $this->actingAs($utilisateur)->getJson(route('seances.meme-jour', ['date' => '2027-01-20']))->assertForbidden();
    expect(horairesDuJour($matin))->toBe(['07:30', '07:40']);
})->with(['membreEad', 'doctorant']);

it('refuses a gap between passages that would push the session to the next day, and says how to add a lunch break', function (): void {
    $seance = seanceDuJour('20:00', ['20:00', '20:10', '20:20', '20:30', '20:40']);

    $this->actingAs($this->admin)->putJson(route('seances.update', $seance), corpsSeance($seance, ['pause' => 60]))
        ->assertUnprocessable()
        ->assertJsonPath('conflits.0', 'Avec 60 min d\'écart après chaque passage, le dernier finirait le 21/01 à 00:50 : la séance doit finir le jour même. Pour un déjeuner, gardez un petit écart et ajoutez une pause après un passage.');

    expect(horairesDuJour($seance))->toBe(['20:00', '20:10', '20:20', '20:30', '20:40'])->and($seance->fresh()->pause)->toBe(0);
});

it('refuses a break that would push the last passage to the next day', function (): void {
    $seance = seanceDuJour('22:00', ['22:00', '22:10', '22:20']);
    $premier = $seance->passages()->reorder('debut')->first();

    $this->actingAs($this->admin)->putJson(route('passages.pause', $premier), ['duree' => 120, 'libelle' => 'Déjeuner'])
        ->assertUnprocessable()
        ->assertJsonPath('conflits.0', 'Le dernier passage finirait le 21/01 à 00:30 : la séance doit finir le jour même.');

    expect(horairesDuJour($seance))->toBe(['22:00', '22:10', '22:20']);
});
