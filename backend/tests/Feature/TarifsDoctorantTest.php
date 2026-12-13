<?php

use App\Enums\NiveauDoctorat;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\TypeFrais;
use App\Models\User;

beforeEach(function (): void {
    $this->annee = anneeCourante();
    TypeFrais::query()->update(['actif' => false]);
    $this->doctorant = Doctorant::factory()->create();
    $this->tarifs = fn () => $this->actingAs($this->doctorant->user)->getJson(route('doctorants.finances', $this->doctorant))->assertOk()->json('data.tarifs');
});

it('shows a doctoral student the fees the school chose to show', function (): void {
    TypeFrais::factory()->create(['libelle' => 'Tee-shirt', 'montant' => 50_000, 'ordre' => 1]);
    TypeFrais::factory()->create(['libelle' => 'Caché', 'montant' => 10_000, 'visible_doctorants' => false]);
    TypeFrais::factory()->create(['libelle' => 'Désactivé', 'montant' => 10_000, 'actif' => false]);
    TypeFrais::factory()->create(['libelle' => 'Sans montant', 'montant' => 0]);

    expect(($this->tarifs)())->toHaveCount(1)
        ->and(($this->tarifs)()[0])->toMatchArray(['libelle' => 'Tee-shirt', 'montant' => 50_000, 'niveau' => null, 'montants_niveaux' => null]);
});

it('gives the amount of the student level, with the other levels when they differ', function (): void {
    $niveaux = ['D1' => 1_500_000, 'D2' => 1_200_000, 'D3' => 1_000_000, 'derogation' => 2_000_000];
    tarifsInscription($niveaux)->update(['actif' => true]);

    expect(($this->tarifs)()[0])->toMatchArray(['montant' => null, 'niveau' => null, 'montants_niveaux' => $niveaux]);

    $inscription = Inscription::factory()->for($this->doctorant)->for($this->annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create();
    expect(($this->tarifs)()[0])->toMatchArray(['montant' => 1_200_000, 'niveau' => 'D2']);

    $inscription->update(['niveau' => 'D3', 'est_derogation' => true]);
    expect(($this->tarifs)()[0])->toMatchArray(['montant' => 2_000_000, 'niveau' => 'derogation']);
});

it('gives a single amount when every level pays the same', function (): void {
    tarifsInscription(['D1' => 1_000_000, 'D2' => 1_000_000, 'D3' => 1_000_000, 'derogation' => 1_000_000])->update(['actif' => true]);

    expect(($this->tarifs)()[0])->toMatchArray(['montant' => 1_000_000, 'montants_niveaux' => null]);
});

it('lets only the administration show or hide a fee', function (): void {
    $type = TypeFrais::factory()->create(['montant' => 50_000]);

    $this->actingAs(superAdmin())->patchJson(route('types-frais.visibilite', $type), ['visible_doctorants' => false])
        ->assertOk()->assertJsonPath('data.visible_doctorants', false)->assertJsonPath('data.montant', 50_000);
    expect(($this->tarifs)())->toBe([]);

    $this->actingAs(superAdmin())->patchJson(route('types-frais.visibilite', $type), [])->assertUnprocessable()->assertJsonValidationErrors('visible_doctorants');
    $this->actingAs($this->doctorant->user)->patchJson(route('types-frais.visibilite', $type), ['visible_doctorants' => true])->assertForbidden();
    $this->actingAs(User::factory()->membreEad()->create())->patchJson(route('types-frais.visibilite', $type), ['visible_doctorants' => true])->assertForbidden();
    expect($type->fresh()->visible_doctorants)->toBeFalse();
});

it('keeps the choice when the fee form does not send it', function (): void {
    $type = TypeFrais::factory()->create(['montant' => 50_000, 'visible_doctorants' => false]);
    $envoi = ['libelle' => 'Tee-shirt', 'montant' => 60_000, 'delai_jours' => 30];

    $this->actingAs(superAdmin())->putJson(route('types-frais.update', $type), $envoi)->assertOk()->assertJsonPath('data.visible_doctorants', false);
    $this->actingAs(superAdmin())->putJson(route('types-frais.update', $type), [...$envoi, 'visible_doctorants' => true])->assertOk()->assertJsonPath('data.visible_doctorants', true);
});

it('never opens the finances of another student', function (): void {
    $this->actingAs($this->doctorant->user)->getJson(route('doctorants.finances', Doctorant::factory()->create()))->assertForbidden();
});
