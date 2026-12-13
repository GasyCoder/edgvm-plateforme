<?php

use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\User;
use App\Support\CarteDoctorat;
use App\Support\CodeQr;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
});

it('stores the photo as a 3:4 portrait jpeg, replaces it and removes it', function (): void {
    $doctorant = Doctorant::factory()->create();
    $admin = superAdmin();

    $this->actingAs($admin)->post(route('doctorants.photo.store', $doctorant), ['photo' => UploadedFile::fake()->image('photo.png', 1200, 900)], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.photo_url', fn (string $url) => str_starts_with($url, "/telechargements/doctorants/{$doctorant->uuid}/photo?v="));
    $premiere = $doctorant->fresh()->photo_chemin;
    [$largeur, $hauteur, $type] = getimagesizefromstring(Storage::disk('local')->get($premiere));
    expect([$largeur, $hauteur, $type])->toBe([450, 600, IMAGETYPE_JPEG]);

    $this->actingAs($admin)->post(route('doctorants.photo.store', $doctorant), ['photo' => UploadedFile::fake()->image('autre.jpg', 600, 800)], ['Accept' => 'application/json'])->assertCreated();
    Storage::disk('local')->assertMissing($premiere);
    $this->actingAs($admin)->getJson(route('doctorants.show', $doctorant))->assertJsonPath('data.photo_url', fn (?string $url) => $url !== null);

    $this->actingAs($admin)->deleteJson(route('doctorants.photo.destroy', $doctorant))->assertOk();
    expect($doctorant->fresh()->photo_chemin)->toBeNull()->and(Storage::disk('local')->allFiles('photos'))->toBe([]);
});

it('refuses a file that is not a usable photo', function (UploadedFile $fichier, string $message): void {
    $this->actingAs(superAdmin())->post(route('doctorants.photo.store', Doctorant::factory()->create()), ['photo' => $fichier], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['photo' => $message]);
})->with([
    'pdf' => [fn () => UploadedFile::fake()->create('photo.pdf', 100, 'application/pdf'), 'image'],
    'trop petite' => [fn () => UploadedFile::fake()->image('mini.jpg', 80, 80), 'trop petite'],
]);

it('shows the photo to the school and to the student, never lets anyone else change it', function (): void {
    $doctorant = Doctorant::factory()->create();
    $this->actingAs(superAdmin())->post(route('doctorants.photo.store', $doctorant), ['photo' => UploadedFile::fake()->image('p.jpg', 600, 800)], ['Accept' => 'application/json']);

    $this->actingAs($doctorant->user)->get(route('doctorants.photo', $doctorant))->assertOk()->assertHeader('content-type', 'image/jpeg');
    $this->actingAs(Doctorant::factory()->create()->user)->get(route('doctorants.photo', $doctorant))->assertForbidden();
    $this->actingAs($doctorant->user)->post(route('doctorants.photo.store', $doctorant), ['photo' => UploadedFile::fake()->image('p.jpg', 600, 800)], ['Accept' => 'application/json'])->assertForbidden();
    $this->actingAs(User::factory()->membreEad()->create())->deleteJson(route('doctorants.photo.destroy', $doctorant))->assertForbidden();
});

it('prints the doctorate card, alone or for a selection, for the school only', function (): void {
    $doctorant = Doctorant::factory()->create(['nom' => 'Bezara', 'prenoms' => 'Roussel Florent']);
    $autre = Doctorant::factory()->create();
    $admin = superAdmin();

    $this->actingAs($admin)->get(route('doctorants.carte', $doctorant))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($admin)->get(route('doctorants.cartes', ['ids' => [$doctorant->uuid, $autre->uuid]]))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($admin)->get(route('doctorants.cartes', ['ids' => ['inconnu']]))->assertNotFound();
    $this->actingAs($doctorant->user)->get(route('doctorants.carte', $doctorant))->assertForbidden();
    $this->actingAs($admin)->getJson(route('doctorants.show', $doctorant))->assertJsonPath('data.url_carte', "/telechargements/doctorants/{$doctorant->uuid}/carte.pdf");

    $html = CarteDoctorat::html(collect([$doctorant->fresh()]));
    expect($html)->toContain('CARTE DE DOCTORAT')->toContain('BEZARA')->toContain('Roussel Florent')->toContain($doctorant->matricule)->toContain('ASSOUMACOU Elia Béatrice');
});

it('fills the three thesis years from the registrations, or deduces them', function (): void {
    $annee2025 = AnneeUniversitaire::factory()->rentree(2025)->create();
    $annee2026 = AnneeUniversitaire::factory()->rentree(2026)->create();
    $doctorant = Doctorant::factory()->create();
    Inscription::factory()->for($doctorant)->for($annee2025, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();
    Inscription::factory()->for($doctorant)->for($annee2026, 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create();

    expect(CarteDoctorat::anneesDeThese($doctorant->fresh()))->toBe([
        ['rang' => '1ère', 'annee' => '2025-2026'],
        ['rang' => '2ème', 'annee' => '2026-2027'],
        ['rang' => '3ème', 'annee' => '2027-2028'],
    ]);

    $arrive = Doctorant::factory()->create();
    Inscription::factory()->for($arrive)->for($annee2026, 'anneeUniversitaire')->niveau(NiveauDoctorat::D3)->create();
    expect(collect(CarteDoctorat::anneesDeThese($arrive->fresh()))->pluck('annee')->all())->toBe(['2024-2025', '2025-2026', '2026-2027'])
        ->and(collect(CarteDoctorat::anneesDeThese(Doctorant::factory()->create()))->pluck('annee')->all())->toBe([null, null, null]);
});

it('prints under the number a qr code that keeps the same public address', function (): void {
    $doctorant = Doctorant::factory()->create(['matricule' => '100-23']);
    $html = CarteDoctorat::html(collect([$doctorant]));
    $code = $doctorant->fresh()->code_carte;

    expect($code)->toMatch('/^[A-Za-z0-9]{24}$/')
        ->and(CarteDoctorat::adresseVerification($doctorant))->toEndWith("/verifier/carte/{$code}")
        ->and($html)->toContain(CodeQr::image(CarteDoctorat::adresseVerification($doctorant)))
        ->and(strpos($html, 'class="bloc qr"'))->toBeGreaterThan(strpos($html, '100-23'));

    CarteDoctorat::html(collect([$doctorant->fresh()]));
    expect($doctorant->fresh()->code_carte)->toBe($code);
});

it('keeps one page per card, even with very long details', function (): void {
    $long = Doctorant::factory()->create([
        'nom' => 'Razafindrakotomanantsoa Andriamampianina', 'prenoms' => 'Marie Joséphine Emmanuelle Fenosoa Tahinjanahary',
        'lieu_naissance' => 'Centre Hospitalier Universitaire Androva, Mahajanga', 'adresse' => 'Lot II M 45 Bis Cité des Professeurs, Ambondrona, Commune urbaine de Mahajanga I, Région Boeny, 401',
    ]);
    $pdf = CarteDoctorat::generer(collect([$long, Doctorant::factory()->create(), Doctorant::factory()->create()]), planche: false);

    expect(preg_match_all('~/Type\s*/Page\b~', $pdf))->toBe(3);
});

it('lets anyone check a card with its qr code, without private data', function (): void {
    $annee = anneeCourante();
    $doctorant = Doctorant::factory()->create([
        'nom' => 'Bezara', 'prenoms' => 'Roussel Florent', 'matricule' => '100-23', 'date_naissance' => '1990-04-17',
        'lieu_naissance' => 'Antsohihy', 'adresse' => 'Lot 12 Ambalavola',
    ]);
    Inscription::factory()->for($doctorant)->for($annee, 'anneeUniversitaire')->derogation()->create();

    $this->get(CarteDoctorat::adresseVerification($doctorant))->assertOk()
        ->assertSee('Carte valide')->assertSee('BEZARA Roussel Florent')->assertSee('100-23')->assertSee($annee->libelle)
        ->assertDontSee('17/04/1990')->assertDontSee('Antsohihy')->assertDontSee('Ambalavola')->assertDontSee('rogation')->assertDontSee($doctorant->user->email);
});

it('says when a card no longer proves a registration', function (StatutDoctorant $statut, ?StatutInscription $inscription, string $attendu): void {
    $annee = anneeCourante();
    $doctorant = Doctorant::factory()->create(['statut' => $statut]);
    if ($inscription) {
        Inscription::factory()->for($doctorant)->for($annee, 'anneeUniversitaire')->create(['statut' => $inscription]);
    }

    $this->get(CarteDoctorat::adresseVerification($doctorant))->assertOk()
        ->assertSee($attendu)->assertDontSee('Carte valide')->assertDontSee('Abandon')->assertDontSee('Suspendu');
})->with([
    'pas inscrit cette année' => [StatutDoctorant::Actif, null, 'Inscription non confirmée'],
    'inscription en attente' => [StatutDoctorant::Actif, StatutInscription::EnAttente, 'Inscription non confirmée'],
    'inscription annulée' => [StatutDoctorant::Actif, StatutInscription::Annulee, 'Inscription non confirmée'],
    'suspendu' => [StatutDoctorant::Suspendu, StatutInscription::Validee, 'Carte non valide'],
    'abandon' => [StatutDoctorant::Abandon, StatutInscription::Validee, 'Carte non valide'],
    'candidat' => [StatutDoctorant::Candidat, null, 'Carte non valide'],
    'diplômé' => [StatutDoctorant::Diplome, StatutInscription::Validee, 'Doctorat terminé'],
]);

it('knows no card for a wrong code, not even the public id of the student', function (): void {
    $doctorant = Doctorant::factory()->create();

    $this->get('/verifier/carte/inconnu')->assertNotFound()->assertSee('Aucune carte ne correspond');
    $this->get('/verifier/carte/'.$doctorant->uuid)->assertNotFound()->assertDontSee($doctorant->nom);
});

it('prints two real size cards per a4 sheet, or one card per page on request', function (): void {
    $ids = Doctorant::factory()->count(3)->create()->pluck('uuid')->all();
    $admin = superAdmin();
    $feuilles = fn (string $pdf): array => [preg_match_all('~/Type\s*/Page\b~', $pdf), preg_match('~/MediaBox \[0\.000 0\.000 ([\d.]+) ([\d.]+)\]~', $pdf, $m) ? [(float) $m[1], (float) $m[2]] : null];

    $planche = $this->actingAs($admin)->get(route('doctorants.cartes', ['ids' => $ids]))->assertOk()->getContent();
    expect($feuilles($planche))->toBe([2, [595.28, 841.89]]);
    expect($feuilles($this->get(route('doctorants.carte', $ids[0]))->assertOk()->getContent()))->toBe([1, [595.28, 841.89]]);

    $seules = $this->get(route('doctorants.cartes', ['ids' => $ids, 'format' => 'carte']))->assertOk()->getContent();
    expect($feuilles($seules))->toBe([3, [481.89, 283.46]]);

    $this->getJson(route('doctorants.cartes', ['ids' => $ids, 'format' => 'a3']))->assertUnprocessable()->assertJsonValidationErrors('format');
    $this->getJson(route('doctorants.carte', [$ids[0], 'format' => 'a3']))->assertUnprocessable()->assertJsonValidationErrors('format');
});
