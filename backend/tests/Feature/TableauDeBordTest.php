<?php

use App\Enums\AvisEvaluation;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\FraisDoctorant;
use App\Models\Inscription;
use App\Models\Paiement;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use App\Models\User;

it('counts the current year registrations by level', function (): void {
    $annee = anneeCourante();
    $equipe = EquipeAccueil::factory()->create();
    foreach ([NiveauDoctorat::D1, NiveauDoctorat::D1, NiveauDoctorat::D3] as $niveau) {
        Inscription::factory()->for(Doctorant::factory()->dansEquipe($equipe))->for($annee, 'anneeUniversitaire')->niveau($niveau)->create();
    }
    Inscription::factory()->for(Doctorant::factory())->for($annee, 'anneeUniversitaire')->derogation(null)->create();
    Doctorant::factory()->create();

    $this->actingAs(superAdmin())->getJson(route('tableau-de-bord'))
        ->assertOk()
        ->assertJsonPath('data.annee.libelle', '2026-2027')
        ->assertJsonPath('data.doctorants_actifs', 5)
        ->assertJsonPath('data.inscrits', 4)
        ->assertJsonPath('data.par_niveau', ['D1' => 2, 'D2' => 0, 'D3' => 1, 'derogation' => 1])
        ->assertJsonPath('data.derogations_sans_decision', 1)
        ->assertJsonPath('data.actifs_sans_inscription', 1);

    $this->actingAs(User::factory()->membreEad($equipe)->create())->getJson(route('tableau-de-bord'))
        ->assertJsonPath('data.inscrits', 3)
        ->assertJsonCount(1, 'data.par_equipe');
});

it('points a student to their own file', function (): void {
    $doctorant = Doctorant::factory()->create();

    $this->actingAs($doctorant->user)->getJson(route('tableau-de-bord'))->assertJsonPath('data.doctorant_id', $doctorant->uuid);
});

it('gives the school monthly payments, candidates, statuses and payment situations', function (): void {
    $this->travelTo('2026-12-15 10:00');
    anneeCourante();
    $doctorant = Doctorant::factory()->create(['est_boursier' => true]);
    FraisDoctorant::factory()->for($doctorant)->create(['montant' => 700_000, 'montant_paye' => 200_000, 'echeance' => '2026-11-01']);
    Doctorant::factory()->create(['statut' => StatutDoctorant::Suspendu]);
    Doctorant::factory()->create(['statut' => StatutDoctorant::Candidat]);
    Paiement::factory()->for($doctorant)->create(['date_paiement' => '2026-11-10', 'montant' => 200_000]);
    Paiement::factory()->for($doctorant)->create(['date_paiement' => '2026-11-20', 'montant' => 50_000]);
    Paiement::factory()->for($doctorant)->create(['date_paiement' => '2026-11-21', 'montant' => 90_000, 'annule_le' => now()]);

    $data = $this->actingAs(superAdmin())->getJson(route('tableau-de-bord'))->assertOk()->json('data');

    expect($data['encaissements_par_mois'])->toHaveCount(12)
        ->and($data['encaissements_par_mois'][0])->toBe(['mois' => '2026-10', 'valeur' => 0])
        ->and($data['encaissements_par_mois'][1])->toBe(['mois' => '2026-11', 'valeur' => 250_000])
        ->and($data['actes_par_mois'])->toHaveCount(12)
        ->and($data['candidats'])->toBe(['en_attente' => 1, 'admis_jury' => 0, 'ajourne' => 0, 'non_admis' => 0])
        ->and($data['statuts'])->toBe(['actif' => 1, 'suspendu' => 1, 'abandon' => 0, 'diplome' => 0])
        ->and($data['boursiers'])->toBe(1)
        ->and($data['paiements_situation']['en_retard'])->toBe(1)
        ->and($data['inscrits_par_annee'][0]['libelle'])->toBe('2026-2027');
});

it('counts reports to record, opinions and reminders, within the member teams', function (): void {
    $this->travelTo('2026-12-15 10:00');
    anneeCourante();
    $equipe = EquipeAccueil::factory()->create();
    $passee = Seance::factory()->create(['date' => '2026-12-10']);
    $future = Seance::factory()->create(['date' => '2026-12-20', 'titre' => 'Séminaire de fin d\'année']);
    $avecPv = Passage::factory()->for($passee)->for(Doctorant::factory()->dansEquipe($equipe))->create();
    ProcesVerbal::factory()->pour($avecPv)->avis(AvisEvaluation::NonValide)->create(['evalue_le' => '2026-12-10']);
    Passage::factory()->for($passee)->for(Doctorant::factory()->dansEquipe($equipe))->create();
    Passage::factory()->for($passee)->for(Doctorant::factory())->create();
    Passage::factory()->for($future)->for(Doctorant::factory()->dansEquipe($equipe))->create();

    $this->actingAs(superAdmin())->getJson(route('tableau-de-bord'))
        ->assertJsonPath('data.pv.a_saisir', 2)
        ->assertJsonPath('data.pv.avis.non_valide', 1)
        ->assertJsonPath('data.pv.rappels.0.type', 'nouvelle_presentation')
        ->assertJsonPath('data.seances_a_venir.0.titre', 'Séminaire de fin d\'année');

    $this->actingAs(User::factory()->membreEad($equipe)->create())->getJson(route('tableau-de-bord'))
        ->assertJsonPath('data.pv.a_saisir', 1)
        ->assertJsonPath('data.pv.rappels_total', 1)
        ->assertJsonPath('data.encaissements_par_mois', null)
        ->assertJsonPath('data.actes_par_mois', null)
        ->assertJsonPath('data.candidats', null)
        ->assertJsonPath('data.reste_a_recouvrer', null);
});
