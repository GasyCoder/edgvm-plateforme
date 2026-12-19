<?php

use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Enums\TypeFormulaireComite;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\ProcesVerbal;
use App\Models\Reglage;
use App\Models\User;
use App\Support\FormulaireComite;

beforeEach(function (): void {
    $this->travelTo('2026-12-18 09:00');
    $this->annee = anneeCourante();
    $this->passee = AnneeUniversitaire::factory()->rentree(2025)->create();
    $this->admin = superAdmin();
});

function doctorantDuComite(AnneeUniversitaire $annee, NiveauDoctorat $niveau, array $inscription = [], array $valeurs = []): Doctorant
{
    $doctorant = Doctorant::factory()->create($valeurs);
    Inscription::factory()->for($doctorant)->for($annee, 'anneeUniversitaire')->niveau($niveau)->create($inscription);

    return $doctorant;
}

function formulaireHtml(Doctorant $doctorant): string
{
    return html_entity_decode(FormulaireComite::html(collect([FormulaireComite::de($doctorant->fresh())])), ENT_QUOTES);
}

function pagesDuPdf(string $pdf): int
{
    return preg_match_all('#/Type\s*/Page\b#', $pdf);
}

it('chooses the form of the meeting before and after the new registration, in the file and in the list', function (string $quand, NiveauDoctorat $niveau, bool $derogation, TypeFormulaireComite $attendu): void {
    $doctorant = doctorantDuComite($quand === 'inscrit' ? $this->annee : $this->passee, $niveau, ['est_derogation' => $derogation, 'motif_derogation' => $derogation ? 'Retard' : null]);

    expect(FormulaireComite::de($doctorant)->type())->toBe($attendu);
    foreach (TypeFormulaireComite::cases() as $type) {
        $this->actingAs($this->admin)->getJson(route('formulaires-comite.index', ['type' => $type->value]))->assertOk()->assertJsonCount($type === $attendu ? 1 : 0, 'data');
    }
})->with([
    'D1 inscrit' => ['inscrit', NiveauDoctorat::D1, false, TypeFormulaireComite::Proposition],
    'D1 à réinscrire' => ['ancien', NiveauDoctorat::D1, false, TypeFormulaireComite::RendezVous1],
    'D2 inscrit' => ['inscrit', NiveauDoctorat::D2, false, TypeFormulaireComite::RendezVous1],
    'D2 à réinscrire' => ['ancien', NiveauDoctorat::D2, false, TypeFormulaireComite::RendezVous2],
    'D3 inscrit' => ['inscrit', NiveauDoctorat::D3, false, TypeFormulaireComite::RendezVous2],
    'D3 à réinscrire' => ['ancien', NiveauDoctorat::D3, false, TypeFormulaireComite::RendezVous3],
    'dérogation inscrite' => ['inscrit', NiveauDoctorat::D3, true, TypeFormulaireComite::RendezVous3],
    'dérogation à réinscrire' => ['ancien', NiveauDoctorat::D3, true, TypeFormulaireComite::RendezVous3],
]);

