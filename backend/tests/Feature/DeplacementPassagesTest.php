<?php

use App\Enums\NiveauDoctorat;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo('2026-12-01 09:00');
    $this->annee = anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
    $this->matin = MembreEquipe::factory()->create(['nom' => 'MATIN']);
    $this->soir = MembreEquipe::factory()->create(['nom' => 'SOIR']);
});

/** Séance d'état d'avancement de 10 minutes par passage, aux heures données : « nom => [heure, modérateur] ». */
function journee(string $date, array $programme, array $valeurs = []): Seance
{
    $seance = Seance::factory()->create(['type' => 'etat_avancement', 'date' => $date, 'heure_debut' => '08:00', 'duree_passage' => 10, 'pause' => 0, ...$valeurs]);
    $ordre = 0;

    foreach ($programme as $nom => [$heure, $moderateur]) {
        $doctorant = Doctorant::factory()->dansEquipe(test()->equipe)->create(['nom' => $nom]);
        Inscription::factory()->for($doctorant)->for(test()->annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();
        $debut = CarbonImmutable::parse("{$date} {$heure}");
        $passage = Passage::factory()->for($seance)->for($doctorant)->create(['debut' => $debut, 'fin' => $debut->addMinutes(10), 'ordre' => ++$ordre]);
        $moderateur && $passage->intervenants()->attach($moderateur->id, ['role' => 'moderateur']);
    }

    return $seance;
}

/** @return array<string, string> « nom => heure modérateur » */
function horaires(Seance $seance): array
{
    return $seance->passages()->with(['doctorant', 'intervenants'])->get()
        ->mapWithKeys(fn (Passage $p): array => [$p->doctorant->nom => trim($p->debut->format('d H:i').' '.$p->intervenants->pluck('nom')->implode('+'))])->all();
}

function passageDe(string $nom): Passage
{
    return Passage::query()->whereHas('doctorant', fn ($q) => $q->where('nom', $nom))->sole();
}

/** Premier jour : deux passages le matin, la pause de midi, deux passages le soir. */
function premierJour(): Seance
{
    return journee('2026-12-16', ['Aina' => ['08:00', test()->matin], 'Bako' => ['08:10', test()->matin], 'Chan' => ['14:00', test()->soir], 'Doda' => ['14:10', test()->soir]]);
}

it('moves a student to another day: the next ones take the freed slots, breaks and moderators stay at their time', function (): void {
    $jour1 = premierJour();
    $jour2 = journee('2026-12-17', ['Elia' => ['08:00', $this->soir], 'Fara' => ['08:20', $this->matin]]);

    $this->actingAs($this->admin)->postJson(route('seances.deplacer', $jour1), ['passages' => [passageDe('Aina')->id], 'seance' => $jour2->id])
        ->assertOk()->assertJsonCount(3, 'data.passages')->assertJsonPath('message', fn (string $m) => str_contains($m, 'le 17/12 à partir de') && str_contains($m, '08:30'));

    expect(horaires($jour1))->toBe(['Bako' => '16 08:00 MATIN', 'Chan' => '16 08:10 MATIN', 'Doda' => '16 14:00 SOIR'])
        ->and(horaires($jour2))->toBe(['Elia' => '17 08:00 SOIR', 'Fara' => '17 08:20 MATIN', 'Aina' => '17 08:30 MATIN'])
        ->and($jour2->passages()->pluck('ordre')->all())->toBe([1, 2, 3]);
});

it('gives the chosen place on the other day, and pushes the following ones back', function (): void {
    $jour1 = premierJour();
    $jour2 = journee('2026-12-17', ['Elia' => ['08:00', null], 'Fara' => ['10:00', null]]);

    $this->actingAs($this->admin)->postJson(route('seances.deplacer', $jour1), ['passages' => [passageDe('Doda')->id, passageDe('Bako')->id], 'seance' => $jour2->id, 'avant' => passageDe('Fara')->id])->assertOk();

    expect(horaires($jour1))->toBe(['Aina' => '16 08:00 MATIN', 'Chan' => '16 08:10 MATIN'])
        ->and(horaires($jour2))->toBe(['Elia' => '17 08:00', 'Bako' => '17 10:00', 'Doda' => '17 10:10', 'Fara' => '17 10:20']);
});

it('moves a student to another time of the same day', function (): void {
    $jour1 = premierJour();

    $this->actingAs($this->admin)->postJson(route('seances.deplacer', $jour1), ['passages' => [passageDe('Aina')->id], 'avant' => passageDe('Doda')->id])->assertOk();
    expect(horaires($jour1))->toBe(['Bako' => '16 08:00 MATIN', 'Chan' => '16 08:10 MATIN', 'Aina' => '16 14:00 SOIR', 'Doda' => '16 14:10 SOIR']);

    $this->postJson(route('seances.deplacer', $jour1), ['passages' => [passageDe('Aina')->id], 'avant' => passageDe('Doda')->id])->assertUnprocessable();
});

it('lets the moderators follow their student on request, and always for a defence', function (): void {
    $jour1 = premierJour();
    $this->actingAs($this->admin)->postJson(route('seances.deplacer', $jour1), ['passages' => [passageDe('Aina')->id], 'moderateurs' => 'passage'])->assertOk();
    expect(horaires($jour1))->toBe(['Bako' => '16 08:00 MATIN', 'Chan' => '16 08:10 SOIR', 'Doda' => '16 14:00 SOIR', 'Aina' => '16 14:10 MATIN']);

    $soutenance = journee('2026-12-18', ['Gita' => ['08:00', $this->matin], 'Hasi' => ['10:00', $this->soir]], ['type' => 'soutenance']);
    $this->postJson(route('seances.deplacer', $soutenance), ['passages' => [passageDe('Gita')->id]])->assertOk();
    expect(horaires($soutenance))->toBe(['Hasi' => '18 08:00 SOIR', 'Gita' => '18 10:00 MATIN']);
});

it('changes nothing when a moderator is already taken at the new time', function (): void {
    $jour1 = premierJour();
    $jour2 = journee('2026-12-17', ['Elia' => ['08:00', $this->soir]]);
    $ailleurs = journee('2026-12-17', ['Ivo' => ['08:10', $this->soir]]);
    $avant = [horaires($jour1), horaires($jour2), horaires($ailleurs)];

    $this->actingAs($this->admin)->postJson(route('seances.deplacer', $jour1), ['passages' => [passageDe('Aina')->id], 'seance' => $jour2->id])
        ->assertUnprocessable()->assertJsonPath('conflits.0', fn (string $c) => str_contains($c, 'SOIR') && str_contains($c, 'IVO'));
    expect([horaires($jour1), horaires($jour2), horaires($ailleurs)])->toBe($avant);
});

it('refuses a session that cannot take the student', function (): void {
    $jour1 = premierJour();
    $aina = passageDe('Aina');
    $refuser = fn (Seance $seance) => $this->actingAs($this->admin)->postJson(route('seances.deplacer', $jour1), ['passages' => [$aina->id], 'seance' => $seance->id])->assertUnprocessable();

    $refuser(journee('2026-12-17', [], ['statut' => 'annulee']));
    $refuser(journee('2026-11-20', []));
    $refuser(journee('2026-12-17', [], ['type' => 'soutenance']));
    $deja = journee('2026-12-17', []);
    Passage::factory()->for($deja)->for($aina->doctorant)->create(['debut' => '2026-12-17 08:00', 'fin' => '2026-12-17 08:10']);
    $refuser($deja)->assertJsonPath('conflits.0', fn (string $c) => str_contains($c, 'Déjà programmé'));
    $aina->doctorant->update(['statut' => 'suspendu']);
    $refuser(journee('2026-12-18', []))->assertJsonPath('conflits.0', fn (string $c) => str_contains($c, 'suspendu'));

    $this->postJson(route('seances.deplacer', $jour1), ['passages' => []])->assertJsonValidationErrors('passages');
    $this->postJson(route('seances.deplacer', $jour1), ['passages' => [$aina->id], 'moderateurs' => 'autre'])->assertJsonValidationErrors('moderateurs');
    $this->postJson(route('seances.deplacer', $deja), ['passages' => [$aina->id]])->assertJsonValidationErrors('passages.0');
    $this->postJson(route('seances.deplacer', $jour1), ['passages' => [$aina->id], 'avant' => $aina->id])->assertJsonValidationErrors('avant');
});

it('never takes an evaluated passage out of its session', function (): void {
    $jour1 = premierJour();
    $jour2 = journee('2026-12-17', []);
    ProcesVerbal::factory()->for(passageDe('Aina'))->create();

    $this->actingAs($this->admin)->postJson(route('seances.deplacer', $jour1), ['passages' => [passageDe('Aina')->id], 'seance' => $jour2->id])
        ->assertUnprocessable()->assertJsonPath('conflits.0', fn (string $c) => str_contains($c, 'déjà évalué'));
    expect($jour1->passages()->count())->toBe(4);
});

it('marks a registered student as a special case when moved among the candidates', function (): void {
    $jour1 = premierJour();
    $projets = journee('2026-12-18', [], ['type' => 'presentation_projet']);

    $this->actingAs($this->admin)->postJson(route('seances.deplacer', $jour1), ['passages' => [passageDe('Aina')->id], 'seance' => $projets->id])->assertOk();
    expect(passageDe('Aina')->cas_special)->toBeTrue()->and(horaires($projets))->toBe(['Aina' => '18 08:00 MATIN']);
});

it('says how many convened students have to be told about their new time', function (): void {
    $jour1 = premierJour();
    $jour1->passages()->with(['seance', 'intervenants'])->get()->each(fn (Passage $p) => $p->update(['convoque_le' => now(), 'convocation_empreinte' => $p->empreinteConvocation()]));

    $this->actingAs($this->admin)->postJson(route('seances.deplacer', $jour1), ['passages' => [passageDe('Chan')->id]])->assertOk()
        ->assertJsonPath('a_reconvoquer', 2)->assertJsonPath('data.passages.*.convocation', ['a_jour', 'a_jour', 'modifiee', 'modifiee']);
});

it('keeps the breaks when the order changes, and can close the gap of a removed passage', function (): void {
    $jour1 = premierJour();
    $ids = $jour1->passages()->pluck('id')->all();

    $this->actingAs($this->admin)->postJson(route('seances.replanifier', $jour1), ['ordre' => [$ids[0], $ids[2], $ids[1], $ids[3]]])->assertOk();
    expect(horaires($jour1))->toBe(['Aina' => '16 08:00 MATIN', 'Chan' => '16 08:10 SOIR', 'Bako' => '16 14:00 MATIN', 'Doda' => '16 14:10 SOIR']);

    $this->deleteJson(route('passages.destroy', [passageDe('Aina'), 'combler' => 1]))->assertOk();
    expect(array_map(fn (string $h): string => substr($h, 3, 5), horaires($jour1)))->toBe(['Chan' => '08:00', 'Bako' => '08:10', 'Doda' => '14:00']);

    $this->deleteJson(route('passages.destroy', passageDe('Chan')))->assertOk();
    expect(array_map(fn (string $h): string => substr($h, 3, 5), horaires($jour1)))->toBe(['Bako' => '08:10', 'Doda' => '14:00']);
});

it('lists the sessions where a passage can go', function (): void {
    $jour1 = premierJour();
    $jour2 = journee('2026-12-17', ['Elia' => ['08:00', null]]);
    journee('2026-11-20', []);
    journee('2026-12-18', [], ['type' => 'soutenance']);
    journee('2026-12-18', [], ['statut' => 'annulee']);

    $this->actingAs($this->admin)->getJson(route('seances.destinations', $jour1))->assertOk()
        ->assertJsonPath('data.*.id', [$jour2->id])->assertJsonPath('data.0.passages.0.heure_debut', '08:00')->assertJsonPath('data.0.passages.0.nom_complet', fn (string $n) => str_starts_with($n, 'ELIA'));
});

it('keeps moving passages for the school only', function (): void {
    $jour1 = premierJour();
    $aina = passageDe('Aina');
    $membre = User::factory()->membreEad()->create();
    $membre->equipesAccueil()->attach($this->equipe->id);

    foreach ([$membre, $aina->doctorant->user] as $compte) {
        $this->actingAs($compte)->postJson(route('seances.deplacer', $jour1), ['passages' => [$aina->id]])->assertForbidden();
        $this->actingAs($compte)->getJson(route('seances.destinations', $jour1))->assertForbidden();
    }
    expect(horaires($jour1)['Aina'])->toBe('16 08:00 MATIN');
});
