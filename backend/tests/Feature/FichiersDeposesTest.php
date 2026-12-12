<?php

use App\Models\Doctorant;
use App\Support\FichierCsv;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

/** Fichier dont le contenu est un vrai PDF, quel que soit son nom. */
function pdfNomme(string $nom): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
}

it('refuses a file whose extension does not match its content', function (): void {
    $doctorant = Doctorant::factory()->create();

    $this->actingAs($doctorant->user)->postJson(route('pieces.store', $doctorant), ['categorie' => 'autre', 'fichier' => pdfNomme('piege.html')])
        ->assertUnprocessable()->assertJsonValidationErrors('fichier');
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('refuses a picture too large to be opened by the server', function (): void {
    $doctorant = Doctorant::factory()->create();
    /* En-tête PNG valide de 20 000 x 20 000 pixels : quelques octets, mais plus d'un gigaoctet une fois ouvert. */
    $entete = 'IHDR'.pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0);
    $png = "\x89PNG\r\n\x1a\n".pack('N', 13).$entete.pack('N', crc32($entete)).pack('N', 0).'IEND'.pack('N', crc32('IEND'));

    $this->actingAs(superAdmin())->postJson(route('doctorants.photo.store', $doctorant), ['photo' => UploadedFile::fake()->createWithContent('photo.png', $png)])
        ->assertUnprocessable()->assertJsonValidationErrors(['photo' => 'trop grande']);
});

it('never lets a CSV cell run as a formula, and keeps phone numbers and amounts', function (): void {
    ob_start();
    FichierCsv::telecharger('x.csv', ['a'], [['=1+1', '@SUM(A1)', '+cmd|calc', '-2+3', '+261341234567', '+261 34 12 345 67', '-1500', 'RAKOTO', null, 12]])->sendContent();
    $sortie = (string) ob_get_clean();

    expect($sortie)->toContain("'=1+1;'@SUM(A1);'+cmd|calc;'-2+3;+261341234567;\"+261 34 12 345 67\";-1500;RAKOTO;;12");
});
