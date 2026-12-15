<?php

use App\Enums\NiveauDoctorat;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\Reglage;
use App\Models\User;
use App\Support\Encadrements;
use App\Support\ListeDoctorants;

beforeEach(function (): void {
    anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
});

/**
 * Doctorant actif inscrit cette année au niveau donné, avec ses encadrants.
 *
 * @param  array<string, mixed>  $valeurs
 */
function encadre(string $niveau, array $valeurs): Doctorant
{
    $doctorant = Doctorant::factory()->dansEquipe(test()->equipe)->create(['statut' => 'actif', ...$valeurs]);
    Inscription::factory()->for($doctorant)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::from($niveau))->create();

    return $doctorant;
}

/**
 * @return array<string, mixed>
 */
function encadrant(array $liste, string $nom): array
{
    return collect($liste)->firstWhere('nom', $nom) ?? throw new RuntimeException("{$nom} absent de la liste");
}

it('counts the students of each thesis director, whatever the way the name is written, and says when the limit is reached', function (): void {
    MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RAKOTO Jean', 'equipe_accueil_id' => $this->equipe->id]);
    $formes = ['Professeur RAKOTO Jean', 'Professeur Tit. RAKOTO Jean', 'Docteur HDR Rakoto  Jean', 'Pr RAKOTO Jéan'];
    foreach (['D1', 'D2', 'D3'] as $niveau) {
        foreach ($formes as $forme) {
            encadre($niveau, ['directeur_these' => $forme]);
        }
    }
    encadre('D1', ['directeur_these' => 'Docteur RABE Lova', 'co_directeur' => 'Professeur RAKOTO Jean']);
    encadre('D2', ['directeur_these' => 'Dr RABE Lova', 'co_encadrant' => 'Pr RAKOTO Jean']);
    Doctorant::factory()->create(['statut' => 'abandon', 'directeur_these' => 'Professeur RAKOTO Jean']);
    Doctorant::factory()->create(['statut' => 'candidat', 'directeur_these' => 'Dr RABE Lova']);
    encadre('D1', ['directeur_these' => null]);

    $reponse = $this->actingAs($this->admin)->getJson(route('encadrements.index'))->assertOk();
    $rakoto = encadrant($reponse->json('data'), 'Pr RAKOTO Jean');
    $rabe = encadrant($reponse->json('data'), 'Docteur RABE Lova');

    expect($rakoto)->toMatchArray(['equipe' => 'EAD 1', 'direction' => 12, 'co_direction' => 1, 'co_encadrement' => 1, 'charge' => 12, 'places' => 0, 'etat' => 'atteint'])
        ->and($rakoto['niveaux'])->toMatchArray(['D1' => 4, 'D2' => 4, 'D3' => 4])
        ->and($rakoto['doctorants'])->toHaveCount(14)
        ->and($rabe)->toMatchArray(['direction' => 2, 'candidats' => 1, 'charge' => 2, 'places' => 10, 'etat' => 'disponible'])
        ->and($reponse->json('data.0.nom'))->toBe('Pr RAKOTO Jean')
        ->and($reponse->json('meta'))->toMatchArray(['limite' => 12, 'co_direction' => 0, 'sans_directeur' => 1])
        ->and($reponse->json('meta.compteurs'))->toMatchArray(['tous' => 2, 'atteint' => 1, 'proche' => 0, 'disponible' => 1]);
});

it('groups a director written with a first name, or with the words in another order, under the name of the team members directory', function (): void {
    MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'ROUKIA', 'equipe_accueil_id' => $this->equipe->id]);
    encadre('D1', ['directeur_these' => 'Professeur ROUKIA Djoudi']);
    encadre('D2', ['directeur_these' => 'Pr ROUKIA']);
    encadre('D3', ['directeur_these' => 'Djoudi ROUKIA']);

    $liste = Encadrements::liste();

    expect($liste)->toHaveCount(1)
        ->and(encadrant($liste->all(), 'Pr ROUKIA'))->toMatchArray(['direction' => 3, 'equipe' => 'EAD 1'])
        ->and(Encadrements::verifier('Professeur Djoudi ROUKIA'))->toBe([]);
});

it('follows the limit and the weight of a co-direction chosen by the school', function (): void {
    encadre('D1', ['directeur_these' => 'Dr RABE Lova']);
    encadre('D2', ['directeur_these' => 'Dr RABE Lova']);
    encadre('D3', ['directeur_these' => 'Pr ZAFY Bema', 'co_directeur' => 'Dr RABE Lova']);

    $this->actingAs($this->admin)->putJson(route('encadrements.reglages'), ['limite' => 4, 'co_direction' => 0.5])->assertOk();
    expect(Reglage::valeur('encadrement.limite'))->toBe('4');

    $rabe = encadrant($this->getJson(route('encadrements.index'))->assertOk()->json('data'), 'Dr RABE Lova');
    expect($rabe)->toMatchArray(['charge' => 2.5, 'places' => 1.5, 'etat' => 'proche']);
});

