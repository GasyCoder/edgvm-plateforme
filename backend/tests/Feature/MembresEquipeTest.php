<?php

use App\Models\EquipeAccueil;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use Illuminate\Http\UploadedFile;

beforeEach(function (): void {
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
});

function fichierMembres(array $lignes): UploadedFile
{
    $contenu = "\xEF\xBB\xBF".implode("\n", array_map(fn (array $ligne) => implode(';', $ligne), [
        ['Grade', 'Nom complet', 'Fonction', 'Équipe', 'Spécialité', 'Établissement', 'E-mail', 'Téléphone'],
        ...$lignes,
    ]));

    return UploadedFile::fake()->createWithContent('membres.csv', $contenu);
}

it('lists every team member with filters on team, outsiders, function and search', function (): void {
    $autre = EquipeAccueil::factory()->create(['sigle' => 'EAD 2']);
    MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RAKOTO Eliot', 'titre' => 'Pr']);
    MembreEquipe::factory()->for($autre)->membre()->create(['nom' => 'BEMA Lova']);
    MembreEquipe::factory()->exterieur()->create(['nom' => 'ZAFY Paul', 'email' => 'paul.zafy@univ.mg']);

    $this->actingAs($this->admin)->getJson(route('membres-equipe.index'))
        ->assertOk()
        ->assertJsonPath('data.*.nom', ['BEMA Lova', 'RAKOTO Eliot', 'ZAFY Paul'])
        ->assertJsonPath('data.1.equipe.sigle', 'EAD 1')
        ->assertJsonPath('data.2.equipe', null)
        ->assertJsonPath('meta.total', 3);

    $this->actingAs($this->admin)->getJson(route('membres-equipe.index', ['equipe' => $this->equipe->id]))->assertJsonPath('data.*.nom', ['RAKOTO Eliot']);
    $this->actingAs($this->admin)->getJson(route('membres-equipe.index', ['equipe' => 'sans']))->assertJsonPath('data.*.nom', ['ZAFY Paul']);
    $this->actingAs($this->admin)->getJson(route('membres-equipe.index', ['fonction' => 'membre']))->assertJsonPath('data.*.nom', ['BEMA Lova', 'ZAFY Paul']);
    $this->actingAs($this->admin)->getJson(route('membres-equipe.index', ['recherche' => 'univ.mg']))->assertJsonPath('data.*.nom', ['ZAFY Paul']);
});

it('creates a team member with or without a team, and refuses a duplicate e-mail', function (): void {
    $this->actingAs($this->admin)->postJson(route('membres-equipe.creer'), ['titre' => 'Dr', 'nom' => 'RABE Hery', 'fonction' => 'membre', 'email' => 'Hery@Exemple.mg'])
        ->assertCreated()->assertJsonPath('data.equipe_accueil_id', null)->assertJsonPath('data.email', 'hery@exemple.mg');

    $this->actingAs($this->admin)->postJson(route('membres-equipe.creer'), ['nom' => 'RAKOTO Jean', 'fonction' => 'encadrant', 'equipe_accueil_id' => $this->equipe->id])
        ->assertCreated()->assertJsonPath('data.equipe.sigle', 'EAD 1');

    $this->actingAs($this->admin)->postJson(route('membres-equipe.creer'), ['nom' => 'Autre', 'fonction' => 'membre', 'email' => 'hery@exemple.mg'])
        ->assertUnprocessable()->assertJsonValidationErrors(['email' => 'déjà celle d\'un autre membre']);

    $hery = MembreEquipe::query()->where('email', 'hery@exemple.mg')->sole();
    $this->actingAs($this->admin)->putJson(route('membres-equipe.update', $hery), ['nom' => 'RABE Hery', 'fonction' => 'membre', 'email' => 'hery@exemple.mg', 'equipe_accueil_id' => $this->equipe->id])
        ->assertOk()->assertJsonPath('data.equipe.sigle', 'EAD 1');
});

it('rejects an invalid team member', function (array $donnees, string $champ): void {
    $this->actingAs($this->admin)->postJson(route('membres-equipe.creer'), [...['nom' => 'RABE Hery', 'fonction' => 'membre'], ...$donnees])
        ->assertUnprocessable()->assertJsonValidationErrors($champ);
})->with([
    'sans nom' => [['nom' => ''], 'nom'],
    'fonction inconnue' => [['fonction' => 'doyen'], 'fonction'],
    'équipe inconnue' => [['equipe_accueil_id' => 999], 'equipe_accueil_id'],
    'e-mail faux' => [['email' => 'hery'], 'email'],
]);

it('refuses to delete a person still scheduled in a session', function (): void {
    $membre = MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RAKOTO Eliot', 'titre' => 'Pr']);
    $passage = Passage::factory()->for(Seance::factory())->create();
    $passage->intervenants()->attach($membre->id, ['role' => 'jury']);

    $this->actingAs($this->admin)->deleteJson(route('membres-equipe.destroy', $membre))
        ->assertConflict()->assertJsonPath('message', fn (string $texte) => str_contains($texte, 'Pr RAKOTO Eliot'));

    $passage->intervenants()->detach();
    $this->actingAs($this->admin)->deleteJson(route('membres-equipe.destroy', $membre))->assertNoContent();
});

