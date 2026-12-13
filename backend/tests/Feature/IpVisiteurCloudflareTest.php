<?php

use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::get('/api/essai-ip', fn () => request()->ip());
});

function ipVue(string $connexion, ?string $annoncee): string
{
    return test()->withServerVariables(['REMOTE_ADDR' => $connexion])
        ->get('/api/essai-ip', array_filter(['CF-Connecting-IP' => $annoncee]))
        ->assertOk()
        ->getContent();
}

it('reads the visitor address when the connection comes from Cloudflare', function (string $cloudflare, string $visiteur): void {
    expect(ipVue($cloudflare, $visiteur))->toBe($visiteur);
})->with([
    'IPv4' => ['172.68.10.20', '41.188.10.5'],
    'visiteur en IPv6' => ['104.23.1.2', '2c0f:eb00::12'],
    'Cloudflare en IPv6' => ['2400:cb00::1', '41.188.10.5'],
]);

it('ignores the header on a direct connection', function (): void {
    expect(ipVue('41.188.10.5', '203.0.113.8'))->toBe('41.188.10.5');
});

it('keeps the connection address when the header is missing or invalid', function (?string $annoncee): void {
    expect(ipVue('172.68.10.20', $annoncee))->toBe('172.68.10.20');
})->with(['absent' => [null], 'invalide' => ['pas-une-adresse']]);
