<?php

use App\Actions\AppliquerFraisInscription;
use App\Enums\NiveauDoctorat;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\TypeFrais;
use App\Models\User;
use App\Support\FicheInscription;
use App\Support\Pays;

beforeEach(function (): void {
    $this->annee = anneeCourante();
    $this->admin = superAdmin();
    $this->droits = tarifsInscription(['D1' => 1_000_000, 'D2' => 1_000_000, 'D3' => 1_000_000, 'derogation' => 1_000_000]);
    $this->droits->update(['montant_etrangers' => 1_400_000]);
    $this->inscrit = function (array $valeurs): Doctorant {
        $doctorant = Doctorant::factory()->create($valeurs);
        app(AppliquerFraisInscription::class)(Inscription::factory()->for($doctorant)->for($this->annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create());

        return $doctorant->fresh();
    };
    $this->du = fn (Doctorant $doctorant): int => (int) $doctorant->frais()->whereNull('annule_le')->sum('montant');
});

it('reads the country from a nationality, however it is written', function (?string $nationalite, ?string $pays): void {
    expect(Pays::deNationalite($nationalite))->toBe($pays);
})->with([
    ['Malagasy', 'Madagascar'], ['malgache', 'Madagascar'], ['Comorienne', 'Comores'], ['CONGO (RDC)', 'Congo (RDC)'], ['Française', 'France'], ['Martien', null], ['', null], [null, null],
]);

it('asks each student the dues of their country, in the account and on the form alike', function (array $valeurs, int $montant): void {
    $doctorant = ($this->inscrit)($valeurs);

    expect(($this->du)($doctorant))->toBe($montant);
    $tarif = $this->actingAs($doctorant->user)->getJson(route('doctorants.finances', $doctorant))->assertOk()->json('data.tarifs.0');
    expect($tarif['montant'])->toBe($montant)->and($tarif['etranger'])->toBe($montant === 1_400_000);

    $autre = $montant === 1_000_000 ? '1 400 000 Ar' : '1 000 000 Ar';
    expect(FicheInscription::html(collect([FicheInscription::de($doctorant)])))->toContain(number_format($montant, 0, ',', ' ').' Ar')->not->toContain($autre);
})->with([
    'malagasy' => [['nationalite' => 'Malagasy'], 1_000_000],
    'sans nationalité' => [['nationalite' => null], 1_000_000],
    'comorien' => [['nationalite' => 'Comorien'], 1_400_000],
    'nationalité libre' => [['nationalite' => 'Martien'], 1_400_000],
    'pays seul' => [['nationalite' => null, 'pays' => 'Congo (RDC)'], 1_400_000],
]);

it('prints both dues on a blank form only', function (): void {
    expect(FicheInscription::html(collect([FicheInscription::vierge(NiveauDoctorat::D1)])))->toContain('1 000 000 Ar', '1 400 000 Ar');
});

it('asks foreigners the same when the school sets no amount for them', function (): void {
    $this->droits->update(['montant_etrangers' => null]);

    expect(($this->du)(($this->inscrit)(['nationalite' => 'Comorien'])))->toBe(1_000_000);
});

it('gives the nationality with the country, and corrects the unpaid dues at once', function (): void {
    $doctorant = ($this->inscrit)(['nationalite' => 'Malagasy']);

    $this->actingAs($this->admin)->patchJson(route('doctorants.update', $doctorant), ['pays' => 'Comores'])
        ->assertOk()->assertJsonPath('data.nationalite', 'Comorien')->assertJsonPath('data.est_etranger', true);
    expect(($this->du)($doctorant))->toBe(1_400_000);

    $this->actingAs($this->admin)->patchJson(route('doctorants.update', $doctorant), ['nationalite' => 'Malagasy'])->assertOk()->assertJsonPath('data.pays', 'Madagascar');
    expect(($this->du)($doctorant))->toBe(1_000_000);

    $this->actingAs($this->admin)->patchJson(route('doctorants.update', $doctorant), ['pays' => 'Autre pays'])->assertOk()->assertJsonPath('data.nationalite', null);
    $this->actingAs($this->admin)->patchJson(route('doctorants.update', $doctorant), ['pays' => 'Atlantide'])->assertUnprocessable()->assertJsonValidationErrors('pays');
});

it('never touches dues that are paid or adjusted by hand, nor those of someone else', function (): void {
    $autre = ($this->inscrit)(['nationalite' => 'Malagasy']);
    $solde = ($this->inscrit)(['nationalite' => 'Malagasy']);
    $solde->frais()->update(['montant_paye' => 1_000_000]);
    $remise = ($this->inscrit)(['nationalite' => 'Malagasy']);
    $remise->frais()->update(['montant' => 500_000, 'motif_ajustement' => 'Remise']);

    foreach ([$solde, $remise] as $doctorant) {
        $this->actingAs($this->admin)->patchJson(route('doctorants.update', $doctorant), ['pays' => 'Comores'])->assertOk();
    }

    expect(($this->du)($solde))->toBe(1_000_000)->and(($this->du)($remise))->toBe(500_000)->and(($this->du)($autre))->toBe(1_000_000);
});

it('applies the dues of foreigners to the fees already asked, when the school says so', function (): void {
    $this->droits->update(['montant_etrangers' => null]);
    $etranger = ($this->inscrit)(['nationalite' => 'Comorien']);
    $national = ($this->inscrit)(['nationalite' => 'Malagasy']);
    $envoi = ['libelle' => "Droits d'inscription", 'par_niveau' => true, 'montants_niveaux' => $this->droits->montants_niveaux, 'delai_jours' => 30, 'obligatoire' => true, 'montant_etrangers' => 1_400_000];

    $this->actingAs($this->admin)->putJson(route('types-frais.update', $this->droits), $envoi)->assertOk()->assertJsonPath('data.montant_etrangers', 1_400_000);
    expect(($this->du)($etranger))->toBe(1_000_000);

    $this->actingAs($this->admin)->putJson(route('types-frais.update', $this->droits), [...$envoi, 'appliquer_aux_frais' => true])->assertOk()->assertJsonPath('application.modifies', 1);
    expect(($this->du)($etranger))->toBe(1_400_000)->and(($this->du)($national))->toBe(1_000_000);

    unset($envoi['montant_etrangers']);
    $this->actingAs($this->admin)->putJson(route('types-frais.update', $this->droits), $envoi)->assertOk();
    expect(TypeFrais::query()->find($this->droits->id)->montant_etrangers)->toBe(1_400_000);
});

it('filters the students by origin for the school only', function (): void {
    $etranger = ($this->inscrit)(['nationalite' => 'Comorien']);
    $libre = ($this->inscrit)(['nationalite' => 'Martien']);
    ($this->inscrit)(['nationalite' => 'Malagasy']);
    $inconnu = ($this->inscrit)(['nationalite' => null]);
    $ids = fn (User $qui, string $origine): array => $this->actingAs($qui)->getJson(route('doctorants.index', ['origine' => $origine]))->assertOk()->json('data.*.id');

    expect($ids($this->admin, 'etrangers'))->toEqualCanonicalizing([$etranger->uuid, $libre->uuid])
        ->and($ids($this->admin, 'nationaux'))->toHaveCount(1)
        ->and($ids($this->admin, 'inconnue'))->toBe([$inconnu->uuid]);
    $this->actingAs($this->admin)->getJson(route('doctorants.compteurs'))->assertJsonPath('origines', ['etrangers' => 2, 'inconnue' => 1]);

    $membre = User::factory()->membreEad()->create();
    $membre->equipesAccueil()->attach($etranger->equipe_accueil_id);
    expect($ids($membre, 'inconnue'))->toBe([$etranger->uuid]);
    $this->actingAs($membre)->getJson(route('doctorants.compteurs'))->assertJsonMissingPath('origines');
});

it('offers the countries and the dues while a file is written', function (): void {
    $this->actingAs($this->admin)->getJson('/api/doctorants/suggestions-diplome')->assertOk()
        ->assertJsonPath('pays.0', ['nom' => 'Madagascar', 'nationalite' => 'Malagasy'])->assertJsonPath('droits', ['nationaux' => 1_000_000, 'etrangers' => 1_400_000]);
});
