<?php

use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;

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
        ->assertJsonPath('data.1.roles', ['Modérateur']);
});

it('exports the session allowance to Word, with a line per person, the amount, an empty signature column and the total', function (): void {
    $matin = seanceAvecIntervenants([['RAKOTO Jean' => 'moderateur', 'ANDRY Paul' => 'moderateur']]);
    $soutenance = seanceAvecIntervenants([['RAKOTO Jean' => 'president', 'BEZARA Luc' => 'rapporteur_externe']], ['type' => 'soutenance', 'titre' => 'Soutenance de thèse', 'heure_debut' => '14:00']);

    $reponse = $this->actingAs($this->admin)->get(route('indemnites-seance.word', ['seances' => [$matin->id, $soutenance->id]]))->assertOk();
    $texte = texteWord($reponse->streamedContent());

    expect($reponse->headers->get('Content-Type'))->toContain('wordprocessingml')
        ->and($reponse->headers->get('Content-Disposition'))->toContain('indemnite-de-seance-2026-12-18.docx')
        ->and($texte)->toContain('INDEMNITÉ DE SÉANCE')
        ->toContain('Séminaire doctoral, Vendredi 18 décembre 2026 à 08h00, Amphi A')
        ->toContain('N°Nom et prénomMontantÉmargement')
        ->toContain('1ANDRY Paul100 000 Ar2BEZARA Luc100 000 Ar3RAKOTO Jean100 000 ArTotal300 000 Ar')
        ->toContain('Le Directeur')
        ->and(substr_count(texteWord($reponse->streamedContent(), brut: true), '<w:tblHeader/>'))->toBe(1);
});

it('takes the common amount, the amounts changed for one person and the persons removed', function (): void {
    $seance = seanceAvecIntervenants([['RAKOTO Jean' => 'moderateur', 'ANDRY Paul' => 'moderateur', 'BEZARA Luc' => 'moderateur']]);
    $andry = MembreEquipe::query()->firstWhere('nom', 'ANDRY Paul');
    $bezara = MembreEquipe::query()->firstWhere('nom', 'BEZARA Luc');

    $texte = texteWord($this->actingAs($this->admin)->get(route('indemnites-seance.word', [
        'seances' => [$seance->id], 'titre' => 'Indemnité des modérateurs', 'montant' => 50000, 'montants' => [$andry->id => 75000], 'retires' => [$bezara->id],
    ]))->assertOk()->streamedContent());

    expect($texte)->toContain('INDEMNITÉ DES MODÉRATEURS')
        ->toContain('1ANDRY Paul75 000 Ar2RAKOTO Jean50 000 ArTotal125 000 Ar')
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
    $this->getJson(route('indemnites-seance.word', ['seances' => [999]]))->assertUnprocessable()->assertJsonValidationErrors('seances.0');
    $this->getJson(route('indemnites-seance.word', ['seances' => [$vide->id]]))->assertNotFound();
});
