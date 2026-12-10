<?php

use App\Anomalies\ControleAnomalies;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutAnomalie;
use App\Enums\TypeAnomalie;
use App\Enums\TypeInscription;
use App\Models\Anomalie;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\User;

function anomalie(Doctorant $doctorant, TypeAnomalie $type): Anomalie
{
    return Anomalie::query()->where('doctorant_id', $doctorant->id)->where('type', $type)->sole();
}

function ecartImport(Doctorant $doctorant, string $champ, string $fichier): Anomalie
{
    return Anomalie::factory()->create([
        'type' => TypeAnomalie::EcartImport,
        'doctorant_id' => $doctorant->id,
        'origine' => Anomalie::ORIGINE_IMPORT,
        'details' => ['champ' => $champ, 'dossier' => $doctorant->getAttribute($champ), 'fichier' => $fichier, 'fichier_nom' => 'theses.csv', 'ligne' => 4],
    ]);
}

it('lists anomalies to handle with filters', function (): void {
    $doctorant = Doctorant::factory()->create(['nom' => 'BEZARA', 'prenoms' => null, 'directeur_these' => 'Pr RABE']);
    $autre = Doctorant::factory()->create(['nom' => 'RAKOTO', 'prenoms' => '#REF!', 'directeur_these' => 'Pr RABE']);
    anomalie($autre, TypeAnomalie::ValeurTableur)->update(['statut' => StatutAnomalie::Ignoree, 'motif' => 'Vu']);

    $this->actingAs(superAdmin())->getJson(route('anomalies.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.type', 'prenom_manquant')
        ->assertJsonPath('data.0.type_libelle', 'Prénom manquant')
        ->assertJsonPath('data.0.automatique', false)
        ->assertJsonPath('data.0.doctorant.uuid', $doctorant->uuid)
        ->assertJsonPath('meta.total', 1);

    $this->actingAs(superAdmin())->getJson(route('anomalies.index', ['statut' => 'ignoree']))->assertJsonPath('data.0.motif', 'Vu');
    $this->actingAs(superAdmin())->getJson(route('anomalies.index', ['recherche' => 'rakoto', 'statut' => 'tous']))->assertJsonCount(1, 'data');
    $this->actingAs(superAdmin())->getJson(route('anomalies.index', ['doctorant' => $doctorant->uuid]))->assertJsonCount(1, 'data');
    $this->actingAs(superAdmin())->getJson(route('anomalies.index', ['type' => 'valeur_tableur']))->assertJsonCount(0, 'data');
});

it('counts anomalies for the menu badge', function (): void {
    Doctorant::factory()->create(['prenoms' => '#N/A', 'directeur_these' => 'Pr RABE']);
    Doctorant::factory()->create(['prenoms' => 'Jean', 'directeur_these' => null]);

    $this->actingAs(superAdmin())->getJson(route('anomalies.compte'))
        ->assertOk()
        ->assertExactJson(['data' => ['a_traiter' => 2, 'automatiques' => 1]]);
});

it('repairs an automatic anomaly and keeps the old value', function (): void {
    $admin = superAdmin();
    $doctorant = Doctorant::factory()->create(['prenoms' => 'Michela  Stephanie', 'co_directeur' => '#REF!', 'directeur_these' => 'Pr RABE']);
    $inscription = Inscription::factory()->for($doctorant)->create(['niveau' => NiveauDoctorat::D3, 'type' => TypeInscription::Premiere]);

    foreach ([TypeAnomalie::MiseEnForme, TypeAnomalie::ValeurTableur, TypeAnomalie::TypeInscription] as $type) {
        $this->actingAs($admin)->postJson(route('anomalies.reparer', anomalie($doctorant, $type)))->assertOk()->assertJsonPath('data.statut', 'reparee');
    }

    expect($doctorant->fresh())->prenoms->toBe('Michela Stephanie')->co_directeur->toBeNull()
        ->and($inscription->fresh()->type)->toBe(TypeInscription::Reinscription)
        ->and(anomalie($doctorant, TypeAnomalie::ValeurTableur))
        ->action->toBe('automatique')
        ->traitee_par->toBe($admin->id)
        ->avant->toBe(['champ' => 'co_directeur', 'valeur' => '#REF!']);
});

it('refuses to auto repair an anomaly that needs a choice or is already handled', function (): void {
    $doctorant = Doctorant::factory()->create(['prenoms' => null]);
    $anomalie = anomalie($doctorant, TypeAnomalie::PrenomManquant);

    $this->actingAs(superAdmin())->postJson(route('anomalies.reparer', $anomalie))->assertUnprocessable();

    $anomalie->update(['statut' => StatutAnomalie::Ignoree, 'motif' => 'Inconnu']);
    $this->actingAs(superAdmin())->postJson(route('anomalies.ignorer', $anomalie), ['motif' => 'Encore'])
        ->assertUnprocessable()->assertJsonPath('message', 'Cette anomalie est déjà traitée.');
});

it('refuses to empty a name that holds a spreadsheet error', function (): void {
    $doctorant = Doctorant::factory()->create(['nom' => '#REF!', 'directeur_these' => 'Pr RABE']);

    $this->actingAs(superAdmin())->postJson(route('anomalies.reparer', anomalie($doctorant, TypeAnomalie::ValeurTableur)))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Le nom ne peut pas rester vide : corrigez-le dans le dossier.');
});

it('repairs every automatic anomaly at once', function (): void {
    Doctorant::factory()->create(['co_directeur' => '#N/A', 'directeur_these' => 'Pr RABE']);
    Doctorant::factory()->create(['prenoms' => ' Jean', 'directeur_these' => 'Pr RABE']);
    Doctorant::factory()->create(['prenoms' => null, 'directeur_these' => 'Pr RABE']);

    $this->actingAs(superAdmin())->postJson(route('anomalies.reparer-tout'))->assertOk()->assertJsonPath('data.reparees', 2);

    expect(Anomalie::query()->aTraiter()->pluck('type')->all())->toBe([TypeAnomalie::PrenomManquant]);
});

it('takes the spelling of the file and renames the account', function (): void {
    $doctorant = Doctorant::factory()->create(['nom' => 'BEZARA', 'prenoms' => 'Roussel Forent']);
    $anomalie = ecartImport($doctorant, 'prenoms', 'Roussel Florent');

    $this->actingAs(superAdmin())->postJson(route('anomalies.choisir', $anomalie), ['valeur' => 'fichier'])
        ->assertOk()->assertJsonPath('data.action', 'valeur_choisie');

    expect($doctorant->fresh()->prenoms)->toBe('Roussel Florent')
        ->and($doctorant->user->fresh()->name)->toBe('BEZARA Roussel Florent')
        ->and($anomalie->fresh()->avant)->toBe(['champ' => 'prenoms', 'valeur' => 'Roussel Forent', 'choix' => 'fichier']);
});

it('keeps the spelling of the file when asked', function (): void {
    $doctorant = Doctorant::factory()->create(['prenoms' => 'Roussel Forent']);
    $anomalie = ecartImport($doctorant, 'prenoms', 'Roussel Florent');

    $this->actingAs(superAdmin())->postJson(route('anomalies.choisir', $anomalie), ['valeur' => 'dossier'])->assertOk();
    $this->actingAs(superAdmin())->postJson(route('anomalies.choisir', ecartImport($doctorant, 'nom', 'X')), ['valeur' => 'autre'])->assertUnprocessable();

    expect($doctorant->fresh()->prenoms)->toBe('Roussel Forent')
        ->and($anomalie->fresh()->statut)->toBe(StatutAnomalie::Reparee);
});

it('gives a duplicated card to the chosen student', function (): void {
    $premier = Doctorant::factory()->create(['matricule' => '010-26']);
    $second = Doctorant::factory()->create(['matricule' => '011-26']);
    $etranger = Doctorant::factory()->create(['matricule' => '012-26']);
    $anomalie = Anomalie::factory()->create([
        'type' => TypeAnomalie::CarteEnDoubleImport, 'doctorant_id' => $premier->id, 'origine' => Anomalie::ORIGINE_IMPORT,
        'details' => ['matricule' => '149-23', 'candidats' => [['id' => $premier->id, 'libelle' => 'A', 'ligne' => 2], ['id' => $second->id, 'libelle' => 'B', 'ligne' => 3]]],
    ]);

    $this->actingAs(superAdmin())->postJson(route('anomalies.choisir', $anomalie), ['valeur' => $etranger->uuid])->assertUnprocessable();
    $this->actingAs(superAdmin())->postJson(route('anomalies.choisir', $anomalie), ['valeur' => $second->uuid])->assertOk();

    expect($second->fresh()->matricule)->toBe('149-23')
        ->and($premier->fresh()->matricule)->toBe('010-26')
        ->and($anomalie->fresh()->avant)->toBe(['doctorant_id' => $second->id, 'matricule' => '011-26']);
});

it('refuses a duplicated card already held by another student', function (): void {
    $premier = Doctorant::factory()->create(['matricule' => '010-26']);
    Doctorant::factory()->create(['matricule' => '149-23']);
    $anomalie = Anomalie::factory()->create([
        'type' => TypeAnomalie::CarteEnDoubleImport, 'doctorant_id' => $premier->id, 'origine' => Anomalie::ORIGINE_IMPORT,
        'details' => ['matricule' => '149-23', 'candidats' => [['id' => $premier->id, 'libelle' => 'A', 'ligne' => 2]]],
    ]);

    $this->actingAs(superAdmin())->postJson(route('anomalies.choisir', $anomalie), ['valeur' => $premier->uuid])
        ->assertUnprocessable()->assertJsonValidationErrors(['valeur']);
});

it('links an unknown line to a file and copies its values', function (): void {
    $doctorant = Doctorant::factory()->create(['sujet_these' => null, 'directeur_these' => null]);
    $anomalie = Anomalie::factory()->create([
        'type' => TypeAnomalie::IntrouvableImport, 'doctorant_id' => null, 'origine' => Anomalie::ORIGINE_IMPORT,
        'details' => ['libelle' => 'HOUSSEN Fils Auguste', 'ligne' => 9, 'fichier_nom' => 'theses.csv', 'valeurs' => ['nom' => 'HOUSSEN', 'sujet_these' => 'Géoressources', 'directeur_these' => 'Pr RABE', 'matricule' => '090-22']],
    ]);

    $this->actingAs(superAdmin())->postJson(route('anomalies.choisir', $anomalie), ['valeur' => $doctorant->uuid])->assertOk();

    expect($doctorant->fresh())->sujet_these->toBe('Géoressources')->directeur_these->toBe('Pr RABE')->matricule->toBe('090-22')
        ->and($anomalie->fresh())->action->toBe('rattachee')->doctorant_id->toBe($doctorant->id)
        ->and(Anomalie::query()->where('doctorant_id', $doctorant->id)->where('type', TypeAnomalie::TheseIncomplete)->aTraiter()->exists())->toBeFalse();
});

it('ignores an anomaly with a reason only', function (): void {
    $doctorant = Doctorant::factory()->create(['prenoms' => null]);
    $anomalie = anomalie($doctorant, TypeAnomalie::PrenomManquant);

    $this->actingAs(superAdmin())->postJson(route('anomalies.ignorer', $anomalie), [])->assertUnprocessable()->assertJsonValidationErrors(['motif']);
    $this->actingAs(superAdmin())->postJson(route('anomalies.ignorer', $anomalie), ['motif' => 'Prénom absent de l\'acte de naissance'])
        ->assertOk()->assertJsonPath('data.statut', 'ignoree');

    app(ControleAnomalies::class)->controler($doctorant->fresh());

    expect($anomalie->fresh())->statut->toBe(StatutAnomalie::Ignoree)->motif->toBe('Prénom absent de l\'acte de naissance');
});

it('forbids team members and students on every anomaly route', function (string $methode, string $route, bool $avecAnomalie): void {
    $doctorant = Doctorant::factory()->create(['prenoms' => null]);
    $anomalie = anomalie($doctorant, TypeAnomalie::PrenomManquant);
    $parametres = $avecAnomalie ? [$anomalie] : [];

    foreach ([User::factory()->membreEad($doctorant->equipeAccueil)->create(), $doctorant->user] as $utilisateur) {
        $this->actingAs($utilisateur)->json($methode, route($route, $parametres), ['motif' => 'x', 'valeur' => 'fichier'])->assertForbidden();
    }

    expect($anomalie->fresh()->statut)->toBe(StatutAnomalie::ATraiter);
})->with([
    'liste' => ['GET', 'anomalies.index', false],
    'compte' => ['GET', 'anomalies.compte', false],
    'réparer' => ['POST', 'anomalies.reparer', true],
    'tout réparer' => ['POST', 'anomalies.reparer-tout', false],
    'choisir' => ['POST', 'anomalies.choisir', true],
    'ignorer' => ['POST', 'anomalies.ignorer', true],
]);
