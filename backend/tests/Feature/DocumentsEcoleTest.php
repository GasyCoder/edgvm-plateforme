<?php

use App\Models\Doctorant;
use App\Models\DocumentEcole;
use App\Models\EquipeAccueil;
use App\Models\User;
use App\Notifications\AdmissionPrononcee;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake(DocumentEcole::DISQUE);
    $this->admin = superAdmin();
});

function documentEcole(array $valeurs = []): DocumentEcole
{
    $chemin = UploadedFile::fake()->create('charte.pdf', 120, 'application/pdf')->store('documents-ecole', DocumentEcole::DISQUE);

    return DocumentEcole::query()->create([
        'titre' => 'Charte de thèse', 'chemin' => $chemin, 'nom_original' => 'charte.pdf', 'type_mime' => 'application/pdf', 'taille' => 122880,
        'joindre_admission' => false, 'visible_doctorants' => true, 'ordre' => 0, ...$valeurs,
    ]);
}

it('lets the school add, update and delete a document of the School', function (): void {
    $id = $this->actingAs($this->admin)->post(route('documents-ecole.store'), [
        'titre' => 'Charte de thèse', 'description' => 'À lire attentivement.', 'joindre_admission' => '1', 'visible_doctorants' => '1',
        'fichier' => UploadedFile::fake()->create('CHARTE DE THESE.pdf', 500, 'application/pdf'),
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.titre', 'Charte de thèse')
        ->assertJsonPath('data.nom_original', 'CHARTE DE THESE.pdf')
        ->assertJsonPath('data.joindre_admission', true)
        ->json('data.id');
    $document = DocumentEcole::query()->findOrFail($id);
    Storage::disk(DocumentEcole::DISQUE)->assertExists($document->chemin);

    $this->actingAs($this->admin)->putJson(route('documents-ecole.update', $document), ['titre' => 'Charte de thèse 2026', 'joindre_admission' => false, 'visible_doctorants' => false, 'ordre' => 3])
        ->assertOk()->assertJsonPath('data.titre', 'Charte de thèse 2026')->assertJsonPath('data.visible_doctorants', false)->assertJsonPath('data.ordre', 3);

    $this->actingAs($this->admin)->deleteJson(route('documents-ecole.destroy', $document))->assertNoContent();
    Storage::disk(DocumentEcole::DISQUE)->assertMissing($document->chemin);
    expect(DocumentEcole::query()->count())->toBe(0);
});

it('shows the students only the visible documents, and lets them download those only', function (): void {
    $visible = documentEcole(['titre' => 'Fiche d\'inscription']);
    $cache = documentEcole(['titre' => 'Note interne', 'visible_doctorants' => false]);
    $doctorant = Doctorant::factory()->create()->user;
    $membre = User::factory()->membreEad(EquipeAccueil::factory()->create())->create();

    $this->actingAs($doctorant)->getJson(route('documents-ecole.index'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.titre', 'Fiche d\'inscription');
    $this->actingAs($this->admin)->getJson(route('documents-ecole.index'))->assertJsonCount(2, 'data');
    $this->actingAs($membre)->getJson(route('documents-ecole.index'))->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($membre)->get(route('documents-ecole.telecharger', $visible))->assertOk();

    $this->actingAs($doctorant)->get(route('documents-ecole.telecharger', $visible))->assertOk();
    $this->actingAs($doctorant)->get(route('documents-ecole.telecharger', $cache))->assertForbidden();
    $this->actingAs($membre)->get(route('documents-ecole.telecharger', $cache))->assertForbidden();
    $this->actingAs($this->admin)->get(route('documents-ecole.telecharger', $cache))->assertOk();
});

it('keeps the management of the documents for the school', function (): void {
    $document = documentEcole();
    $doctorant = Doctorant::factory()->create()->user;
    $membre = User::factory()->membreEad(EquipeAccueil::factory()->create())->create();

    foreach ([$doctorant, $membre] as $utilisateur) {
        $this->actingAs($utilisateur)->post(route('documents-ecole.store'), ['titre' => 'X', 'fichier' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($utilisateur)->putJson(route('documents-ecole.update', $document), ['titre' => 'X'])->assertForbidden();
        $this->actingAs($utilisateur)->deleteJson(route('documents-ecole.destroy', $document))->assertForbidden();
    }
});

it('checks the title and the file of a document', function (array $donnees, array $erreurs): void {
    $this->actingAs($this->admin)->post(route('documents-ecole.store'), $donnees, ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors($erreurs);
})->with([
    'rien' => fn () => [[], ['titre', 'fichier']],
    'fichier interdit' => fn () => [['titre' => 'Outil', 'fichier' => UploadedFile::fake()->create('outil.exe', 10)], ['fichier']],
    'trop lourd' => fn () => [['titre' => 'Gros', 'fichier' => UploadedFile::fake()->create('gros.pdf', 11000, 'application/pdf')], ['fichier']],
]);

it('lists the documents ticked for the admission in the admission e-mail, to download from the platform, without attaching them', function (): void {
    documentEcole(['titre' => 'Charte de thèse', 'nom_original' => 'charte.pdf', 'joindre_admission' => true, 'ordre' => 1]);
    documentEcole(['titre' => 'Fiche d\'inscription', 'nom_original' => 'fiche-inscription.doc', 'type_mime' => 'application/msword', 'joindre_admission' => true, 'ordre' => 0]);
    documentEcole(['titre' => 'Note interne', 'nom_original' => 'note.pdf', 'joindre_admission' => false]);
    $doctorant = Doctorant::factory()->create();

    $notification = new AdmissionPrononcee($doctorant, null, 0);
    $courriel = $notification->toMail($doctorant->user);
    $texte = collect($courriel->introLines)->merge($courriel->outroLines)->map(fn ($l) => (string) $l)->implode(' ');

    expect($courriel->rawAttachments)->toBe([])
        ->and($texte)->toContain('Fiche d&#039;inscription, Charte de thèse')->toContain('menu « Documents »')->not->toContain('Note interne')
        ->and((string) $courriel->render())->toContain('/documents');
});
