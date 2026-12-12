<?php

use App\Enums\StatutSeance;
use App\Models\Doctorant;
use App\Models\FraisDoctorant;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;

it('gives a doctoral student the summary shown on the home tiles', function (): void {
    $this->travelTo('2026-12-12 09:00');
    $doctorant = Doctorant::factory()->create();
    FraisDoctorant::factory()->create(['doctorant_id' => $doctorant->id, 'montant' => 700_000, 'montant_paye' => 200_000]);
    $seance = Seance::factory()->create(['titre' => 'Séminaire de janvier', 'date' => '2027-01-15', 'statut' => StatutSeance::Publiee]);
    Passage::factory()->create(['seance_id' => $seance->id, 'doctorant_id' => $doctorant->id, 'debut' => '2027-01-15 09:30', 'fin' => '2027-01-15 10:00']);
    Passage::factory()->create(['seance_id' => Seance::factory()->create(['date' => '2026-12-01']), 'doctorant_id' => $doctorant->id, 'debut' => '2026-12-01 08:00', 'fin' => '2026-12-01 08:30']);

    $this->actingAs($doctorant->user)->getJson(route('mon-espace'))
        ->assertOk()
        ->assertJsonPath('data.doctorant.matricule', $doctorant->matricule)
        ->assertJsonPath('data.paiements.reste', 500_000)
        ->assertJsonPath('data.seances.a_venir', 1)
        ->assertJsonPath('data.seances.prochaine.intitule', 'Séminaire doctoral, Séminaire de janvier')
        ->assertJsonPath('data.seances.prochaine.date', '2027-01-15')
        ->assertJsonPath('data.seances.prochaine.heure', '09:30')
        ->assertJsonPath('data.actes.valides', 0)
        ->assertJsonPath('data.documents', 0)
        ->assertJsonPath('data.notifications_non_lues', 0);
});

it('keeps the home summary to doctoral students with a file', function (): void {
    $this->getJson(route('mon-espace'))->assertUnauthorized();
    $this->actingAs(superAdmin())->getJson(route('mon-espace'))->assertForbidden();
    $this->actingAs(User::factory()->membreEad()->create())->getJson(route('mon-espace'))->assertForbidden();
    $this->actingAs(User::factory()->doctorant()->create())->getJson(route('mon-espace'))->assertNotFound();
});

it('shows the welcome guide once, on every device', function (): void {
    $user = Doctorant::factory()->create()->user;
    $this->postJson(route('moi.guide'))->assertUnauthorized();

    $this->actingAs($user)->getJson(route('moi'))->assertJsonPath('data.guide_vu', false);
    $this->actingAs($user)->postJson(route('moi.guide'))->assertNoContent();
    $this->actingAs($user)->getJson(route('moi'))->assertJsonPath('data.guide_vu', true);
});
