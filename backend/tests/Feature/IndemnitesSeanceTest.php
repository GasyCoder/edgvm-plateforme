<?php

use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Support\IndemnitesSeance;

beforeEach(function (): void {
    $this->travelTo('2026-12-17 10:00');
    $this->admin = superAdmin();
    $this->equipe = EquipeAccueil::factory()->create();
});

/**
 * Séance avec un passage par liste de personnes : [nom => rôle].
 *
 * @param  array<int, array<string, string>>  $passages
 */
function seanceAvecIntervenants(array $passages, array $seance = []): Seance
{
    $seance = Seance::factory()->create(['titre' => 'Séminaire doctoral', 'date' => '2026-12-18', 'heure_debut' => '08:00', 'lieu' => 'Amphi A', ...$seance]);
    foreach ($passages as $rang => $personnes) {
        $heure = sprintf('%02d', 8 + $rang);
        $passage = Passage::factory()->for($seance)->for(Doctorant::factory())->entre("{$seance->date->toDateString()} {$heure}:00", "{$seance->date->toDateString()} {$heure}:30")->create();
        foreach ($personnes as $nom => $role) {
            $membre = MembreEquipe::query()->firstWhere('nom', $nom) ?? MembreEquipe::factory()->create(['nom' => $nom, 'titre' => 'Pr']);
            $passage->intervenants()->attach($membre->id, ['role' => $role]);
        }
    }

    return $seance;
}

it('lists the sessions with moderators, and each moderator once, in alphabetical order', function (): void {
    $seance = seanceAvecIntervenants([['RAKOTO Jean' => 'moderateur', 'ANDRY Paul' => 'moderateur'], ['RAKOTO Jean' => 'moderateur']]);
    seanceAvecIntervenants([], ['titre' => 'Sans modérateur']);
    seanceAvecIntervenants([['RABE Hery' => 'moderateur']], ['titre' => 'Annulée', 'statut' => 'annulee']);

    $this->actingAs($this->admin)->getJson(route('indemnites-seance.index'))
        ->assertOk()
        ->assertJsonCount(1, 'seances')
        ->assertJsonPath('seances.0.id', $seance->id)
        ->assertJsonPath('seances.0.personnes', 2)
        ->assertJsonPath('montant', 100000);

    $this->getJson(route('indemnites-seance.personnes', ['seances' => [$seance->id]]))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.nom', 'ANDRY Paul')
        ->assertJsonPath('data.1.nom', 'RAKOTO Jean')
        ->assertJsonPath('data.1.passages', 2)
        ->assertJsonPath('data.1.roles', ['Modérateur'])
        ->assertJsonPath('data.1.jours', 1);
});

it('exports the payment statement to Word, with the title, the period, the unit price, the amount per day and the total', function (): void {
    $premierJour = seanceAvecIntervenants([['RAKOTO Jean' => 'moderateur', 'ANDRY Paul' => 'moderateur']], ['date' => '2026-12-16']);
    $secondJour = seanceAvecIntervenants([['RAKOTO Jean' => 'moderateur', 'BEZARA Luc' => 'moderateur']], ['date' => '2026-12-17']);

    $reponse = $this->actingAs($this->admin)->get(route('indemnites-seance.word', ['seances' => [$premierJour->id, $secondJour->id]]))->assertOk();
    $texte = texteWord($reponse->streamedContent());

    expect($reponse->headers->get('Content-Type'))->toContain('wordprocessingml')
        ->and($reponse->headers->get('Content-Disposition'))->toContain('etat-de-paiement-indemnites-2026-12-16.docx')
        ->and($texte)->toContain("ETAT DE PAIEMENT DE DEPENSE D'INDEMNITE DES ENSEIGNANTS ET DES PAT DURANT LA JOURNEE PORTE OUVERTE DE L'EDGVMDU 16 AU 17 DÉCEMBRE 2026")
        ->toContain('N°Nom du bénéficiairePU en AriaryMontantCIN + Émargement')
        ->toContain('1ANDRY Paul100 000100 000 Ar2BEZARA Luc100 000100 000 Ar3RAKOTO Jean100 000200 000 ArTotal400 000 Ar')
        ->toContain('Arrêté le présent état à la somme de : QUATRE CENT MILLE ARIARY (400 000 Ar).Fait à')
        ->toContain('Le Directeur')
        ->and(substr_count(texteWord($reponse->streamedContent(), brut: true), '<w:tblHeader/>'))->toBe(1);
});

