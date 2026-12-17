<?php

use App\Enums\NiveauDoctorat;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\ProcesVerbal;
use App\Models\User;
use App\Support\FichesResultat;
use App\Support\GenerateurFichesEvaluation;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo('2026-12-16 10:00');
    Storage::fake(ProcesVerbal::DISQUE);
    tarifsInscription();
    $this->annee = anneeCourante();
    $this->suivante = AnneeUniversitaire::factory()->rentree(2027)->create();
    $this->admin = superAdmin();
    $this->doctorant = Doctorant::factory()->create();
    Inscription::factory()->for($this->doctorant)->for($this->annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();
    $this->pv = ProcesVerbal::factory()->create([
        'passage_id' => null, 'doctorant_id' => $this->doctorant->id, 'niveau' => 'D1', 'est_derogation' => false,
        'admis' => null, 'credits_accordes' => 90, 'remarques_generales' => 'Bon travail.', 'evalue_le' => '2026-12-15',
    ]);
    $this->minimum = ['version' => 'projet_these', 'avis_comite' => 'valide', 'evalue_le' => '2026-12-16'];
});

it('saves only the fields sent while the school is typing', function (): void {
    $this->actingAs($this->admin)->patchJson(route('proces-verbaux.champs', $this->pv), ['remarques_rapport' => 'Titre à changer.'])
        ->assertOk()->assertJsonPath('data.remarques_rapport', 'Titre à changer.')->assertJsonPath('data.credits_accordes', 90);

    expect($this->pv->fresh())->remarques_generales->toBe('Bon travail.')->saisi_par->toBe($this->admin->id);
});

it('refuses a wrong value and keeps the saved one', function (array $champs, string $champ): void {
    $this->actingAs($this->admin)->patchJson(route('proces-verbaux.champs', $this->pv), $champs)->assertUnprocessable()->assertJsonValidationErrors($champ);
    expect($this->pv->fresh())->credits_accordes->toBe(90)->evalue_le->toDateString()->toBe('2026-12-15');
})->with([
    'crédits' => [['credits_accordes' => 151], 'credits_accordes'],
    'date à venir' => [['evalue_le' => '2026-12-17'], 'evalue_le'],
    'avis du comité retiré' => [['avis_comite' => null], 'avis_comite'],
]);

it('notes the admission while typing but enrols the student only at the end', function (): void {
    $this->actingAs($this->admin)->patchJson(route('proces-verbaux.champs', $this->pv), ['admis' => true])->assertOk()->assertJsonPath('data.admis', true);
    expect($this->doctorant->inscriptions()->count())->toBe(1);

    $this->patchJson(route('proces-verbaux.champs', $this->pv), ['admis' => false])->assertOk()->assertJsonMissingPath('avertissement');
    $this->patchJson(route('proces-verbaux.champs', $this->pv), ['admis' => true])->assertOk();
    $this->putJson(route('proces-verbaux.modifier', $this->pv), [...$this->minimum, 'admis' => true])
        ->assertOk()->assertJsonPath('message', 'PV mis à jour. Inscrit en D2 pour 2027-2028 (en attente), avec les frais obligatoires.');
    expect($this->doctorant->inscriptions()->where('niveau', 'D2')->sole()->proces_verbal_id)->toBe($this->pv->id);

    $this->patchJson(route('proces-verbaux.champs', $this->pv), ['admis' => false])->assertOk()
        ->assertJsonPath('avertissement', fn (string $texte): bool => str_contains($texte, "L'inscription en D2 pour 2027-2028"));
});

it('keeps the derogation request for D3 students only while typing', function (): void {
    $this->actingAs($this->admin)->patchJson(route('proces-verbaux.champs', $this->pv), ['derogation_a_deposer' => true])->assertOk()->assertJsonPath('data.derogation_a_deposer', false);
    $this->pv->update(['niveau' => 'D3']);
    $this->patchJson(route('proces-verbaux.champs', $this->pv), ['derogation_a_deposer' => true])->assertOk()->assertJsonPath('data.derogation_a_deposer', true);
});

