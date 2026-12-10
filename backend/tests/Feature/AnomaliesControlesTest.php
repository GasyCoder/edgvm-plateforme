<?php

use App\Anomalies\ControleAnomalies;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutAnomalie;
use App\Enums\StatutDoctorant;
use App\Enums\TypeAnomalie;
use App\Enums\TypeInscription;
use App\Models\AnneeUniversitaire;
use App\Models\Anomalie;
use App\Models\Doctorant;
use App\Models\Inscription;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;

/**
 * Anomalies d'un type pour un dossier.
 */
function anomaliesDe(Doctorant $doctorant, TypeAnomalie $type): Collection
{
    return Anomalie::query()->where('doctorant_id', $doctorant->id)->where('type', $type)->get();
}

function controler(Doctorant $doctorant): void
{
    app(ControleAnomalies::class)->controler($doctorant->fresh());
}

it('detects a spreadsheet error value and stops reporting it once fixed', function (): void {
    $doctorant = Doctorant::factory()->create(['prenoms' => '#REF!', 'directeur_these' => 'Pr RABE']);

    controler($doctorant);

    $anomalie = anomaliesDe($doctorant, TypeAnomalie::ValeurTableur)->sole();
    expect($anomalie->statut)->toBe(StatutAnomalie::ATraiter)
        ->and($anomalie->details['champ'])->toBe('prenoms')
        ->and($anomalie->details['valeur'])->toBe('#REF!');

    $doctorant->update(['prenoms' => 'Jean']);
    controler($doctorant);

    expect($anomalie->fresh())->statut->toBe(StatutAnomalie::Reparee)->action->toBe('disparue');
});

it('detects extra spaces in names and thesis fields', function (): void {
    $doctorant = Doctorant::factory()->create(['nom' => ' RAMA', 'prenoms' => 'Michela  Stephanie', 'directeur_these' => 'Pr RABE']);

    controler($doctorant);

    expect(anomaliesDe($doctorant, TypeAnomalie::MiseEnForme)->pluck('details.champ')->sort()->values()->all())->toBe(['nom', 'prenoms']);
});

it('detects a D2 inscription marked as first enrolment', function (): void {
    $inscription = Inscription::factory()->for(anneeCourante(), 'anneeUniversitaire')->create(['niveau' => NiveauDoctorat::D2, 'type' => TypeInscription::Premiere]);
    Inscription::factory()->niveau(NiveauDoctorat::D1)->for($inscription->doctorant)->create();

    controler($inscription->doctorant);

    $anomalie = anomaliesDe($inscription->doctorant, TypeAnomalie::TypeInscription)->sole();
    expect($anomalie->details['inscription_id'])->toBe($inscription->id);
});

it('detects a missing first name', function (): void {
    $doctorant = Doctorant::factory()->create(['prenoms' => null]);

    controler($doctorant);

    expect(anomaliesDe($doctorant, TypeAnomalie::PrenomManquant))->toHaveCount(1);
});

it('detects an active student without subject or director but not a candidate', function (): void {
    $actif = Doctorant::factory()->create(['sujet_these' => 'Sujet', 'directeur_these' => null]);
    $complet = Doctorant::factory()->create(['sujet_these' => 'Sujet', 'directeur_these' => 'Pr RABE']);
    $candidat = Doctorant::factory()->create(['sujet_these' => null, 'statut' => StatutDoctorant::Candidat]);

    collect([$actif, $complet, $candidat])->each(fn (Doctorant $doctorant) => controler($doctorant));

    expect(anomaliesDe($actif, TypeAnomalie::TheseIncomplete)->sole()->details['manque'])->toBe(['directeur_these'])
        ->and(anomaliesDe($complet, TypeAnomalie::TheseIncomplete))->toBeEmpty()
        ->and(anomaliesDe($candidat, TypeAnomalie::TheseIncomplete))->toBeEmpty();
});

it('reports a probable duplicate once per pair', function (): void {
    $premier = Doctorant::factory()->create(['numero_piece' => '401011012345']);
    $second = Doctorant::factory()->create(['numero_piece' => '401011012345']);

    controler($second);
    controler($premier);

    $anomalie = Anomalie::query()->where('type', TypeAnomalie::DoublonProbable)->sole();
    expect($anomalie->doctorant_id)->toBe($premier->id)
        ->and($anomalie->doctorant_lie_id)->toBe($second->id)
        ->and($anomalie->details['raisons'])->toBe(['numero_piece']);
});

it('does not pair files on a placeholder identity number', function (string $numero): void {
    $premier = Doctorant::factory()->create(['numero_piece' => $numero]);
    $second = Doctorant::factory()->create(['numero_piece' => $numero]);

    controler($premier);
    controler($second);

    expect(Anomalie::query()->where('type', TypeAnomalie::DoublonProbable)->count())->toBe(0);
})->with(['#N/A', '0', '000 000', '-']);

