<?php

const NAVIGATEUR = 'Mozilla/5.0 (Windows NT 10.0) Chrome/143.0 Safari/537.36';
const APPLICATION = 'Mozilla/5.0 (Linux; Android 14; wv) Chrome/143.0 Mobile Safari/537.36 EDGVM-App';

function anciennePage(string $chemin, string $agent = NAVIGATEUR)
{
    return test()->withHeader('User-Agent', $agent)->get('https://ancienne.edgvm.test'.$chemin);
}

beforeEach(function (): void {
    config(['app.url' => 'https://nouvelle.edgvm.test', 'app.anciennes_adresses' => ['ancienne.edgvm.test']]);
});

it('sends browsers from the old address to the same page on the new one', function (string $chemin): void {
    anciennePage($chemin)->assertStatus(302)
        ->assertRedirect('https://nouvelle.edgvm.test'.$chemin)
        ->assertHeader('Cache-Control', 'no-store, private');
})->with(['/', '/paiements?onglet=versements', '/verifier/ABC123', '/verifier/programme/ABC?v=12', '/mot-de-passe/jeton?email=a%40b.mg&premier=1']);

it('keeps the mobile app, the API and the downloads on the old address', function (string $chemin, string $agent): void {
    expect(anciennePage($chemin, $agent)->headers->get('Location') ?? '')->not->toStartWith('https://nouvelle.edgvm.test');
})->with([
    'application mobile' => ['/', APPLICATION],
    'API' => ['/api/application', NAVIGATEUR],
    'téléchargement' => ['/telechargements/actes.pdf', NAVIGATEUR],
]);

it('never redirects a form submission', function (): void {
    expect($this->post('https://ancienne.edgvm.test/api/connexion')->isRedirect())->toBeFalse();
});

it('tells the interface kept on the device about the new address', function (): void {
    anciennePage('/api/application')->assertOk()->assertJsonPath('data.nouvelle_adresse', 'https://nouvelle.edgvm.test');
    anciennePage('/api/application', APPLICATION)->assertOk()->assertJsonPath('data.nouvelle_adresse', null);
    $this->get('https://nouvelle.edgvm.test/api/application')->assertOk()->assertJsonPath('data.nouvelle_adresse', null);
});

it('changes nothing while no old address is declared', function (): void {
    config(['app.anciennes_adresses' => []]);

    expect(anciennePage('/verifier/ABC123')->isRedirect())->toBeFalse();
    anciennePage('/api/application')->assertJsonPath('data.nouvelle_adresse', null);
});
