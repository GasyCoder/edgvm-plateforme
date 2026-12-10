<?php

use App\Actions\DelivrerActe;
use App\Models\Acte;
use App\Models\DemandeDocument;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\ModeleActe;
use App\Models\User;
use App\Notifications\NouvelleDemandeDocument;
use Database\Seeders\ModelesActesSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Notification::fake();
    $this->seed(ModelesActesSeeder::class);
    $this->annee = anneeCourante();
    $this->admin = superAdmin();
    $this->doctorant = Doctorant::factory()->create();
    $this->admission = ModeleActe::query()->where('code', 'admission-doctorat')->sole();
    $this->inscription = ModeleActe::query()->where('code', 'attestation-inscription')->sole();
});

function acteDelivre(Doctorant $doctorant, ModeleActe $modele): Acte
{
    return app(DelivrerActe::class)($modele, $doctorant, null, ['date_presentation' => '2026-12-10'], superAdmin());
}

function demander(array $donnees): TestResponse
{
    return test()->actingAs(test()->doctorant->user)->postJson(route('demandes-documents.store'), $donnees);
}

it('shows the student the documents he can ask for, with the ones already delivered available at once', function (): void {
    $acte = acteDelivre($this->doctorant, $this->admission);

    $catalogue = collect($this->actingAs($this->doctorant->user)->getJson(route('demandes-documents.catalogue'))->assertOk()->json('data'))->keyBy('code');

    expect($catalogue['admission-doctorat']['acte'])->toMatchArray(['id' => $acte->id, 'pdf_url' => '/telechargements/actes/'.$acte->id.'.pdf'])
        ->and($catalogue['attestation-inscription']['acte'])->toBeNull()
        ->and($catalogue)->not->toHaveKey('modele-desactive');
    $this->actingAs(User::factory()->membreEad(EquipeAccueil::factory()->create())->create())->getJson(route('demandes-documents.catalogue'))->assertForbidden();
});

it('records a request for a stamped paper original or a PDF, and tells the school', function (): void {
    demander(['modele_acte_id' => $this->inscription->id, 'format' => 'papier', 'exemplaires' => 2, 'message' => 'Pour l\'ambassade.'])
        ->assertCreated()
        ->assertJsonPath('data.statut', 'en_attente')
        ->assertJsonPath('data.statut_libelle', 'En attente')
        ->assertJsonPath('data.format_libelle', 'Original papier avec cachet')
        ->assertJsonPath('data.exemplaires', 2)
        ->assertJsonPath('data.document', "Attestation d'inscription");
    demander(['modele_acte_id' => $this->inscription->id, 'format' => 'pdf'])->assertCreated()->assertJsonPath('data.exemplaires', 1);
    demander(['libelle_libre' => 'Relevé des crédits', 'format' => 'papier'])->assertCreated()->assertJsonPath('data.document', 'Relevé des crédits');

    expect(DemandeDocument::query()->count())->toBe(3);
    Notification::assertSentTo($this->admin, NouvelleDemandeDocument::class);
});

it('refuses a duplicate open request, a PDF already available and an incomplete request', function (): void {
    acteDelivre($this->doctorant, $this->admission);
    demander(['modele_acte_id' => $this->inscription->id, 'format' => 'papier'])->assertCreated();

    demander(['modele_acte_id' => $this->inscription->id, 'format' => 'papier'])->assertUnprocessable()->assertJsonValidationErrors(['modele_acte_id' => 'déjà en cours']);
    demander(['modele_acte_id' => $this->admission->id, 'format' => 'pdf'])->assertUnprocessable()->assertJsonValidationErrors(['modele_acte_id' => 'déjà disponible']);
    demander(['format' => 'papier'])->assertUnprocessable()->assertJsonValidationErrors('libelle_libre');
    demander(['modele_acte_id' => $this->inscription->id, 'format' => 'fax', 'exemplaires' => 9])->assertUnprocessable()->assertJsonValidationErrors(['format', 'exemplaires']);
});

it('lets the student cancel his own request while it is waiting, never another one', function (): void {
    $id = demander(['modele_acte_id' => $this->inscription->id, 'format' => 'papier'])->json('data.id');
    $autre = Doctorant::factory()->create()->user;

    $this->actingAs($autre)->postJson(route('demandes-documents.annuler', $id))->assertForbidden();
    $this->actingAs($this->doctorant->user)->postJson(route('demandes-documents.annuler', $id))->assertOk()->assertJsonPath('data.statut', 'annulee');
    $this->actingAs($this->doctorant->user)->postJson(route('demandes-documents.annuler', $id))->assertUnprocessable();
});

it('lists the requests of the student to him only, and all of them to the school by tab', function (): void {
    demander(['modele_acte_id' => $this->inscription->id, 'format' => 'papier']);
    $autre = Doctorant::factory()->create();
    DemandeDocument::query()->create(['doctorant_id' => $autre->id, 'modele_acte_id' => $this->inscription->id, 'format' => 'pdf', 'exemplaires' => 1, 'statut' => 'delivree']);

    $this->actingAs($this->doctorant->user)->getJson(route('demandes-documents.index'))->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($this->admin)->getJson(route('demandes-documents.index'))->assertJsonCount(1, 'data')->assertJsonPath('compteurs', ['en_attente' => 1, 'pretes' => 0, 'traitees' => 1]);
    $this->actingAs($this->admin)->getJson(route('demandes-documents.index', ['onglet' => 'traitees']))->assertJsonCount(1, 'data')->assertJsonPath('data.0.doctorant.nom_complet', $autre->nomComplet());
    $this->actingAs($this->admin)->getJson(route('demandes-documents.compte'))->assertExactJson(['data' => ['en_attente' => 1]]);
    $this->actingAs(User::factory()->membreEad(EquipeAccueil::factory()->create())->create())->getJson(route('demandes-documents.index'))->assertForbidden();
    $this->actingAs($this->doctorant->user)->getJson(route('demandes-documents.compte'))->assertForbidden();
});
