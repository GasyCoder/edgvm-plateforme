<?php

use App\Actions\DelivrerActe;
use App\Models\Acte;
use App\Models\DemandeDocument;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\ModeleActe;
use App\Models\User;
use App\Notifications\DemandeDocumentTraitee;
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

it('lets the school search the requests by student or by document, counters included', function (): void {
    $rabe = Doctorant::factory()->create(['nom' => 'RABEMANANTSOA', 'matricule' => '901-26']);
    $autre = Doctorant::factory()->create(['nom' => 'ZAFY', 'matricule' => '902-26']);
    DemandeDocument::query()->create(['doctorant_id' => $rabe->id, 'modele_acte_id' => $this->inscription->id, 'format' => 'pdf', 'exemplaires' => 1, 'statut' => 'en_attente']);
    DemandeDocument::query()->create(['doctorant_id' => $autre->id, 'libelle_libre' => 'Relevé des crédits', 'format' => 'papier', 'exemplaires' => 1, 'statut' => 'en_attente']);

    $chercher = fn (string $terme): TestResponse => $this->actingAs($this->admin)->getJson(route('demandes-documents.index', ['recherche' => $terme]))->assertOk();

    $chercher('rabemanan')->assertJsonCount(1, 'data')->assertJsonPath('data.0.doctorant.matricule', '901-26')->assertJsonPath('compteurs.en_attente', 1);
    $chercher('902-26')->assertJsonCount(1, 'data')->assertJsonPath('data.0.doctorant.matricule', '902-26');
    $chercher('crédits')->assertJsonCount(1, 'data')->assertJsonPath('data.0.document', 'Relevé des crédits');
    $chercher("Attestation d'inscription")->assertJsonCount(1, 'data')->assertJsonPath('data.0.doctorant.matricule', '901-26');
    $chercher('inconnu')->assertJsonCount(0, 'data')->assertJsonPath('compteurs.en_attente', 0);
    $chercher('')->assertJsonCount(2, 'data');
});

it('accepts a free document only as a stamped paper original', function (): void {
    demander(['libelle_libre' => 'Relevé des crédits', 'format' => 'pdf'])->assertUnprocessable()->assertJsonValidationErrors(['format' => 'original papier']);
});

it('prepares a paper original: ready to collect, the student told, then handed over', function (): void {
    $id = demander(['modele_acte_id' => $this->inscription->id, 'format' => 'papier', 'exemplaires' => 2])->json('data.id');

    $this->actingAs($this->doctorant->user)->postJson(route('demandes-documents.prete', $id))->assertForbidden();
    $this->actingAs($this->admin)->postJson(route('demandes-documents.remise', $id))->assertUnprocessable()->assertJsonValidationErrors('demande');

    $this->actingAs($this->admin)->postJson(route('demandes-documents.prete', $id))->assertOk()->assertJsonPath('data.statut', 'prete');
    Notification::assertSentTo($this->doctorant->user, DemandeDocumentTraitee::class, function (DemandeDocumentTraitee $n, array $canaux) {
        return $canaux === ['database', 'mail'] && str_contains($n->toArray($this->doctorant->user)['message'], 'à retirer à la scolarité');
    });

    $this->actingAs($this->admin)->postJson(route('demandes-documents.remise', $id))->assertOk()->assertJsonPath('data.statut', 'remise');
    expect(DemandeDocument::query()->find($id))->remise_le->not->toBeNull()->traitee_par->toBe($this->admin->id);
    $this->actingAs($this->admin)->postJson(route('demandes-documents.refuser', $id), ['motif' => 'Trop tard'])->assertUnprocessable();
});

it('refuses a request with a reason the student receives', function (): void {
    $id = demander(['modele_acte_id' => $this->inscription->id, 'format' => 'papier'])->json('data.id');

    $this->actingAs($this->admin)->postJson(route('demandes-documents.refuser', $id), [])->assertUnprocessable()->assertJsonValidationErrors('motif');
    $this->actingAs($this->admin)->postJson(route('demandes-documents.refuser', $id), ['motif' => 'Inscription 2025-2026 non réglée.'])
        ->assertOk()->assertJsonPath('data.statut', 'refusee')->assertJsonPath('data.motif_refus', 'Inscription 2025-2026 non réglée.');
    Notification::assertSentTo($this->doctorant->user, DemandeDocumentTraitee::class, fn (DemandeDocumentTraitee $n) => str_contains($n->toArray($this->doctorant->user)['message'], 'non réglée')
        && $n->toArray($this->doctorant->user)['lien'] === '/actes?onglet=demandes');
});

it('delivers a PDF request directly when the document needs nothing to type, otherwise sends to the student file', function (): void {
    Inscription::factory()->for($this->doctorant)->for($this->annee, 'anneeUniversitaire')->create();
    $this->admission->update(['champs' => [['cle' => 'date_presentation', 'libelle' => 'Date de présentation', 'type' => 'date', 'obligatoire' => true]]]);
    $pdf = demander(['modele_acte_id' => $this->inscription->id, 'format' => 'pdf'])->json('data.id');
    $avecChamps = demander(['modele_acte_id' => $this->admission->id, 'format' => 'pdf'])->json('data.id');
    $papier = demander(['modele_acte_id' => $this->inscription->id, 'format' => 'papier'])->json('data.id');

    $this->actingAs($this->admin)->postJson(route('demandes-documents.delivrer', $avecChamps))->assertUnprocessable()->assertJsonValidationErrors(['demande' => 'fiche du doctorant']);
    $this->actingAs($this->admin)->postJson(route('demandes-documents.prete', $pdf))->assertUnprocessable();
    $this->actingAs($this->admin)->postJson(route('demandes-documents.delivrer', $papier))->assertUnprocessable();

    $reponse = $this->actingAs($this->admin)->postJson(route('demandes-documents.delivrer', $pdf))->assertOk()->assertJsonPath('data.statut', 'delivree');
    $acte = Acte::query()->where('doctorant_id', $this->doctorant->id)->where('modele_acte_id', $this->inscription->id)->sole();
    $reponse->assertJsonPath('data.acte.id', $acte->id);
    Notification::assertSentTo($this->doctorant->user, DemandeDocumentTraitee::class, fn (DemandeDocumentTraitee $n) => str_contains($n->toArray($this->doctorant->user)['titre'], 'disponible'));
    expect(DemandeDocument::query()->find($papier)->statut->value)->toBe('en_attente');
});

it('satisfies the open PDF requests of the same document when the school delivers it from anywhere', function (): void {
    $pdf = demander(['modele_acte_id' => $this->admission->id, 'format' => 'pdf'])->json('data.id');
    $papier = demander(['modele_acte_id' => $this->admission->id, 'format' => 'papier'])->json('data.id');
    $autre = Doctorant::factory()->create();
    $autreDemande = DemandeDocument::query()->create(['doctorant_id' => $autre->id, 'modele_acte_id' => $this->admission->id, 'format' => 'pdf', 'exemplaires' => 1, 'statut' => 'en_attente']);

    $acte = acteDelivre($this->doctorant, $this->admission);

    expect(DemandeDocument::query()->find($pdf))->statut->value->toBe('delivree')->acte_id->toBe($acte->id)
        ->and(DemandeDocument::query()->find($papier)->statut->value)->toBe('en_attente')
        ->and($autreDemande->fresh()->statut->value)->toBe('en_attente');
});