it('puts a result already sent back on hold at the first real change only', function (): void {
    $this->pv->update(['resultat_notifie_le' => now()]);

    $this->actingAs($this->admin)->patchJson(route('proces-verbaux.champs', $this->pv), ['credits_accordes' => 90])->assertOk();
    expect($this->pv->fresh()->resultat_a_renvoyer)->toBeFalse();
    $this->patchJson(route('proces-verbaux.champs', $this->pv), ['credits_accordes' => 100])->assertOk();
    expect($this->pv->fresh()->resultat_a_renvoyer)->toBeTrue();
});

it('creates a single report when the same entry is sent twice', function (): void {
    $saisie = [...$this->minimum, 'cle' => (string) Str::uuid()];
    $route = route('doctorants.proces-verbaux.creer', $this->doctorant);

    $premier = $this->actingAs($this->admin)->postJson($route, $saisie)->assertCreated()->json('data.id');
    $this->postJson($route, [...$saisie, 'credits_accordes' => 30])->assertOk()->assertJsonPath('data.id', $premier)->assertJsonPath('data.credits_accordes', 30);
    $this->postJson($route, [...$saisie, 'cle' => (string) Str::uuid()])->assertCreated();
    $this->postJson($route, [...$saisie, 'cle' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('cle');

    expect($this->doctorant->procesVerbaux()->count())->toBe(3);
});

it('cancels an entry started by mistake the same day', function (): void {
    $this->actingAs($this->admin)->deleteJson(route('proces-verbaux.annuler-saisie', $this->pv))->assertOk()->assertJsonPath('message', 'Saisie annulée.');
    expect(ProcesVerbal::query()->count())->toBe(0);
});

it('never cancels a report that is older, sent or followed by an enrolment', function (string $cas): void {
    match ($cas) {
        'ancien' => $this->pv->forceFill(['created_at' => now()->subDays(2)])->save(),
        'notifié' => $this->pv->update(['resultat_notifie_le' => now()]),
        'inscrit' => Inscription::factory()->for($this->doctorant)->for($this->suivante, 'anneeUniversitaire')->create(['proces_verbal_id' => $this->pv->id]),
    };

    $this->actingAs($this->admin)->deleteJson(route('proces-verbaux.annuler-saisie', $this->pv))->assertUnprocessable();
    expect(ProcesVerbal::query()->count())->toBe(1);
})->with(['ancien', 'notifié', 'inscrit']);

it('keeps these entries for the school', function (): void {
    foreach ([$this->doctorant->user, User::factory()->membreEad()->create()] as $utilisateur) {
        $this->actingAs($utilisateur)->patchJson(route('proces-verbaux.champs', $this->pv), ['admis' => true])->assertForbidden();
        $this->actingAs($utilisateur)->deleteJson(route('proces-verbaux.annuler-saisie', $this->pv))->assertForbidden();
    }
    expect($this->pv->fresh()->admis)->toBeNull();
});

it('records an adjourned student as not admitted, and never enrols them', function (): void {
    $this->doctorant->update(['genre' => 'F']);

    $this->actingAs($this->admin)->patchJson(route('proces-verbaux.champs', $this->pv), ['admis' => false, 'ajourne' => true])->assertOk()
        ->assertJsonPath('data.ajourne', true)->assertJsonPath('data.admis', false)->assertJsonPath('data.decision_conseil', 'Ajournée');
    $this->putJson(route('proces-verbaux.modifier', $this->pv), [...$this->minimum, 'admis' => false, 'ajourne' => true])->assertOk()
        ->assertJsonPath('data.ajourne', true);
    expect($this->doctorant->inscriptions()->count())->toBe(1);

    $this->patchJson(route('proces-verbaux.champs', $this->pv), ['admis' => true])->assertOk()
        ->assertJsonPath('data.ajourne', false)->assertJsonPath('data.admis', true);
    $this->patchJson(route('proces-verbaux.champs', $this->pv), ['ajourne' => true])->assertOk()->assertJsonPath('data.admis', false);
    $this->patchJson(route('proces-verbaux.champs', $this->pv), ['admis' => null])->assertOk()
        ->assertJsonPath('data.ajourne', false)->assertJsonPath('data.decision_conseil', null);
});

it('prints the decision written by hand instead of the ticked box', function (): void {
    $this->actingAs($this->admin)->patchJson(route('proces-verbaux.champs', $this->pv), ['admis' => false, 'decision_texte' => '  Nouvelle présentation en mars 2027 '])->assertOk()
        ->assertJsonPath('data.decision_conseil', 'Nouvelle présentation en mars 2027');
    $pv = $this->pv->fresh();

    expect(FichesResultat::decisionConseil($pv))->toBe('Nouvelle présentation en mars 2027')
        ->and($pv->phraseResultat())->toContain('Décision du Conseil : Nouvelle présentation en mars 2027.')
        ->and(FichesResultat::html(collect([$pv])))->toContain(e('Nouvelle présentation en mars 2027'));

    $this->patchJson(route('proces-verbaux.champs', $this->pv), ['decision_texte' => ' '])->assertOk()->assertJsonPath('data.decision_texte', null)
        ->assertJsonPath('data.decision_conseil', 'Non admis');
    $this->patchJson(route('proces-verbaux.champs', $this->pv), ['decision_texte' => str_repeat('a', 256)])->assertUnprocessable()->assertJsonValidationErrors('decision_texte');
});

it('lists the adjourned students apart', function (): void {
    $this->pv->update(['admis' => false, 'ajourne' => true]);
    ProcesVerbal::factory()->create(['doctorant_id' => Doctorant::factory()->create()->id, 'passage_id' => null, 'admis' => false]);

    $this->actingAs($this->admin)->getJson(route('evaluations.index', ['admis' => 'ajourne']))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.ajourne', true);
    $this->getJson(route('evaluations.index', ['admis' => 'non']))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.ajourne', false);
});

it('takes « Ajourné(e) » as an opinion of the committee, with its follow-up', function (): void {
    $this->actingAs($this->admin)->patchJson(route('proces-verbaux.champs', $this->pv), ['avis_rapport' => 'ajourne', 'avis_document' => 'ajourne', 'avis_comite' => 'ajourne'])->assertOk()
        ->assertJsonPath('data.avis_comite_libelle', 'Ajourné(e)')->assertJsonPath('data.avis_rapport', 'ajourne')
        ->assertJsonPath('data.rappels.0.type', 'ajournement');
    $pv = $this->pv->fresh();

    expect(ProcesVerbal::query()->avecSuites()->pluck('id')->all())->toBe([$pv->id])
        ->and(FichesResultat::html(collect([$pv])))->toContain('Avis du comité de suivi : <strong>Ajourné(e)</strong>')
        ->and(GenerateurFichesEvaluation::html(collect([$pv->load(['doctorant.equipeAccueil'])]), remarquesEcole: false))->toContain('<th class="ajourne">Ajourné(e)</th>');
});

it('prints the mode of the hearing chosen in the report, even for a committee held outside a session', function (): void {
    expect(FichesResultat::html(collect([$this->pv])))->not->toContain("L'audition s'est déroulée");

    $this->actingAs($this->admin)->patchJson(route('proces-verbaux.champs', $this->pv), ['modalite_audition' => 'visioconference'])->assertOk()
        ->assertJsonPath('data.modalite_audition', 'visioconference');
    $this->patchJson(route('proces-verbaux.champs', $this->pv), ['modalite_audition' => 'zoom'])->assertJsonValidationErrors('modalite_audition');

    expect(FichesResultat::html(collect([$this->pv->fresh()])))->toContain(e("L'audition s'est déroulée en"))->toContain('VISIOCONFÉRENCE')
        ->not->toContain("Heure d'audition");
});
