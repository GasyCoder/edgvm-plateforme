<?php

use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Reglage;
use App\Models\User;
use App\Support\CompteVersement;
use App\Support\JournalSecurite;
use Illuminate\Support\Facades\Log;

/** Numéro inventé, avec une clé juste */
const COMPTE_ESSAI = '00001 00002 12345678901 12';

it('shows the account of the School to the student, and nothing while it is empty', function (): void {
    $doctorant = Doctorant::factory()->create();
    $this->actingAs($doctorant->user)->getJson(route('doctorants.finances', $doctorant))->assertOk()->assertJsonPath('data.compte_versement', null);

    $this->actingAs(superAdmin())->postJson(route('reglages-application.update'), reglagesApplication([
        'paiement_banque' => 'Banque d\'essai, Mahajanga', 'paiement_titulaire' => 'ÉCOLE D\'ESSAI', 'paiement_compte' => str_replace(' ', '', COMPTE_ESSAI),
    ]))->assertOk();

    $this->actingAs($doctorant->user)->getJson(route('doctorants.finances', $doctorant))->assertOk()
        ->assertJsonPath('data.compte_versement', ['banque' => 'Banque d\'essai, Mahajanga', 'titulaire' => 'ÉCOLE D\'ESSAI', 'numero' => COMPTE_ESSAI]);
});

it('never gives the account without login, nor to a team member or another student', function (): void {
    $equipe = EquipeAccueil::factory()->create();
    $doctorant = Doctorant::factory()->dansEquipe($equipe)->create();
    Reglage::definir('paiement.compte', COMPTE_ESSAI);

    expect($this->getJson(route('application'))->assertOk()->getContent())->not->toContain('12345678901');
    $this->getJson(route('doctorants.finances', $doctorant))->assertUnauthorized();
    $this->actingAs(User::factory()->membreEad($equipe)->create())->getJson(route('doctorants.finances', $doctorant))->assertForbidden();
    $this->actingAs(Doctorant::factory()->create()->user)->getJson(route('doctorants.finances', $doctorant))->assertForbidden();
});

it('refuses a mistyped account number, or one without its bank and holder', function (array $valeurs, string $champ): void {
    $this->actingAs(superAdmin())->postJson(route('reglages-application.update'), reglagesApplication(['paiement_banque' => 'Banque', 'paiement_titulaire' => 'École', 'paiement_compte' => COMPTE_ESSAI, ...$valeurs]))
        ->assertUnprocessable()->assertJsonValidationErrors($champ);
})->with([
    'un chiffre changé' => [['paiement_compte' => str_replace('12345678901', '12345678902', COMPTE_ESSAI)], 'paiement_compte'],
    'deux chiffres inversés' => [['paiement_compte' => str_replace('12345678901', '12345678091', COMPTE_ESSAI)], 'paiement_compte'],
    'trop court' => [['paiement_compte' => '00001 00002'], 'paiement_compte'],
    'lettres' => [['paiement_compte' => 'compte de l\'École'], 'paiement_compte'],
    'sans banque' => [['paiement_banque' => ''], 'paiement_banque'],
    'sans titulaire' => [['paiement_titulaire' => ''], 'paiement_titulaire'],
]);

it('writes a change of account in the security log, without the whole number', function (): void {
    $lignes = collect();
    Log::shouldReceive('channel')->with(JournalSecurite::CANAL)->andReturnSelf();
    Log::shouldReceive('log')->andReturnUsing(function (string $niveau, string $evenement, array $contexte) use ($lignes): void {
        $lignes->push($evenement.' '.json_encode($contexte));
    });
    $this->actingAs(superAdmin())->postJson(route('reglages-application.update'), reglagesApplication(['paiement_banque' => 'Banque', 'paiement_titulaire' => 'École', 'paiement_compte' => COMPTE_ESSAI]))->assertOk();

    expect($lignes->join(' '))->toContain('compte_versement_modifie')->not->toContain('12345678901');
});

it('groups the digits like on a cheque', function (): void {
    expect(CompteVersement::afficher(str_replace(' ', '', COMPTE_ESSAI)))->toBe(COMPTE_ESSAI)->and(CompteVersement::valide(COMPTE_ESSAI))->toBeTrue();
});
