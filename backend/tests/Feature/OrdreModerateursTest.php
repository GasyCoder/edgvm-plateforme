<?php

use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Support\ProgrammeSeance;

beforeEach(function (): void {
    anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
    $this->seance = Seance::factory()->create(['date' => '2027-01-20', 'heure_debut' => '08:00', 'duree_passage' => 10, 'pause' => 0]);
    $this->andry = MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'ANDRY Hery']);
    $this->rasoa = MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RASOA Lalao']);
    $this->rakoto = MembreEquipe::factory()->create(['titre' => 'Dr', 'nom' => 'RAKOTO Jean']);
});

/**
 * Passage à l'heure donnée, avec ces modérateurs (rangés par nom au départ, comme les anciennes affectations).
 *
 * @param  array<int, MembreEquipe>  $moderateurs
 */
function passageModere(string $debut, array $moderateurs): Passage
{
    $passage = Passage::factory()->for(test()->seance)->for(Doctorant::factory()->dansEquipe(test()->equipe))
        ->entre("2027-01-20 {$debut}", '2027-01-20 '.now()->parse("2027-01-20 {$debut}")->addMinutes(10)->format('H:i'))->create();
    foreach ($moderateurs as $membre) {
        $passage->intervenants()->attach($membre->id, ['role' => 'moderateur']);
    }

    return $passage;
}

/**
 * @return array<int, string>
 */
function nomsModerateurs(Passage $passage): array
{
    return $passage->fresh()->intervenants->pluck('nom')->all();
}

it('puts a moderator first on a passage and prints them in that order', function (): void {
    $passage = passageModere('08:00', [$this->andry, $this->rasoa, $this->rakoto]);
    expect(nomsModerateurs($passage))->toBe(['ANDRY Hery', 'RAKOTO Jean', 'RASOA Lalao']);

    $this->actingAs($this->admin)->postJson(route('seances.ordre-intervenants', $this->seance), [
        'passages' => [$passage->id], 'membres' => [$this->rasoa->id, $this->andry->id, $this->rakoto->id],
    ])->assertOk()->assertJsonPath('message', 'Ordre des modérateurs enregistré.')
        ->assertJsonPath('data.passages.0.intervenants.0.id', $this->rasoa->id);

    expect(nomsModerateurs($passage))->toBe(['RASOA Lalao', 'ANDRY Hery', 'RAKOTO Jean'])
        ->and(ProgrammeSeance::complet($this->seance->fresh())->lignes()->first()['moderation'])->toBe(['Pr RASOA Lalao', 'Pr ANDRY Hery', 'Dr RAKOTO Jean']);
});

it('applies the same order to every checked passage, keeping the others after them', function (): void {
    $premier = passageModere('08:00', [$this->andry, $this->rasoa, $this->rakoto]);
    $second = passageModere('08:10', [$this->andry, $this->rakoto]);
    $autre = passageModere('08:20', [$this->andry, $this->rasoa]);

    $this->actingAs($this->admin)->postJson(route('seances.ordre-intervenants', $this->seance), [
        'passages' => [$premier->id, $second->id], 'membres' => [$this->rakoto->id, $this->rasoa->id],
    ])->assertOk()->assertJsonPath('message', 'Ordre des modérateurs enregistré sur 2 passages.');

    expect(nomsModerateurs($premier))->toBe(['RAKOTO Jean', 'RASOA Lalao', 'ANDRY Hery'])
        ->and(nomsModerateurs($second))->toBe(['RAKOTO Jean', 'ANDRY Hery'])
        ->and(nomsModerateurs($autre))->toBe(['ANDRY Hery', 'RASOA Lalao']);
});

it('adds a new moderator at the end and gives a replacement the place of the person replaced', function (): void {
    $passage = passageModere('08:00', [$this->rasoa, $this->rakoto]);
    $this->actingAs($this->admin)->postJson(route('seances.ordre-intervenants', $this->seance), ['passages' => [$passage->id], 'membres' => [$this->rasoa->id, $this->rakoto->id]])->assertOk();

    $this->postJson(route('seances.affecter', $this->seance), ['passages' => [$passage->id], 'membres' => [$this->andry->id], 'role' => 'moderateur'])->assertOk();
    expect(nomsModerateurs($passage))->toBe(['RASOA Lalao', 'RAKOTO Jean', 'ANDRY Hery']);

    $zafy = MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'ZAFY Bema']);
    $this->postJson(route('seances.remplacer', $this->seance), ['ancien' => $this->rasoa->id, 'membre' => $zafy->id, 'passages' => [$passage->id]])->assertOk();
    expect(nomsModerateurs($passage))->toBe(['ZAFY Bema', 'RAKOTO Jean', 'ANDRY Hery']);
});

it('refuses passages of another session or an empty order', function (array $corps): void {
    $passage = passageModere('08:00', [$this->andry, $this->rasoa]);
    $ailleurs = Passage::factory()->create();
    $corps = array_map(fn ($valeur) => $valeur === 'passage' ? [$passage->id] : ($valeur === 'ailleurs' ? [$ailleurs->id] : $valeur), $corps);

    $this->actingAs($this->admin)->postJson(route('seances.ordre-intervenants', $this->seance), $corps)->assertUnprocessable();
    expect(nomsModerateurs($passage))->toBe(['ANDRY Hery', 'RASOA Lalao']);
})->with([
    'passage d\'une autre séance' => [['passages' => 'ailleurs', 'membres' => [1]]],
    'aucun passage' => [['passages' => [], 'membres' => [1]]],
    'aucun modérateur' => [['passages' => 'passage', 'membres' => []]],
]);

it('forbids anyone but the school from ordering the moderators', function (string $role): void {
    $passage = passageModere('08:00', [$this->andry, $this->rasoa]);
    $utilisateur = User::factory()->{$role}()->create();

    $this->actingAs($utilisateur)->postJson(route('seances.ordre-intervenants', $this->seance), ['passages' => [$passage->id], 'membres' => [$this->rasoa->id]])->assertForbidden();
    expect(nomsModerateurs($passage))->toBe(['ANDRY Hery', 'RASOA Lalao']);
})->with(['membreEad', 'doctorant']);