it('gives the same form before and after the result, so that nothing is revealed', function (): void {
    $doctorant = doctorantDuComite($this->passee, NiveauDoctorat::D1);
    $pv = ProcesVerbal::factory()->for($doctorant)->create(['resultat_notifie_le' => null]);
    Inscription::factory()->for($doctorant)->for($this->annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create(['statut' => StatutInscription::EnAttente, 'proces_verbal_id' => $pv->id]);

    expect(FormulaireComite::de($doctorant->fresh())->type())->toBe(TypeFormulaireComite::RendezVous1);
    $pv->update(['resultat_notifie_le' => now()]);
    expect(FormulaireComite::de($doctorant->fresh())->type())->toBe(TypeFormulaireComite::RendezVous1);
});

it('fills the report with the file and ticks the meeting, the rest is written by hand', function (): void {
    MembreEquipe::factory()->create(['nom' => 'RASOANANDRASANA Emilienne', 'titre' => 'Professeur Titulaire']);
    Reglage::definir('actes.signataire_nom', 'RABE Directrice');
    $doctorant = doctorantDuComite($this->annee, NiveauDoctorat::D3, [], ['nom' => 'Rakoto', 'prenoms' => 'Jean', 'matricule' => '012-24', 'directeur_these' => 'Pr RASOANANDRASANA Emilienne', 'co_directeur' => null, 'co_encadrant' => 'Docteur RABE Paul']);

    $html = formulaireHtml($doctorant);
    expect($html)->toContain('RAPPORT DU COMITÉ DE THÈSE', 'RAKOTO Jean', '012-24', 'Professeur Titulaire RASOANANDRASANA Emilienne', 'Docteur RABE Paul', 'RABE Directrice')
        ->toContain('FAVORABLE à la soutenance avant le', 'Remarques du Doctorant', "FICHE D'ÉVALUATION", "Objectifs à réaliser dans l'année", ...FormulaireComite::CRITERES)
        ->not->toContain('Composition du Comité');
    expect(substr_count($html, '>X</span>'))->toBe(1)->and($html)->toContain('>X</span>RDV 2');
    expect(preg_match('/[—–]/u', $html))->toBe(0);
});

it('fills the composition of the committee of a new student', function (): void {
    $doctorant = doctorantDuComite($this->annee, NiveauDoctorat::D1, ['date_inscription' => '2026-12-10'], ['sujet_these' => 'Étude des plantes', 'directeur_these' => null]);

    expect(formulaireHtml($doctorant))->toContain('Composition du Comité de Suivi de Thèse', '10/12/2026', 'ÉTUDE DES PLANTES', 'Visa du laboratoire')->not->toContain('RAPPORT DU COMITÉ')
        ->and(FormulaireComite::de($doctorant->fresh())->manques())->toBe(['Directeur de thèse', 'Personnalités extérieures']);
});

it('keeps the number of pages of the model, even with the longest file', function (): void {
    $long = ['nom' => 'Randriamanantenasoa', 'prenoms' => 'Jean Baptiste Emmanuel Florentin', 'sujet_these' => str_repeat('Valorisation pharmacologique des plantes ', 11),
        'directeur_these' => 'Professeur Titulaire RAZAFINDRAMAROLAHY Emilienne Jeannine Fanjaniaina', 'co_directeur' => 'Docteur ANDRIANTSIMAHAVANDY Abel Christophe Heritiana', 'co_encadrant' => 'Docteur RAKOTONDRAMANANA Heritiana Joseph Emmanuel'];

    foreach ([NiveauDoctorat::D1, NiveauDoctorat::D2] as $niveau) {
        $formulaire = FormulaireComite::de(doctorantDuComite($this->annee, $niveau, [], $long));
        expect(pagesDuPdf(FormulaireComite::pdf(collect([$formulaire]))))->toBe($formulaire->type()->pages());
    }
    foreach (TypeFormulaireComite::cases() as $type) {
        expect(pagesDuPdf(FormulaireComite::pdf(collect([FormulaireComite::vierge($type)]))))->toBe($type->pages());
    }
});

it('shows a student their own form only, once the school offers it', function (): void {
    $moi = doctorantDuComite($this->annee, NiveauDoctorat::D2);
    $autre = doctorantDuComite($this->annee, NiveauDoctorat::D2);
    $membre = User::factory()->membreEad($moi->equipeAccueil)->create();
    $url = fn (Doctorant $d) => route('formulaires-comite.un', [$d, 'pdf']);

    $this->actingAs($moi->user)->getJson(route('documents-niveau.index'))->assertOk()->assertJsonPath('data.comite', null);
    $this->actingAs($moi->user)->get($url($moi))->assertForbidden();
    $avant = $this->actingAs($moi->user)->getJson(route('mon-espace'))->json('data.documents');

    $this->actingAs($this->admin)->putJson(route('formulaires-comite.regler'), ['visible' => true])->assertOk()->assertJsonPath('data.visible', true);

    $this->actingAs($moi->user)->getJson(route('documents-niveau.index'))->assertJsonPath('data.comite', [
        'titre' => 'Rapport du comité de thèse, RDV 1', 'moment' => 'Avant la réinscription en 2e année', 'pages' => 4, 'url' => "/telechargements/doctorants/{$moi->uuid}/formulaire-comite.pdf",
    ]);
    expect($this->actingAs($moi->user)->getJson(route('mon-espace'))->json('data.documents'))->toBe($avant + 1);
    $reponse = $this->actingAs($moi->user)->get($url($moi))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($reponse->headers->get('Cache-Control'))->toContain('private');

    $this->actingAs($moi->user)->get($url($autre))->assertForbidden();
    $this->actingAs($membre)->get($url($moi))->assertForbidden();
    foreach ([$moi->user, $membre] as $compte) {
        $this->actingAs($compte)->getJson(route('formulaires-comite.index'))->assertForbidden();
        $this->actingAs($compte)->putJson(route('formulaires-comite.regler'), ['visible' => false])->assertForbidden();
        $this->actingAs($compte)->get(route('formulaires-comite.lot', ['format' => 'pdf', 'tous' => 1]))->assertForbidden();
        $this->actingAs($compte)->get(route('formulaires-comite.vierge', ['rdv1', 'pdf']))->assertForbidden();
    }
});

it('lists the active students by form for the school and prints several forms at once', function (): void {
    $d1 = doctorantDuComite($this->annee, NiveauDoctorat::D1, [], ['nom' => 'Andria']);
    $d2 = doctorantDuComite($this->annee, NiveauDoctorat::D2, [], ['nom' => 'Bema']);
    doctorantDuComite($this->passee, NiveauDoctorat::D3, [], ['nom' => 'Celestin']);
    doctorantDuComite($this->annee, NiveauDoctorat::D2, [], ['nom' => 'Parti', 'statut' => StatutDoctorant::Abandon]);
    Doctorant::factory()->create(['nom' => 'Sans inscription']);

    $this->actingAs($this->admin)->getJson(route('formulaires-comite.index'))->assertOk()
        ->assertJsonPath('compteurs', ['tous' => 3, 'proposition' => 1, 'rdv1' => 1, 'rdv2' => 0, 'rdv3' => 1])
        ->assertJsonPath('data.0.formulaire', 'Proposition')->assertJsonPath('data.0.niveau', 'D1')->assertJsonPath('data.2.formulaire', 'RDV 3')
        ->assertJsonPath('reglages.visible', false);
    $this->getJson(route('formulaires-comite.index', ['recherche' => 'bem']))->assertJsonCount(1, 'data');
    $this->getJson(route('formulaires-comite.index', ['type' => 'rdv9']))->assertUnprocessable();
    $this->putJson(route('formulaires-comite.regler'), [])->assertUnprocessable();

    expect(pagesDuPdf($this->get(route('formulaires-comite.lot', ['format' => 'pdf', 'tous' => 1]))->assertOk()->getContent()))->toBe(10)
        ->and(pagesDuPdf($this->get(route('formulaires-comite.lot', ['format' => 'pdf', 'ids' => [$d1->uuid, $d2->uuid]]))->assertOk()->getContent()))->toBe(6);
    $this->getJson(route('formulaires-comite.lot', 'pdf'))->assertUnprocessable();
    $this->getJson(route('formulaires-comite.lot', ['format' => 'pdf', 'ids' => array_fill(0, FormulaireComite::LOT_MAX + 1, $d1->uuid)]))->assertUnprocessable();
    $this->get(route('formulaires-comite.lot', ['format' => 'pdf', 'tous' => 1, 'partie' => 2]))->assertNotFound();
    $this->get(route('formulaires-comite.vierge', ['rdv3', 'pdf']))->assertOk();
    $this->get('/telechargements/formulaire-comite-vierge/rdv9.pdf')->assertNotFound();
});

it('verifies a printed form from its QR code, without the meeting', function (): void {
    $doctorant = doctorantDuComite($this->annee, NiveauDoctorat::D3, ['est_derogation' => true, 'motif_derogation' => 'Retard']);
    $chemin = fn (FormulaireComite $f) => parse_url($f->adresseVerification(), PHP_URL_PATH);
    $adresse = $chemin(FormulaireComite::de($doctorant));

    $this->get($adresse)->assertOk()->assertSee($doctorant->nomComplet())->assertSee('Rapport du comité de thèse')
        ->assertDontSee('RDV')->assertDontSee('prolongation')->assertDontSee($doctorant->user->email);
    $doctorant->inscriptions()->sole()->update(['statut' => StatutInscription::Annulee]);
    $this->get($adresse)->assertSee('plus valable')->assertDontSee($doctorant->nomComplet());

    $this->get($chemin(FormulaireComite::vierge(TypeFormulaireComite::Proposition)))->assertOk()->assertSee('vierge');
    $this->get(str_replace('-rdv3-', '-rdv1-', $adresse))->assertNotFound();
});

it('gives the same forms in Word', function (): void {
    Reglage::definir('comite_suivi.visible', '1');
    $d1 = doctorantDuComite($this->annee, NiveauDoctorat::D1, [], ['sujet_these' => 'Étude des plantes']);
    $d3 = doctorantDuComite($this->annee, NiveauDoctorat::D3, [], ['directeur_these' => 'Docteur RABE Paul']);

    $proposition = $this->actingAs($d1->user)->get(route('formulaires-comite.un', [$d1, 'docx']))->assertOk()->assertDownload()->streamedContent();
    expect(texteWord($proposition))->toContain('Composition du Comité de Suivi de Thèse', $d1->nomComplet(), 'ÉTUDE DES PLANTES')->not->toContain('RAPPORT DU COMITÉ');
    $rapport = $this->actingAs($d3->user)->get(route('formulaires-comite.un', [$d3, 'docx']))->assertOk()->streamedContent();
    expect(texteWord($rapport))->toContain('RAPPORT DU COMITÉ DE THÈSE', '☒ RDV 2', '☐ RDV 1', 'Docteur RABE Paul', ...FormulaireComite::CRITERES);
    $this->actingAs($d3->user)->get(route('formulaires-comite.un', [$d1, 'docx']))->assertForbidden();

    $lot = $this->actingAs($this->admin)->get(route('formulaires-comite.lot', ['format' => 'docx', 'tous' => 1]))->assertOk()->streamedContent();
    expect(substr_count(texteWord($lot, brut: true), '<w:sectPr>'))->toBe(6);
    $this->actingAs($this->admin)->get(route('formulaires-comite.vierge', ['rdv3', 'docx']))->assertOk()->assertDownload('rapport-du-comite-de-these-rdv3-vierge.docx');
});