it('refuses a silly limit or weight', function (array $corps): void {
    $this->actingAs($this->admin)->putJson(route('encadrements.reglages'), $corps)->assertUnprocessable();
})->with([
    'limite nulle' => [['limite' => 0, 'co_direction' => 0]],
    'poids inconnu' => [['limite' => 12, 'co_direction' => 0.3]],
]);

it('gives the list as an Excel file', function (): void {
    foreach (range(1, 12) as $rang) {
        encadre('D1', ['directeur_these' => 'Pr RAKOTO Jean']);
    }

    $excel = $this->actingAs($this->admin)->get(route('encadrements.export', 'xlsx'))->assertOk();
    expect(feuilleExcel($excel->streamedContent()))->toContain('Pr RAKOTO Jean')->toContain('Limite atteinte')->toContain('12');
});

it('keeps the supervision list to the school', function (string $role): void {
    $utilisateur = User::factory()->{$role}()->create();

    $this->actingAs($utilisateur)->getJson(route('encadrements.index'))->assertForbidden();
    $this->actingAs($utilisateur)->putJson(route('encadrements.reglages'), ['limite' => 20, 'co_direction' => 1])->assertForbidden();
    $this->actingAs($utilisateur)->get(route('encadrements.export', 'xlsx'))->assertForbidden();
    $this->actingAs($utilisateur)->get(route('encadrements.export', 'pdf'))->assertForbidden();
})->with(['membreEad', 'doctorant']);

it('warns when the director typed in a file has reached the limit, without counting the student being edited twice', function (): void {
    foreach (range(1, 12) as $rang) {
        $dernier = encadre('D1', ['directeur_these' => 'Professeur RAKOTO Jean']);
    }
    foreach (range(1, 11) as $rang) {
        encadre('D2', ['directeur_these' => 'Dr RABE Lova']);
    }
    encadre('D3', ['directeur_these' => 'Pr ZAFY Bema']);

    $this->actingAs($this->admin)->getJson(route('encadrements.verifier', ['nom' => 'Pr Rakoto Jean']))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0', ['nom' => 'Professeur RAKOTO Jean', 'actuels' => 12, 'ajout' => 1, 'apres' => 13, 'limite' => 12, 'depasse' => true]);
    $this->getJson(route('encadrements.verifier', ['nom' => 'Dr RABE Lova']))->assertJsonPath('data.0.apres', 12)->assertJsonPath('data.0.depasse', false);
    $this->getJson(route('encadrements.verifier', ['nom' => 'Pr ZAFY Bema']))->assertJsonCount(0, 'data');
    $this->getJson(route('encadrements.verifier', ['nom' => 'Pr RAKOTO Jean', 'sauf' => $dernier->uuid]))->assertJsonPath('data.0.apres', 12)->assertJsonPath('data.0.depasse', false);
});

it('warns before admitting candidates whose director has no place left', function (): void {
    foreach (range(1, 11) as $rang) {
        encadre('D2', ['directeur_these' => 'Dr RABE Lova']);
    }
    $candidats = Doctorant::factory()->count(2)->create(['statut' => 'candidat', 'directeur_these' => 'Docteur RABE Lova']);
    $autre = Doctorant::factory()->create(['statut' => 'candidat', 'directeur_these' => 'Pr ZAFY Bema']);

    $this->actingAs($this->admin)->getJson(route('encadrements.verifier', ['doctorants' => [...$candidats->pluck('uuid'), $autre->uuid]]))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0', ['nom' => 'Dr RABE Lova', 'actuels' => 11, 'ajout' => 2, 'apres' => 13, 'limite' => 12, 'depasse' => true]);
});

it('keeps the director check to the school', function (string $role): void {
    $this->actingAs(User::factory()->{$role}()->create())->getJson(route('encadrements.verifier', ['nom' => 'Pr RAKOTO Jean']))->assertForbidden();
})->with(['membreEad', 'doctorant']);

it('prints the list as a PDF with the tab chosen, and a QR code that checks it without giving any name', function (): void {
    foreach (range(1, 13) as $rang) {
        encadre('D1', ['directeur_these' => 'Pr RAKOTO Jean']);
    }
    encadre('D2', ['directeur_these' => 'Dr RABE Lova']);

    $pdf = $this->actingAs($this->admin)->get(route('encadrements.export', ['pdf', 'etat' => 'atteint']))->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($pdf->getContent())->toStartWith('%PDF');

    $html = Encadrements::html('atteint');
    expect($html)->toContain('DIRECTEURS DE THÈSE AYANT ATTEINT LA LIMITE')->toContain('Pr RAKOTO Jean')->toContain('Dépassé de 1')
        ->not->toContain('RABE Lova');

    $this->get(ListeDoctorants::adresseSignee('Directeurs de thèse ayant atteint la limite', 1))->assertOk()->assertSee('1 personne')->assertDontSee('RAKOTO');
});