it('exports the filtered list in CSV and Excel', function (): void {
    MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RAKOTO Eliot', 'titre' => 'Pr', 'email' => 'eliot@exemple.mg']);
    MembreEquipe::factory()->exterieur()->create(['nom' => 'ZAFY Paul']);

    $csv = $this->actingAs($this->admin)->get(route('membres-equipe.export', ['format' => 'csv', 'equipe' => $this->equipe->id]))->assertOk()->streamedContent();
    expect($csv)->toContain('Grade;"Nom complet";Fonction')
        ->toContain('Pr;"RAKOTO Eliot";Encadrant;"EAD 1"')
        ->not->toContain('ZAFY');

    $this->actingAs($this->admin)->get(route('membres-equipe.export', ['format' => 'xlsx']))->assertOk()->assertDownload();
    $this->actingAs($this->admin)->get(route('membres-equipe.modele-import'))->assertOk()->assertDownload('modele-import-membres-equipe.csv');
});

it('checks an import file first, then creates new people and updates known ones', function (): void {
    $connu = MembreEquipe::factory()->for($this->equipe)->membre()->create(['nom' => 'RAKOTO Eliot', 'email' => 'eliot@exemple.mg', 'specialite' => 'Chimie']);
    $fichier = fn () => fichierMembres([
        ['Pr', 'RAKOTO Eliot', 'Responsable', 'EAD 1', '', '', 'ELIOT@exemple.mg', ''],
        ['Dr', 'RABE Hery', '', '', 'Écologie', 'Université d\'Antananarivo', 'hery@exemple.mg', '034 12 345 67'],
        ['Dr', 'BEMA Lova', 'Doyen', 'EAD 9', '', '', 'lova', ''],
        ['', 'RABE Hery bis', '', '', '', '', 'hery@exemple.mg', ''],
    ]);

    $this->actingAs($this->admin)->post(route('membres-equipe.import'), ['fichier' => $fichier(), 'simulation' => '1'], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.valides', 2)
        ->assertJsonPath('data.a_creer', 1)
        ->assertJsonPath('data.a_mettre_a_jour', 1)
        ->assertJsonPath('data.apercu.0.action', 'mise_a_jour')
        ->assertJsonPath('data.erreurs.0.ligne', 4)
        ->assertJsonCount(3, 'data.erreurs.0.erreurs')
        ->assertJsonPath('data.erreurs.1.erreurs.0', 'Même personne que la ligne 3.');
    expect(MembreEquipe::query()->count())->toBe(1);

    $this->actingAs($this->admin)->post(route('membres-equipe.import'), ['fichier' => $fichier()], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.crees', 1)->assertJsonPath('data.mis_a_jour', 1);

    $connu->refresh();
    expect($connu->fonction->value)->toBe('responsable')
        ->and($connu->titre)->toBe('Pr')
        ->and($connu->specialite)->toBe('Chimie');
    $hery = MembreEquipe::query()->where('email', 'hery@exemple.mg')->sole();
    expect($hery->equipe_accueil_id)->toBeNull()
        ->and($hery->fonction->value)->toBe('membre')
        ->and($hery->telephone)->toBe('+261341234567');
});

it('refuses an import file without the name column', function (): void {
    $fichier = UploadedFile::fake()->createWithContent('membres.csv', "Grade;E-mail\nPr;a@b.mg");

    $this->actingAs($this->admin)->post(route('membres-equipe.import'), ['fichier' => $fichier, 'simulation' => '1'], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['fichier' => 'Nom complet']);
});

it('keeps the team members directory for the school only', function (string $role): void {
    $utilisateur = User::factory()->{$role}()->create();
    $membre = MembreEquipe::factory()->for($this->equipe)->create();

    $this->actingAs($utilisateur)->getJson(route('membres-equipe.index'))->assertForbidden();
    $this->actingAs($utilisateur)->postJson(route('membres-equipe.creer'), ['nom' => 'RABE Hery', 'fonction' => 'membre'])->assertForbidden();
    $this->actingAs($utilisateur)->putJson(route('membres-equipe.update', $membre), ['nom' => 'RABE Hery', 'fonction' => 'membre'])->assertForbidden();
    $this->actingAs($utilisateur)->deleteJson(route('membres-equipe.destroy', $membre))->assertForbidden();
    $this->actingAs($utilisateur)->post(route('membres-equipe.import'), ['fichier' => fichierMembres([])], ['Accept' => 'application/json'])->assertForbidden();
    $this->actingAs($utilisateur)->get(route('membres-equipe.export', ['format' => 'csv']))->assertForbidden();
})->with(['membreEad', 'doctorant']);
