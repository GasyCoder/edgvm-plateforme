<?php

use App\Models\Doctorant;
use App\Models\User;
use App\Support\CodeQr;
use App\Support\FichePresence;
use Illuminate\Support\Carbon;

const TITRE_PRESENCE = 'Fiche de présence pour la 2ᵉ édition de la Journée portes ouvertes des doctorants de l’année universitaire 2026-2027';

/** Nombre de feuilles d'un PDF. */
function feuillesPdf(string $pdf): int
{
    return preg_match_all('/\/Type\s*\/Page\b(?!s)/', $pdf);
}

beforeEach(fn () => $this->travelTo('2026-12-16 09:00'));

it('gives the school a blank attendance sheet in PDF', function (): void {
    $reponse = $this->actingAs(superAdmin())->get(route('presence.pdf', ['titre' => TITRE_PRESENCE, 'lignes' => 30, 'date' => '2027-01-15', 'lieu' => 'Campus Ambondrona']))
        ->assertOk()->assertHeader('content-type', 'application/pdf');

    expect($reponse->headers->get('content-disposition'))->toContain('fiche-de-presence-pour-la-2e-edition-de-la-journee-portes-ouvertes')
        ->and(feuillesPdf($reponse->getContent()))->toBe(2);
});

it('prints the numbered rows from one, the columns asked for and no name', function (): void {
    $doctorant = Doctorant::factory()->create(['nom' => 'RAZAFINDRAKOTO']);
    $html = (new FichePresence(TITRE_PRESENCE, 20, date: Carbon::parse('2027-01-15'), lieu: 'Campus Ambondrona'))->html();

    preg_match_all('/<td class="centre">(\d+)<\/td>/', $html, $numeros);
    preg_match_all('/<th[^>]*>([^<]+)<\/th>/', $html, $colonnes);

    expect(array_map(intval(...), $numeros[1]))->toBe(range(1, 20))
        ->and(array_values(array_unique($colonnes[1])))->toBe(['N°', 'Nom et prénom(s)', 'Téléphone', 'E-mail', 'Émargement'])
        ->and(strip_tags($html))->toContain(str_replace('2ᵉ', '2e', TITRE_PRESENCE))
        ->and(substr_count(strip_tags($html), 'Date : Vendredi 15 janvier 2027'))->toBe(2)
        ->and(substr_count(strip_tags($html), 'Lieu : Campus Ambondrona'))->toBe(2)
        ->and($html)->not->toContain($doctorant->nom)
        ->and(substr_count($html, 'alt="QR code"'))->toBe(2);
});

it('always prints the date, or the room to write it by hand, on every sheet', function (): void {
    $vierge = strip_tags((new FichePresence('Réunion', 20))->html());
    $datee = strip_tags((new FichePresence('Réunion', 20, date: Carbon::parse('2026-12-17'), moment: 'matin'))->html());

    expect(preg_match_all('#Date : \.+ / \.+ / \.+#', $vierge))->toBe(2)
        ->and($vierge)->not->toContain('Lieu :')
        ->and(substr_count($datee, 'Date : Jeudi 17 décembre 2026'))->toBe(2)
        ->and($datee)->not->toContain('.....');
});

it('prints small ordinal letters as real superscripts and keeps the text safe', function (): void {
    $html = (new FichePresence('1ʳᵉ et 2ᵉ <b>journées</b>', 5, lieu: '3ᵉ étage', colonne: '1ᵉʳ choix'))->html();

    expect($html)->toContain('1<sup>re</sup> et 2<sup>e</sup> &lt;b&gt;journées&lt;/b&gt;')->toContain('3<sup>e</sup> étage')->toContain('1<sup>er</sup> choix')
        ->not->toContain('ᵉ');
});

it('adds one more column before the signature when asked', function (): void {
    preg_match_all('/<th[^>]*>([^<]+)<\/th>/', (new FichePresence('Réunion', 5, colonne: 'Établissement'))->html(), $colonnes);

    expect($colonnes[1])->toBe(['N°', 'Nom et prénom(s)', 'Téléphone', 'E-mail', 'Établissement', 'Émargement']);
});

it('makes one sheet for the morning and another for the afternoon, never mixed', function (string $moment, string $libelle, string $autre, string $fichier): void {
    $fiche = new FichePresence('Réunion', 20, moment: $moment);
    preg_match_all('/<th[^>]*>([^<]+)<\/th>/', $fiche->html(), $colonnes);

    expect(substr_count($fiche->html(), '<p class="moment">'.$libelle.'</p>'))->toBe(2)
        ->and($fiche->html())->not->toContain($autre)
        ->and(array_values(array_unique($colonnes[1])))->toBe(['N°', 'Nom et prénom(s)', 'Téléphone', 'E-mail', 'Émargement']);

    $this->actingAs(superAdmin())->get(route('presence.pdf', ['titre' => 'Réunion', 'lignes' => 20, 'moment' => $moment]))
        ->assertOk()->assertHeader('content-disposition', 'inline; filename="'.$fichier.'"');
    $this->get($fiche->adresseVerification())->assertOk()->assertSee($libelle)->assertDontSee($autre);
    $this->get(str_replace('m='.$moment, 'm='.($moment === 'matin' ? 'apres_midi' : 'matin'), $fiche->adresseVerification()))->assertNotFound();
})->with([
    ['matin', 'Matin', 'Après-midi', 'reunion-matin.pdf'],
    ['apres_midi', 'Après-midi', 'Matin', 'reunion-apres-midi.pdf'],
]);

