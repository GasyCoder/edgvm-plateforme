<?php

use App\Enums\AvisEvaluation;
use App\Enums\NiveauDoctorat;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\ProcesVerbal;
use App\Models\User;

beforeEach(function (): void {
    $this->travelTo('2026-12-15 10:00');
    $this->annee = anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
});

/** PV hors séance d'un doctorant inscrit cette année au niveau donné. */
function pvEvalue(EquipeAccueil $equipe, string $nom, string $niveau = 'D2', array $pv = []): ProcesVerbal
{
    $doctorant = Doctorant::factory()->dansEquipe($equipe)->create(['nom' => $nom, 'directeur_these' => 'Professeur Tit RASOANANDRASANA Emilienne']);
    Inscription::factory()->for($doctorant)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::from($niveau))->create();

    return ProcesVerbal::factory()->create(['passage_id' => null, 'doctorant_id' => $doctorant->id, 'niveau' => $niveau, ...$pv]);
}

it('lists the reports to notify, the notified ones and the follow-ups, with their counts', function (): void {
    $aNotifier = pvEvalue($this->equipe, 'RABE', 'D1', ['admis' => true, 'evalue_le' => '2026-12-10']);
    pvEvalue($this->equipe, 'ZAFY', 'D3', ['avis_comite' => AvisEvaluation::ValideSousReserve, 'resultat_notifie_le' => now(), 'evalue_le' => '2026-12-09']);
    pvEvalue($this->equipe, 'KOTO', 'D2', ['resultat_notifie_le' => now()]);

    $this->actingAs($this->admin)->getJson(route('evaluations.index'))
        ->assertOk()
        ->assertJsonPath('compteurs', ['a_notifier' => 1, 'notifies' => 2, 'suites' => 1])
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $aNotifier->id)
        ->assertJsonPath('data.0.doctorant.nom_complet', $aNotifier->doctorant->nomComplet())
        ->assertJsonPath('data.0.doctorant.equipe', 'EAD 1')
        ->assertJsonPath('data.0.niveau', 'D1')
        ->assertJsonPath('data.0.admis', true)
        ->assertJsonPath('data.0.avis_comite_libelle', 'Validé')
        ->assertJsonPath('data.0.directeur', 'Professeur Tit RASOANANDRASANA Emilienne')
        ->assertJsonPath('data.0.notifie_le', null);

    $this->actingAs($this->admin)->getJson(route('evaluations.index', ['onglet' => 'notifies']))
        ->assertJsonCount(2, 'data')->assertJsonPath('data.0.doctorant.nom_complet', fn (string $nom) => str_starts_with($nom, 'KOTO'));
    $this->actingAs($this->admin)->getJson(route('evaluations.index', ['onglet' => 'suites']))
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.rappels.0.type', 'corrections');
});

it('puts a report back to notify when its result changes after sending', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE', 'D2', ['resultat_notifie_le' => now()]);

    $pv->update(['remarques_ecole' => 'Note interne']);
    expect($pv->fresh()->resultat_a_renvoyer)->toBeFalse();

    $pv->update(['avis_comite' => AvisEvaluation::NonValide]);
    expect($pv->fresh()->resultat_a_renvoyer)->toBeTrue();

    $this->actingAs($this->admin)->getJson(route('evaluations.index'))
        ->assertJsonPath('compteurs.a_notifier', 1)->assertJsonPath('data.0.a_renvoyer', true);
});

it('filters the evaluations by name, level, committee opinion and admission', function (): void {
    pvEvalue($this->equipe, 'RABE', 'D1', ['admis' => true]);
    pvEvalue($this->equipe, 'ZAFY', 'D2', ['admis' => false, 'avis_comite' => AvisEvaluation::NonValide]);
    pvEvalue($this->equipe, 'KOTO', 'D3', ['admis' => null]);
    $liste = fn (array $filtres) => $this->actingAs($this->admin)->getJson(route('evaluations.index', $filtres))->json('data.*.doctorant.nom_complet');

    expect($liste(['recherche' => 'zaf']))->toHaveCount(1)
        ->and($liste(['niveau' => 'D3']))->toHaveCount(1)
        ->and($liste(['avis' => 'non_valide']))->toHaveCount(1)
        ->and($liste(['admis' => 'oui']))->toHaveCount(1)
        ->and($liste(['admis' => 'non']))->toHaveCount(1)
        ->and($liste(['admis' => 'aucun']))->toHaveCount(1);
});

it('shows the enrolment created for the next year when the student is admitted', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE', 'D1', ['admis' => true]);
    $suivante = AnneeUniversitaire::factory()->rentree(2027)->create();
    Inscription::factory()->for($pv->doctorant)->for($suivante, 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create(['statut' => 'en_attente']);

    $this->actingAs($this->admin)->getJson(route('evaluations.index'))
        ->assertJsonPath('data.0.inscription_suivante', ['annee' => '2027-2028', 'niveau' => 'D2', 'statut_libelle' => 'En attente']);
});

it('keeps the evaluations page for the school', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE');

    $this->actingAs($pv->doctorant->user)->getJson(route('evaluations.index'))->assertForbidden();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->getJson(route('evaluations.index'))->assertForbidden();
});
