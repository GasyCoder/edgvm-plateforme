<?php

use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * Nouveau dossier avec le dernier diplôme et l'université qui l'a délivré.
 *
 * @param  array<string, mixed>  $valeurs
 * @return array<string, mixed>
 */
function dossierAvecDiplome(array $valeurs = []): array
{
    return [
        'nom' => 'RAKOTO',
        'prenoms' => 'Jean',
        'email' => 'jean.rakoto@exemple.mg',
        'equipe_accueil_id' => EquipeAccueil::factory()->create()->id,
        'envoyer_invitation' => false,
        'diplome' => 'Master 2 en Biologie',
        'universite_diplome' => "Université d'Antsirabe",
        ...$valeurs,
    ];
}

it('saves the diploma and its university for a new file', function (string $statut): void {
    $admin = superAdmin();
    anneeCourante();

    $id = $this->actingAs($admin)->postJson(route('doctorants.store'), dossierAvecDiplome(['statut' => $statut]))
        ->assertCreated()
        ->assertJsonPath('data.statut', $statut)
        ->assertJsonPath('data.diplome', 'Master 2 en Biologie')
        ->assertJsonPath('data.universite_diplome', "Université d'Antsirabe")
        ->json('data.id');

    expect(Doctorant::query()->where('uuid', $id)->sole())
        ->diplome->toBe('Master 2 en Biologie')
        ->universite_diplome->toBe("Université d'Antsirabe");
})->with(['doctorant' => 'actif', 'candidat' => 'candidat']);

it('updates then empties the diploma', function (): void {
    $doctorant = Doctorant::factory()->create(['diplome' => 'DEA', 'universite_diplome' => 'Université de Toliara']);
    $envoyer = fn (array $valeurs) => $this->actingAs(superAdmin())->putJson(route('doctorants.update', $doctorant), dossierAvecDiplome(['statut' => 'actif', ...$valeurs]))->assertOk();

    $envoyer(['diplome' => 'Master 2']);
    expect($doctorant->fresh()->diplome)->toBe('Master 2');

    $envoyer(['diplome' => null, 'universite_diplome' => null]);
    expect($doctorant->fresh())->diplome->toBeNull()->universite_diplome->toBeNull();
});

it('rejects a diploma or a university that is too long', function (string $champ): void {
    $this->actingAs(superAdmin())->postJson(route('doctorants.store'), dossierAvecDiplome([$champ => str_repeat('a', 191), 'etape' => 'identite']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($champ);
})->with(['diplome', 'universite_diplome']);

it('shows the diploma to the student himself and hides it from a team member', function (): void {
    $equipe = EquipeAccueil::factory()->create();
    $doctorant = Doctorant::factory()->dansEquipe($equipe)->create(['diplome' => 'DEA', 'universite_diplome' => 'Université de Toliara']);

    $this->actingAs($doctorant->user)->getJson(route('doctorants.show', $doctorant))
        ->assertOk()->assertJsonPath('data.diplome', 'DEA')->assertJsonPath('data.universite_diplome', 'Université de Toliara');

    $this->actingAs(User::factory()->membreEad($equipe)->create())->getJson(route('doctorants.show', $doctorant))
        ->assertOk()->assertJsonMissingPath('data.diplome')->assertJsonMissingPath('data.universite_diplome');
});

it('proposes every value already typed, for doctoral students and candidates', function (): void {
    Doctorant::factory()->create(['diplome' => 'Master 2 en Biologie', 'universite_diplome' => "Université d'Antsirabe"]);
    Doctorant::factory()->create(['statut' => 'candidat', 'diplome' => 'Diplôme de vétérinaire', 'universite_diplome' => 'Université de Liège']);

    $donnees = $this->actingAs(superAdmin())->getJson(route('doctorants.suggestions-diplome'))->assertOk()->json('data');

    expect($donnees['diplome'])->toContain('Master 2 en Biologie', 'Diplôme de vétérinaire')
        ->and($donnees['universite_diplome'])->toContain("Université d'Antsirabe", 'Université de Liège', 'Université de Mahajanga');
});

it('proposes a value once, in its most used spelling', function (): void {
    Doctorant::factory()->count(2)->create(['universite_diplome' => 'Université de Liège']);
    Doctorant::factory()->create(['universite_diplome' => 'universite  de LIEGE']);

    $universites = collect($this->actingAs(superAdmin())->getJson(route('doctorants.suggestions-diplome'))->json('data.universite_diplome'));

    expect($universites->filter(fn (string $nom) => preg_match('/li[eè]ge/iu', $nom) === 1)->values()->all())->toBe(['Université de Liège']);
});

it('keeps the suggestions for the administration', function (): void {
    $this->getJson(route('doctorants.suggestions-diplome'))->assertUnauthorized();
    $this->actingAs(Doctorant::factory()->create()->user)->getJson(route('doctorants.suggestions-diplome'))->assertForbidden();
    $this->actingAs(User::factory()->membreEad(EquipeAccueil::factory()->create())->create())->getJson(route('doctorants.suggestions-diplome'))->assertForbidden();
});

it('imports the diploma of doctoral students and candidates', function (bool $candidats): void {
    anneeCourante();
    EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $fichier = UploadedFile::fake()->createWithContent('import.csv', "Nom;E-mail;Équipe;Diplôme;Université de délivrance\nRAKOTO;jean.rakoto@exemple.mg;EAD 1;DEA;Université de Toliara\n");

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => $fichier, 'simulation' => '0', 'candidats' => $candidats ? '1' : '0'], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.crees', 1);

    expect(Doctorant::query()->sole())->diplome->toBe('DEA')->universite_diplome->toBe('Université de Toliara');
})->with(['doctorants' => false, 'candidats' => true]);

it('completes the diploma of an existing file from a CSV file', function (): void {
    $doctorant = Doctorant::factory()->create();
    $fichier = UploadedFile::fake()->createWithContent('maj.csv', "E-mail;Dernier diplôme;Université du diplôme\n{$doctorant->user->email};Master 2;Université de Fianarantsoa\n");

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => $fichier, 'simulation' => '0', 'mise_a_jour' => '1'], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.crees', 1);

    expect($doctorant->fresh())->diplome->toBe('Master 2')->universite_diplome->toBe('Université de Fianarantsoa');
});

it('writes the diploma in the exports of the administration only', function (): void {
    $equipe = EquipeAccueil::factory()->create();
    Doctorant::factory()->dansEquipe($equipe)->create(['diplome' => 'DEA de chimie', 'universite_diplome' => 'Université de Liège']);
    Doctorant::factory()->create(['statut' => 'candidat', 'diplome' => 'Master en droit', 'universite_diplome' => 'Université de Namur']);

    expect($this->actingAs(superAdmin())->get(route('doctorants.export'))->streamedContent())
        ->toContain('Diplôme')->toContain('DEA de chimie')->toContain('Université de Liège')
        ->and($this->get(route('candidats.export', ['format' => 'csv']))->streamedContent())->toContain('Master en droit')->toContain('Université de Namur')
        ->and($this->actingAs(User::factory()->membreEad($equipe)->create())->get(route('doctorants.export'))->streamedContent())
        ->not->toContain('DEA de chimie')->not->toContain('Université de Liège');
});
