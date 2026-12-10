<?php

use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\User;

/**
 * Dossier modifié avec les colonnes du canevas du Ministère.
 *
 * @param  array<string, mixed>  $valeurs
 * @return array<string, mixed>
 */
function dossierCanevas(Doctorant $doctorant, array $valeurs = []): array
{
    return [
        'nom' => $doctorant->nom,
        'prenoms' => $doctorant->prenoms,
        'email' => $doctorant->user->email,
        'equipe_accueil_id' => $doctorant->equipe_accueil_id,
        'statut' => 'actif',
        'nom_mere' => 'RAZAFY Marie',
        'piece_delivree_le' => '2009-02-25',
        'piece_delivree_a' => 'Mahajanga I',
        'bac_annee' => 2008,
        'bac_serie' => 'D',
        'est_boursier' => true,
        'taux_bourse' => 25,
        'bourse_demandee_le' => '2025-11-03',
        'bourse_reference' => 'BRS-2025-12',
        ...$valeurs,
    ];
}

it('saves the canevas fields of a doctoral student', function (): void {
    $doctorant = Doctorant::factory()->create();
    $admin = superAdmin();

    $this->actingAs($admin)->putJson(route('doctorants.update', $doctorant), dossierCanevas($doctorant))->assertOk();

    $this->actingAs($admin)->getJson(route('doctorants.show', $doctorant))
        ->assertOk()
        ->assertJsonPath('data.nom_mere', 'RAZAFY Marie')
        ->assertJsonPath('data.piece_delivree_le', '2009-02-25')
        ->assertJsonPath('data.piece_delivree_a', 'Mahajanga I')
        ->assertJsonPath('data.bac_annee', 2008)
        ->assertJsonPath('data.bac_serie', 'D')
        ->assertJsonPath('data.taux_bourse', 25)
        ->assertJsonPath('data.bourse_demandee_le', '2025-11-03')
        ->assertJsonPath('data.bourse_reference', 'BRS-2025-12');
});

it('hides the canevas fields from a team member', function (): void {
    $equipe = EquipeAccueil::factory()->create();
    $doctorant = Doctorant::factory()->dansEquipe($equipe)->create(['nom_mere' => 'RAZAFY Marie', 'bac_annee' => 2008, 'piece_delivree_le' => '2009-02-25', 'taux_bourse' => 25]);

    $this->actingAs(User::factory()->membreEad($equipe)->create())->getJson(route('doctorants.show', $doctorant))
        ->assertOk()
        ->assertJsonMissingPath('data.nom_mere')
        ->assertJsonMissingPath('data.piece_delivree_le')
        ->assertJsonMissingPath('data.bac_annee')
        ->assertJsonMissingPath('data.taux_bourse');
});

it('shows the canevas fields to the student himself', function (): void {
    $doctorant = Doctorant::factory()->create(['nom_mere' => 'RAZAFY Marie', 'bac_serie' => 'A2']);

    $this->actingAs($doctorant->user)->getJson(route('doctorants.show', $doctorant))
        ->assertOk()
        ->assertJsonPath('data.nom_mere', 'RAZAFY Marie')
        ->assertJsonPath('data.bac_serie', 'A2');
});

it('rejects invalid canevas values', function (string $champ, mixed $valeur): void {
    $doctorant = Doctorant::factory()->create();

    $this->actingAs(superAdmin())->putJson(route('doctorants.update', $doctorant), dossierCanevas($doctorant, [$champ => $valeur]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($champ);
})->with([
    'bac trop ancien' => ['bac_annee', 1900],
    'bac dans le futur' => fn () => ['bac_annee', now()->year + 1],
    'taux au dessus de 100' => ['taux_bourse', 150],
    'délivrance dans le futur' => fn () => ['piece_delivree_le', now()->addDay()->toDateString()],
]);

it('defaults the repeat code to nouveau for a first registration', function (): void {
    $doctorant = Doctorant::factory()->create();

    $this->actingAs(superAdmin())->postJson(route('inscriptions.store', $doctorant), [
        'annee_universitaire_id' => anneeCourante()->id, 'niveau' => 'D1', 'statut' => 'validee',
    ])->assertCreated()
        ->assertJsonPath('data.code_redoublement', 'nouveau')
        ->assertJsonPath('data.code_redoublement_libelle', 'N (Nouveau)');
});

it('stores the repeat code given on a registration', function (): void {
    $doctorant = Doctorant::factory()->create();

    $this->actingAs(superAdmin())->postJson(route('inscriptions.store', $doctorant), [
        'annee_universitaire_id' => anneeCourante()->id, 'niveau' => 'D2', 'statut' => 'validee', 'code_redoublement' => 'redoublant',
    ])->assertCreated()->assertJsonPath('data.code_redoublement', 'redoublant');

    expect($doctorant->inscriptions()->sole()->code_redoublement->value)->toBe('redoublant');
});

it('accepts the empty canevas fields sent by the form', function (): void {
    $doctorant = Doctorant::factory()->create(['bac_annee' => 2008, 'taux_bourse' => 25]);

    $this->actingAs(superAdmin())->putJson(route('doctorants.update', $doctorant), dossierCanevas($doctorant, [
        'bac_annee' => '', 'taux_bourse' => '', 'piece_delivree_le' => '', 'bourse_demandee_le' => '', 'nom_mere' => '',
    ]))->assertOk();

    expect($doctorant->fresh())->bac_annee->toBeNull()->taux_bourse->toBeNull()->nom_mere->toBeNull();
});