it('keeps the QR code of the sheets already printed', function (): void {
    $signature = substr(hash_hmac('sha256', (string) json_encode(['presence', '20261216-30', 'Reunion', '', '']), (string) config('app.key')), 0, 16);

    $this->get('/verifier/presence/20261216-30-'.$signature.'?t=Reunion')->assertOk()->assertSee('Fiche de présence authentique')->assertDontSee('Moment');
});

it('keeps full sheets on their own page, even with the longest texts', function (string $orientation, ?string $moment): void {
    $fiche = fn (?Carbon $date): FichePresence => new FichePresence(
        str_pad('Fiche de présence ', FichePresence::TITRE_MAX, 'MAHAJANGA universite '),
        FichePresence::PAR_FEUILLE[$orientation] * 2,
        $orientation,
        $date,
        str_pad('Salle ', FichePresence::LIEU_MAX, 'de conférence '),
        str_pad('Établissement ', FichePresence::COLONNE_MAX, 'ou service '),
        $moment,
    );

    expect(feuillesPdf($fiche(Carbon::parse('2027-09-22'))->pdf()))->toBe(2)
        ->and(feuillesPdf($fiche(null)->pdf()))->toBe(2);
})->with(['paysage', 'portrait'])->with(['journée' => null, 'après-midi' => 'apres_midi']);

it('leads the QR code to a public page that confirms the sheet', function (): void {
    $fiche = new FichePresence(TITRE_PRESENCE, 30, date: Carbon::parse('2027-01-15'), lieu: 'Campus Ambondrona');

    $adresse = $fiche->adresseVerification();

    expect($fiche->html())->toContain(CodeQr::image($adresse));
    $this->travelTo('2027-03-01 09:00');
    $this->get($adresse)->assertOk()->assertSee('Fiche de présence authentique')->assertSee(TITRE_PRESENCE)
        ->assertSee('15 janvier 2027')->assertSee('Campus Ambondrona')->assertSee('16 décembre 2026');
    $this->get((new FichePresence('Réunion', 5))->adresseVerification())->assertOk()->assertDontSee('Lieu');
});

it('does not confirm a sheet that was changed', function (string $cherche, string $remplace): void {
    $adresse = (new FichePresence('Reunion', 30, date: Carbon::parse('2027-01-15'), lieu: 'Campus'))->adresseVerification();
    $falsifiee = str_replace($cherche, $remplace, $adresse);

    expect($falsifiee)->not->toBe($adresse);
    $this->get($falsifiee)->assertNotFound()->assertSee('Aucune fiche de présence ne correspond');
})->with([
    'titre' => ['t=Reunion', 't=Soutenance'],
    'date' => ['d=2027-01-15', 'd=2027-01-16'],
    'lieu' => ['l=Campus', 'l=Ailleurs'],
    'lignes' => ['-30-', '-31-'],
    'lieu en tableau' => ['l=Campus', 'l[]=Campus'],
]);

it('refuses wrong settings', function (array $valeurs, string $champ): void {
    $this->actingAs(superAdmin())->getJson(route('presence.pdf', ['titre' => 'Réunion', 'lignes' => 20, ...$valeurs]))
        ->assertUnprocessable()->assertJsonValidationErrors($champ);
})->with([
    'sans titre' => [['titre' => ' '], 'titre'],
    'titre trop long' => [['titre' => str_repeat('a', 141)], 'titre'],
    'aucune ligne' => [['lignes' => 0], 'lignes'],
    'trop de lignes' => [['lignes' => 301], 'lignes'],
    'date' => [['date' => '15/01/2027'], 'date'],
    'orientation' => [['orientation' => 'carré'], 'orientation'],
    'moment' => [['moment' => 'soir'], 'moment'],
    'colonne trop longue' => [['colonne' => str_repeat('a', 31)], 'colonne'],
]);

it('keeps attendance sheets for the administration', function (): void {
    $adresse = route('presence.pdf', ['titre' => 'Réunion', 'lignes' => 20]);

    $this->getJson($adresse)->assertUnauthorized();
    $this->actingAs(Doctorant::factory()->create()->user)->get($adresse)->assertForbidden();
    $this->actingAs(User::factory()->membreEad()->create())->get($adresse)->assertForbidden();
});