it('finds a duplicate with a close name and the same birth date', function (): void {
    $premier = Doctorant::factory()->create(['nom' => 'JAOMARY', 'prenoms' => 'Sandrina', 'date_naissance' => '1976-06-29']);
    $second = Doctorant::factory()->create(['nom' => 'JAONARY', 'prenoms' => 'Sandrina', 'date_naissance' => '1976-06-29']);

    controler($premier);

    expect(Anomalie::query()->where('type', TypeAnomalie::DoublonProbable)->sole()->doctorant_lie_id)->toBe($second->id);
});

it('does not flag different people born the same day', function (): void {
    $premier = Doctorant::factory()->create(['nom' => 'RAKOTO', 'prenoms' => 'Jean', 'date_naissance' => '1990-01-01']);
    Doctorant::factory()->create(['nom' => 'ANDRIANARISOA', 'prenoms' => 'Fanja', 'date_naissance' => '1990-01-01']);

    controler($premier);

    expect(Anomalie::query()->where('type', TypeAnomalie::DoublonProbable)->count())->toBe(0);
});

it('flags a probable derogation from the card number year', function (string $matricule, bool $attendu): void {
    $annee = AnneeUniversitaire::factory()->rentree(2025)->courante()->create();
    $doctorant = Doctorant::factory()->create(['matricule' => $matricule]);
    Inscription::factory()->niveau(NiveauDoctorat::D3)->for($doctorant)->for($annee, 'anneeUniversitaire')->create();

    controler($doctorant);

    expect(anomaliesDe($doctorant, TypeAnomalie::DerogationProbable)->isNotEmpty())->toBe($attendu);
})->with([
    'carte de 2017-2018' => ['025-18', true],
    'carte de 2022-2023' => ['140-23', false],
    'matricule sans année' => ['EDGVM-2026-0001', false],
]);

it('uses the oldest inscription before the card number to date the first year', function (): void {
    $courante = AnneeUniversitaire::factory()->rentree(2025)->courante()->create();
    $ancienne = AnneeUniversitaire::factory()->rentree(2020)->create();
    $doctorant = Doctorant::factory()->create(['matricule' => '250-25']);
    Inscription::factory()->niveau(NiveauDoctorat::D1)->for($doctorant)->for($ancienne, 'anneeUniversitaire')->create();
    Inscription::factory()->niveau(NiveauDoctorat::D3)->for($doctorant)->for($courante, 'anneeUniversitaire')->create();

    controler($doctorant);

    expect(anomaliesDe($doctorant, TypeAnomalie::DerogationProbable)->sole()->details['premiere_annee'])->toBe('2020-2021');
});

it('never reopens an ignored anomaly', function (): void {
    $doctorant = Doctorant::factory()->create(['prenoms' => null]);
    controler($doctorant);
    anomaliesDe($doctorant, TypeAnomalie::PrenomManquant)->sole()->update(['statut' => StatutAnomalie::Ignoree, 'motif' => 'Prénom inconnu']);

    controler($doctorant);

    expect(anomaliesDe($doctorant, TypeAnomalie::PrenomManquant)->sole()->statut)->toBe(StatutAnomalie::Ignoree);
});

it('reopens a repaired anomaly when the problem comes back', function (): void {
    $doctorant = Doctorant::factory()->create(['prenoms' => null]);
    controler($doctorant);
    $doctorant->update(['prenoms' => 'Jean']);
    controler($doctorant);
    $doctorant->update(['prenoms' => null]);

    controler($doctorant);

    expect(anomaliesDe($doctorant, TypeAnomalie::PrenomManquant)->sole()->statut)->toBe(StatutAnomalie::ATraiter);
});

it('checks every file at night', function (): void {
    Doctorant::factory()->count(2)->create(['prenoms' => null]);

    $this->artisan('anomalies:controler')->expectsOutputToContain('2 dossiers contrôlés')->assertSuccessful();

    expect(Anomalie::query()->where('type', TypeAnomalie::PrenomManquant)->count())->toBe(2);
});

it('schedules the check of every file at 2 am', function (): void {
    $taches = collect(app(Schedule::class)->events())
        ->filter(fn ($tache) => str_contains((string) $tache->command, 'anomalies:controler'));

    expect($taches)->toHaveCount(1)
        ->and($taches->first()->expression)->toBe('0 2 * * *');
});

it('checks the canevas text fields too', function (): void {
    $doctorant = Doctorant::factory()->create(['nom_mere' => '#N/A', 'bac_serie' => ' D ']);

    controler($doctorant);

    expect(anomaliesDe($doctorant, TypeAnomalie::ValeurTableur)->pluck('details.champ')->all())->toBe(['nom_mere'])
        ->and(anomaliesDe($doctorant, TypeAnomalie::MiseEnForme)->pluck('details.champ')->all())->toBe(['bac_serie']);
});
