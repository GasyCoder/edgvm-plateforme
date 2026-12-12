<?php

use App\Http\Controllers\InterfaceController;
use App\Models\User;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->dossierPublic = sys_get_temp_dir().'/edgvm-public-'.uniqid();
    File::ensureDirectoryExists($this->dossierPublic);
    $this->app->usePublicPath($this->dossierPublic);
    File::put(public_path(InterfaceController::FICHIER), '<html><script type="importmap">{"a":1}</script><script>demarrer()</script>'
        .'<script type="module" src="/_nuxt/entree.js"></script><script type="application/json">{"b":2}</script></html>');
});

afterEach(fn () => File::deleteDirectory($this->dossierPublic));

/** Empreinte attendue d'un script écrit dans la page. */
function empreinteScript(string $contenu): string
{
    return "'sha256-".base64_encode(hash('sha256', $contenu, true))."'";
}

it('only lets the scripts of the interface run', function (): void {
    $politique = (string) $this->get('/connexion')->assertOk()->headers->get('Content-Security-Policy');

    expect($politique)
        ->toContain("default-src 'self'", "object-src 'none'", "base-uri 'self'", "frame-ancestors 'self'", "form-action 'self'")
        ->toContain(empreinteScript('demarrer()'), empreinteScript('{"a":1}'))
        ->not->toContain(empreinteScript('{"b":2}'));
    preg_match('/script-src ([^;]+)/', $politique, $scripts);
    expect($scripts[1])->not->toContain('unsafe-inline')->not->toContain('unsafe-eval');
});

it('allows Cloudflare Turnstile before it is set up, because devices keep the page with its headers', function (): void {
    config(['services.turnstile.cle_site' => null, 'services.turnstile.cle_secrete' => null]);

    expect((string) $this->get('/connexion')->headers->get('Content-Security-Policy'))
        ->toMatch('#script-src [^;]*https://challenges\.cloudflare\.com#')
        ->toMatch('#frame-src [^;]*https://challenges\.cloudflare\.com#');
});

it('can observe the policy without applying it', function (): void {
    config(['securite.csp' => 'observer']);

    $reponse = $this->get('/connexion');

    expect($reponse->headers->get('Content-Security-Policy-Report-Only'))->toContain("script-src 'self'")
        ->and((string) $reponse->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")->not->toContain('script-src');
});

it('never lets the answers of the API be kept or shown as a page', function (): void {
    $reponse = $this->actingAs(User::factory()->create())->getJson(route('moi'))->assertOk();

    expect((string) $reponse->headers->get('Cache-Control'))->toContain('no-store')
        ->and((string) $reponse->headers->get('Content-Security-Policy'))->toContain("default-src 'none'")->toContain("frame-ancestors 'none'");
});

it('keeps the cache of the photos and logos', function (): void {
    expect((string) $this->get(route('marque.logo', 'logo_droite'))->headers->get('Cache-Control'))->toContain('max-age')->not->toContain('no-store');
});

it('protects the public page of an act', function (): void {
    config(['app.debug' => false]);

    expect((string) $this->get(route('actes.verifier', 'inconnu'))->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'self'")->toContain("script-src 'none'");
});
