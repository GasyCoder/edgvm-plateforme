<?php

use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\User;

it('saves only the field that was changed', function (string $statut): void {
    $doctorant = Doctorant::factory()->create(['statut' => $statut, 'diplome' => 'DEA', 'bac_serie' => 'D', 'adresse' => 'Lot 12']);
    $doctorant->user->update(['telephone' => '+261341234567']);
    $avant = $doctorant->fresh();

    $this->actingAs(superAdmin())->patchJson(route('doctorants.update', $doctorant), ['diplome' => 'Master 2'])
        ->assertOk()->assertJsonPath('data.diplome', 'Master 2');

    expect($doctorant->fresh()->only(['nom', 'matricule', 'equipe_accueil_id', 'statut', 'bac_serie', 'adresse', 'visible_annuaire']))
        ->toEqual($avant->only(['nom', 'matricule', 'equipe_accueil_id', 'statut', 'bac_serie', 'adresse', 'visible_annuaire']))
        ->and($doctorant->user->fresh()->only(['email', 'telephone']))->toBe($avant->user->only(['email', 'telephone']));
})->with(['doctorant' => 'actif', 'candidat' => 'candidat']);

it('keeps the account in sync with a changed name, e-mail or phone number', function (): void {
    $doctorant = Doctorant::factory()->create(['nom' => 'RABE', 'prenoms' => 'Hery']);
    $admin = superAdmin();

    $this->actingAs($admin)->patchJson(route('doctorants.update', $doctorant), ['nom' => ' RAKOTO '])->assertOk();
    $this->actingAs($admin)->patchJson(route('doctorants.update', $doctorant), ['email' => 'Nouveau@Exemple.mg '])->assertOk();
    $this->actingAs($admin)->patchJson(route('doctorants.update', $doctorant), ['telephone' => '034 12 345 67'])->assertOk();

    expect($doctorant->fresh()->nom)->toBe('RAKOTO')
        ->and($doctorant->user->fresh())->name->toBe($doctorant->fresh()->nomComplet())->email->toBe('nouveau@exemple.mg')->telephone->toBe('+261341234567');
});

it('empties an optional field', function (): void {
    $doctorant = Doctorant::factory()->create(['diplome' => 'DEA']);
    $doctorant->user->update(['telephone' => '+261341234567']);

    $this->actingAs(superAdmin())->patchJson(route('doctorants.update', $doctorant), ['diplome' => null, 'telephone' => null])->assertOk();

    expect($doctorant->fresh()->diplome)->toBeNull()->and($doctorant->user->fresh()->telephone)->toBeNull();
});

it('refuses an invalid value and changes nothing', function (string $champ, mixed $valeur): void {
    User::factory()->create(['email' => 'pris@exemple.mg']);
    $doctorant = Doctorant::factory()->create(['diplome' => 'DEA']);

    $this->actingAs(superAdmin())->patchJson(route('doctorants.update', $doctorant), ['diplome' => 'Master 2', $champ => $valeur])
        ->assertUnprocessable()->assertOnlyJsonValidationErrors($champ);

    expect($doctorant->fresh()->diplome)->toBe('DEA');
})->with([
    'nom vide' => ['nom', ''],
    'matricule vide' => ['matricule', ''],
    'adresse déjà prise' => ['email', 'pris@exemple.mg'],
    'équipe vide' => ['equipe_accueil_id', null],
    'statut inconnu' => ['statut', 'parti'],
    'année du bac' => ['bac_annee', 19],
]);

it('keeps the automatic saving for the administration', function (): void {
    $equipe = EquipeAccueil::factory()->create();
    $doctorant = Doctorant::factory()->dansEquipe($equipe)->create(['diplome' => 'DEA']);

    $this->patchJson(route('doctorants.update', $doctorant), ['diplome' => 'Master 2'])->assertUnauthorized();
    foreach ([$doctorant->user, Doctorant::factory()->create()->user, User::factory()->membreEad($equipe)->create()] as $personne) {
        $this->actingAs($personne)->patchJson(route('doctorants.update', $doctorant), ['diplome' => 'Master 2'])->assertForbidden();
    }

    expect($doctorant->fresh()->diplome)->toBe('DEA');
});
