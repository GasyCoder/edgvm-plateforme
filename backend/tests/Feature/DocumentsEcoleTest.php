<?php

use App\Enums\NiveauDoctorat;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\DocumentEcole;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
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
    'niveau inconnu' => fn () => [['titre' => 'Fiche', 'niveaux' => ['D4'], 'fichier' => UploadedFile::fake()->create('fiche.pdf', 10, 'application/pdf')], ['niveaux.0']],
    'niveau en double' => fn () => [['titre' => 'Fiche', 'niveaux' => ['D2', 'D2'], 'fichier' => UploadedFile::fake()->create('fiche.pdf', 10, 'application/pdf')], ['niveaux.0']],
]);

it('stores the registration documents of a level, and lets the school change the levels and replace the file', function (): void {
    $id = $this->actingAs($this->admin)->post(route('documents-ecole.store'), [
        'titre' => 'Pièces de réinscription', 'niveaux' => ['D3', 'D2'],
        'fichier' => UploadedFile::fake()->create('pieces.pdf', 100, 'application/pdf'),
    ], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.niveaux', ['D2', 'D3'])->json('data.id');
    $document = DocumentEcole::query()->findOrFail($id);
    $ancien = $document->chemin;

    $this->actingAs($this->admin)->post(route('documents-ecole.update', $document), [
        '_method' => 'PUT', 'titre' => ' Pièces de réinscription 2027 ', 'niveaux' => ['D2'],
        'fichier' => UploadedFile::fake()->create('pieces-2027.docx', 50, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
    ], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.titre', 'Pièces de réinscription 2027')->assertJsonPath('data.niveaux', ['D2'])->assertJsonPath('data.nom_original', 'pieces-2027.docx');

    $document->refresh();
    Storage::disk(DocumentEcole::DISQUE)->assertMissing($ancien);
    Storage::disk(DocumentEcole::DISQUE)->assertExists($document->chemin);

    $this->actingAs($this->admin)->putJson(route('documents-ecole.update', $document), ['niveaux' => []])->assertOk()->assertJsonPath('data.niveaux', []);
    expect($document->fresh()->niveaux)->toBeNull();

    $this->actingAs($this->admin)->putJson(route('documents-ecole.update', $document), ['visible_doctorants' => false])->assertOk();
    expect($document->fresh()->titre)->toBe('Pièces de réinscription 2027');
});

it('shows a student the documents for everyone and the registration documents of their level only', function (): void {
    documentEcole(['titre' => 'Charte de thèse']);
    documentEcole(['titre' => 'Dossier D1', 'niveaux' => ['D1']]);
    documentEcole(['titre' => 'Dossier D2', 'niveaux' => ['D2']]);
    documentEcole(['titre' => 'Dossier D3', 'niveaux' => ['D3']]);
    documentEcole(['titre' => 'Dossier D2 caché', 'niveaux' => ['D2'], 'visible_doctorants' => false]);
    $courante = AnneeUniversitaire::factory()->rentree(2026)->courante()->create();
    $suivante = AnneeUniversitaire::factory()->rentree(2027)->create();

    /* En D1 cette année, déjà inscrit en D2 pour la suivante : pièces de D2 seulement */
    $admis = Doctorant::factory()->create();
    Inscription::factory()->for($admis)->for($courante, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();
    Inscription::factory()->for($admis)->for($suivante, 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create();
    $troisieme = Doctorant::factory()->create();
    Inscription::factory()->for($troisieme)->for($courante, 'anneeUniversitaire')->niveau(NiveauDoctorat::D3)->create();
    $sansInscription = Doctorant::factory()->create();

    $titres = fn (Doctorant $d) => collect($this->actingAs($d->user)->getJson(route('documents-ecole.index'))->assertOk()->json('data'))->pluck('titre')->all();

    expect($titres($admis))->toBe(['Charte de thèse', 'Dossier D2'])
        ->and($titres($troisieme))->toBe(['Charte de thèse', 'Dossier D3'])
        ->and($titres($sansInscription))->toBe(['Charte de thèse']);
    $this->actingAs($admis->user)->getJson(route('documents-ecole.index'))->assertJsonPath('meta.niveaux', ['D2']);
    /* Ces deux documents et sa fiche d'inscription */
    $this->actingAs($admis->user)->getJson(route('mon-espace'))->assertJsonPath('data.documents', 3);

    $membre = User::factory()->membreEad(EquipeAccueil::factory()->create())->create();
    $this->actingAs($membre)->getJson(route('documents-ecole.index'))->assertJsonCount(4, 'data');
    $this->actingAs($this->admin)->getJson(route('documents-ecole.index'))->assertJsonCount(5, 'data');
});

it('opens the documents menu from the admission e-mail when there are documents for D1, without naming nor attaching them', function (): void {
    documentEcole(['titre' => 'Réinscription en D2', 'nom_original' => 'd2.pdf', 'niveaux' => ['D2']]);
    $doctorant = Doctorant::factory()->create();
    $courriel = fn () => (new AdmissionPrononcee($doctorant, null, 0))->toMail($doctorant->user);
    expect($courriel()->actionUrl)->not->toEndWith('/documents');

    documentEcole(['titre' => 'Charte de thèse', 'nom_original' => 'charte.pdf', 'niveaux' => ['D1']]);
    expect($courriel()->actionUrl)->toEndWith('/documents')
        ->and($courriel()->rawAttachments)->toBe([])
        ->and((string) $courriel()->render())->not->toContain('Charte de thèse');
});

it('archives a document of the School: students still read it, apart from the current ones', function (): void {
    $this->travelTo('2026-12-19 09:00');
    $document = documentEcole(['titre' => 'Charte 2025']);
    documentEcole(['titre' => 'Charte 2026']);
    $doctorant = Doctorant::factory()->create()->user;
    $membre = User::factory()->membreEad(EquipeAccueil::factory()->create())->create();

    $this->actingAs($this->admin)->putJson(route('documents-ecole.update', $document), ['archive' => true])
        ->assertOk()->assertJsonPath('data.archive_le', now()->toIso8601String())->assertJsonPath('data.visible_doctorants', true);

    $this->actingAs($doctorant)->getJson(route('documents-ecole.index'))->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.titre', 'Charte 2025')->assertJsonPath('data.0.archive_le', now()->toIso8601String())->assertJsonPath('data.1.archive_le', null);
    $this->actingAs($doctorant)->getJson(route('mon-espace'))->assertJsonPath('data.documents', 1);
    $this->actingAs($doctorant)->get(route('documents-ecole.telecharger', $document))->assertOk();
    $this->actingAs($membre)->getJson(route('documents-ecole.index'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.titre', 'Charte 2026');

    /* Modifier autre chose garde la date d'archivage ; remettre en cours l'efface */
    $this->actingAs($this->admin)->putJson(route('documents-ecole.update', $document), ['titre' => 'Charte de 2025'])->assertJsonPath('data.archive_le', now()->toIso8601String());
    $this->actingAs($this->admin)->putJson(route('documents-ecole.update', $document), ['archive' => false])->assertOk()->assertJsonPath('data.archive_le', null);
    $this->actingAs($this->admin)->putJson(route('documents-ecole.update', $document), ['archive' => 'demain'])->assertUnprocessable()->assertJsonValidationErrors('archive');
});

it('keeps an archived document of another level, or a hidden one, out of reach of a student', function (): void {
    $autreNiveau = documentEcole(['niveaux' => ['D2'], 'archive_le' => now()]);
    $cache = documentEcole(['visible_doctorants' => false, 'archive_le' => now()]);
    $doctorant = Doctorant::factory()->create();
    Inscription::factory()->for($doctorant)->for(anneeCourante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();

    $this->actingAs($doctorant->user)->getJson(route('documents-ecole.index'))->assertJsonCount(0, 'data');
    foreach ([$autreNiveau, $cache] as $document) {
        $this->get(route('documents-ecole.telecharger', $document))->assertForbidden();
        $this->putJson(route('documents-ecole.update', $document), ['archive' => false])->assertForbidden();
    }
});