it('writes the period of the sessions in words', function (string $debut, string $fin, string $periode): void {
    $seances = collect([Seance::factory()->make(['date' => $debut]), Seance::factory()->make(['date' => $fin])]);

    expect(IndemnitesSeance::periodeDes($seances))->toBe($periode);
})->with([
    'one day' => ['2026-12-16', '2026-12-16', 'LE 16 DÉCEMBRE 2026'],
    'same month' => ['2026-12-17', '2026-12-16', 'DU 16 AU 17 DÉCEMBRE 2026'],
    'two months' => ['2026-11-30', '2026-12-01', 'DU 30 NOVEMBRE AU 1ER DÉCEMBRE 2026'],
    'two years' => ['2026-12-31', '2027-01-02', 'DU 31 DÉCEMBRE 2026 AU 2 JANVIER 2027'],
]);

it('writes the total in words', function (int $montant, string $lettres): void {
    expect(IndemnitesSeance::sommeEnLettres($montant))->toBe($lettres);
})->with([
    [3_000_000, "trois millions d'Ariary"],
    [1_600_000, 'un million six cent mille Ariary'],
    [280_000, 'deux cent quatre-vingt mille Ariary'],
    [100_000, 'cent mille Ariary'],
    [2_000_000_000, "deux milliards d'Ariary"],
]);

it('takes the title, the period, the common unit price, the price and the days changed for one person and the persons removed', function (): void {
    $seance = seanceAvecIntervenants([['RAKOTO Jean' => 'moderateur', 'ANDRY Paul' => 'moderateur', 'BEZARA Luc' => 'moderateur']]);
    $andry = MembreEquipe::query()->firstWhere('nom', 'ANDRY Paul');
    $rakoto = MembreEquipe::query()->firstWhere('nom', 'RAKOTO Jean');
    $bezara = MembreEquipe::query()->firstWhere('nom', 'BEZARA Luc');

    $texte = texteWord($this->actingAs($this->admin)->get(route('indemnites-seance.word', [
        'seances' => [$seance->id], 'titre' => 'Indemnité des modérateurs', 'periode' => 'du 18 décembre', 'montant' => 50000,
        'montants' => [$andry->id => 75000], 'jours' => [$rakoto->id => 2], 'retires' => [$bezara->id],
    ]))->assertOk()->streamedContent());

    expect($texte)->toContain('INDEMNITÉ DES MODÉRATEURSDU 18 DÉCEMBRE')
        ->toContain('1ANDRY Paul75 00075 000 Ar2RAKOTO Jean50 000100 000 ArTotal175 000 Ar')
        ->not->toContain('BEZARA');
});

it('keeps the allowances for the school, and refuses an empty choice or a wrong amount', function (): void {
    $seance = seanceAvecIntervenants([['RAKOTO Jean' => 'moderateur']]);
    $vide = seanceAvecIntervenants([]);

    foreach ([User::factory()->membreEad($this->equipe)->create(), Doctorant::factory()->create()->user] as $compte) {
        $this->actingAs($compte)->getJson(route('indemnites-seance.index'))->assertForbidden();
        $this->actingAs($compte)->getJson(route('indemnites-seance.personnes', ['seances' => [$seance->id]]))->assertForbidden();
        $this->actingAs($compte)->get(route('indemnites-seance.word', ['seances' => [$seance->id]]))->assertForbidden();
    }

    $this->actingAs($this->admin)->getJson(route('indemnites-seance.word'))->assertUnprocessable()->assertJsonValidationErrors(['seances' => 'Choisissez au moins une séance.']);
    $this->getJson(route('indemnites-seance.word', ['seances' => [$seance->id], 'montant' => -5]))->assertUnprocessable()->assertJsonValidationErrors('montant');
    $this->getJson(route('indemnites-seance.word', ['seances' => [$seance->id], 'montants' => [1 => 'beaucoup']]))->assertUnprocessable()->assertJsonValidationErrors('montants.1');
    $this->getJson(route('indemnites-seance.word', ['seances' => [$seance->id], 'jours' => [1 => 0]]))->assertUnprocessable()->assertJsonValidationErrors('jours.1');
    $this->getJson(route('indemnites-seance.word', ['seances' => [999]]))->assertUnprocessable()->assertJsonValidationErrors('seances.0');
    $this->getJson(route('indemnites-seance.word', ['seances' => [$vide->id]]))->assertNotFound();
});
