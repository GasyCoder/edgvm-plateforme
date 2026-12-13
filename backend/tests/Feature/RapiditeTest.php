<?php

use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Reglage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * @param  list<string>  $adresses
 */
function adresseLot(array $adresses): string
{
    return route('lot', ['u' => $adresses]);
}

it('answers several reads in one call, each one exactly as when it is asked alone', function (): void {
    EquipeAccueil::factory()->count(2)->create();
    Doctorant::factory()->count(3)->create();
    $this->actingAs(User::factory()->superAdmin()->create());

    $adresses = ['/api/equipes', '/api/doctorants?par_page=2&page=2', '/api/doctorants/compteurs'];
    $seules = array_map(fn (string $adresse): array => $this->getJson($adresse)->assertOk()->json(), $adresses);

    $lot = $this->getJson(adresseLot($adresses))->assertOk()->assertJsonCount(3, 'data');
    foreach ($seules as $rang => $seule) {
        $lot->assertJsonPath("data.{$rang}.statut", 200)->assertJsonPath("data.{$rang}.corps.data", $seule['data'] ?? null);
    }
    $lot->assertJsonPath('data.1.corps.meta.current_page', 2)->assertJsonPath('data.2.corps', $seules[2]);
});

it('keeps the rights of each route: a doctoral student never reads another file through a group', function (): void {
    $doctorant = Doctorant::factory()->create();
    $autre = Doctorant::factory()->create();

    $this->actingAs($doctorant->user)
        ->getJson(adresseLot(["/api/doctorants/{$autre->getRouteKey()}", "/api/doctorants/{$doctorant->getRouteKey()}", '/api/anomalies/compte', '/api/adresse-inconnue']))
        ->assertOk()
        ->assertJsonPath('data.0.statut', 403)
        ->assertJsonPath('data.0.corps', null)
        ->assertJsonPath('data.1.statut', 200)
        ->assertJsonPath('data.2.statut', 403)
        ->assertJsonPath('data.3.statut', 404);
});

it('refuses a group without a session', function (): void {
    $this->getJson(adresseLot(['/api/equipes']))->assertUnauthorized();
});

it('refuses addresses that are not a read of the interface', function (array $adresses): void {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->getJson(adresseLot($adresses))->assertUnprocessable();
})->with([
    'vide' => [[]],
    'autre site' => [['https://exemple.mg/api/equipes']],
    'site sans protocole' => [['//exemple.mg/api/equipes']],
    'lot dans un lot' => [['/api/lot?u[]=/api/equipes']],
    'API du site vitrine' => [['/api/public/v1/doctorants']],
    'document' => [['/telechargements/actes.pdf']],
    'remontée de dossier' => [['/api/../telechargements/actes.pdf']],
    'trop nombreuses' => [array_fill(0, 13, '/api/equipes')],
]);

it('compresses long answers when the interface says it can read them', function (): void {
    Doctorant::factory()->count(5)->create();
    $this->actingAs(User::factory()->superAdmin()->create());
    $claire = $this->getJson('/api/doctorants')->assertOk()->assertHeaderMissing('Content-Encoding');

    $compressee = $this->getJson('/api/doctorants', ['X-Compression' => 'gzip'])->assertOk()->assertHeader('Content-Encoding', 'gzip');
    expect(json_decode((string) gzdecode($compressee->baseResponse->getContent()), true)['data'])->toBe($claire->json('data'))
        ->and(strlen($compressee->baseResponse->getContent()))->toBeLessThan(strlen($claire->baseResponse->getContent()) / 2);

    /* Courte réponse : rien à gagner */
    $this->getJson('/api/anomalies/compte', ['X-Compression' => 'gzip'])->assertOk()->assertHeaderMissing('Content-Encoding');
});

it('reads all the settings in one query and sees a change at once', function (): void {
    Reglage::definir('app.nom', 'Premier nom');
    DB::enableQueryLog();
    expect(Reglage::valeur('app.nom'))->toBe('Premier nom')
        ->and(Reglage::valeur('cle.absente', 'défaut'))->toBe('défaut')
        ->and(Reglage::valeur('app.nom'))->toBe('Premier nom')
        ->and(DB::getQueryLog())->toHaveCount(1);

    Reglage::definir('app.nom', 'Second nom');
    expect(Reglage::valeur('app.nom'))->toBe('Second nom');
});
