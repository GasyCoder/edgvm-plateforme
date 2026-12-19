<?php

use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\ProcesVerbal;
use App\Models\Reglage;
use App\Models\User;
use App\Support\DemandeDerogation;

beforeEach(function (): void {
    $this->travelTo('2026-12-19 09:00');
    anneeCourante();
    $this->admin = superAdmin();
});

function enDerogation(array $valeurs = [], array $inscription = []): Doctorant
{
    $doctorant = Doctorant::factory()->create($valeurs);
    Inscription::factory()->for($doctorant)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::D3)
        ->create(['est_derogation' => true, 'motif_derogation' => 'Note interne de la scolarité', ...$inscription]);

    return $doctorant;
}

it('gives each student in derogation their own request, filled with their file, in PDF and in Word', function (): void {
    $moi = enDerogation(['nom' => 'Rakoto', 'prenoms' => 'Jean', 'matricule' => '052-19', 'sujet_these' => 'Étude des plantes', 'directeur_these' => 'Professeur RABE Paul', 'co_directeur' => null]);

    /* Disponible sans réglage à allumer, même si la fiche d'inscription n'est pas proposée */
    Reglage::definir('fiche_inscription.visible', '0');
    $this->actingAs($moi->user)->getJson(route('documents-niveau.index'))->assertOk()
        ->assertJsonPath('data.fiche', null)
        ->assertJsonPath('data.derogation', ['annee' => '2026-2027', 'url' => "/telechargements/doctorants/{$moi->uuid}/demande-derogation.pdf"]);
    $this->actingAs($moi->user)->getJson(route('mon-espace'))->assertJsonPath('data.documents', 1);

    $pdf = $this->actingAs($moi->user)->get(route('demandes-derogation.une', [$moi, 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(preg_match_all('#/Type\s*/Page\b#', $pdf->getContent()))->toBe(1);
    $word = texteWord($this->actingAs($moi->user)->get(route('demandes-derogation.une', [$moi, 'docx']))->assertOk()->assertDownload('demande-derogation-rakoto-jean.docx')->streamedContent());

    foreach ([$word, html_entity_decode(DemandeDerogation::de($moi->fresh())->html(), ENT_QUOTES)] as $texte) {
        expect($texte)
            ->toContain('DEMANDE DE DÉROGATION', 'Madame la Directrice', "l'année universitaire 2026-2027", 'RAKOTO Jean', '052-19', 'ÉTUDE DES PLANTES', 'RABE Paul')
            ->toContain('Motifs de ma demande', 'Durée demandée', '12 mois', 'Demande lue et validée')
            ->not->toContain('Co-directeur', 'Note interne de la scolarité');
    }
});

it('is refused to the other students and to the teams', function (): void {
    $moi = enDerogation();
    $autre = enDerogation();
    $d3 = Doctorant::factory()->create();
    Inscription::factory()->for($d3)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::D3)->create();

    $this->actingAs($moi->user)->get(route('demandes-derogation.une', [$autre, 'pdf']))->assertForbidden();
    $this->actingAs(User::factory()->membreEad()->create())->get(route('demandes-derogation.une', [$moi, 'docx']))->assertForbidden();
    $this->actingAs($moi->user)->get(route('demandes-derogation.vierge', 'docx'))->assertForbidden();

    $this->actingAs($d3->user)->getJson(route('documents-niveau.index'))->assertJsonPath('data.derogation', null);
    $this->actingAs($d3->user)->get(route('demandes-derogation.une', [$d3, 'pdf']))->assertNotFound();
});

it('never reveals a derogation before the result is sent', function (): void {
    $moi = enDerogation();
    $pv = ProcesVerbal::factory()->for($moi)->create(['resultat_notifie_le' => null]);
    $moi->inscriptions()->first()->update(['proces_verbal_id' => $pv->id, 'statut' => 'en_attente']);

    $this->actingAs($moi->user)->getJson(route('documents-niveau.index'))->assertJsonPath('data.derogation', null);
    $this->actingAs($moi->user)->get(route('demandes-derogation.une', [$moi, 'docx']))->assertNotFound();
});

it('gives the school the request of a student and the blank model, not for a closed file', function (): void {
    $moi = enDerogation();

    $this->actingAs($this->admin)->get(route('demandes-derogation.une', [$moi, 'docx']))->assertOk();
    $this->actingAs($this->admin)->get(route('demandes-derogation.vierge', 'pdf'))->assertOk();
    expect(texteWord($this->actingAs($this->admin)->get(route('demandes-derogation.vierge', 'docx'))->assertOk()->streamedContent()))->toContain('Nom et prénom(s)', 'Directeur de thèse');
    $this->actingAs($this->admin)->get('/telechargements/demande-derogation-vierge.xlsx')->assertNotFound();

    $moi->update(['statut' => StatutDoctorant::Abandon]);
    $this->actingAs($this->admin)->get(route('demandes-derogation.une', [$moi, 'pdf']))->assertNotFound();
});

it('stays on one page whatever the length of the subject, with three supervisors', function (int $longueur): void {
    $moi = enDerogation([
        'sujet_these' => mb_substr(str_repeat('Étude des plantes médicinales de Madagascar et ', 12), 0, $longueur), 'adresse' => 'Lot 12 Bis Mahabibo Kely, près du marché, 401 Mahajanga, Madagascar',
        'directeur_these' => 'Professeur Titulaire RASOANANDRASANA Emilienne', 'co_directeur' => 'Professeur RANDRIANARIVELO Jean Paul', 'co_encadrant' => 'Docteur RAKOTONDRAMANANA Hery Lalaina',
    ]);

    expect(preg_match_all('#/Type\s*/Page\b#', DemandeDerogation::de($moi->fresh())->pdf()))->toBe(1);
})->with([40, 180, 300, 500]);
