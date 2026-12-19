<?php

use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Enums\StatutSeance;
use App\Enums\TypeSeance;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Support\ListeDoctorants;

beforeEach(function (): void {
    $this->travelTo('2026-12-15 09:00');
    anneeCourante();
    $this->moi = auNiveau(NiveauDoctorat::D1, ['nom' => 'Moi']);
});

function auNiveau(?NiveauDoctorat $niveau, array $valeurs = []): Doctorant
{
    $doctorant = Doctorant::factory()->create($valeurs);
    if ($niveau) {
        Inscription::factory()->for($doctorant)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau($niveau)->create();
    }

    return $doctorant;
}

function seanceDuNiveau(Doctorant $doctorant, array $valeurs = []): Seance
{
    $seance = Seance::factory()->create(['type' => TypeSeance::EtatAvancement, 'date' => '2026-12-17', 'annee_universitaire_id' => AnneeUniversitaire::courante()->id, 'statut' => StatutSeance::Publiee, ...$valeurs]);
    Passage::factory()->for($seance)->for($doctorant)->entre('2026-12-17 08:00', '2026-12-17 08:10')->create();

    return $seance;
}

it('gives a student the programmes of the sessions of their level, and their own hour', function (): void {
    $camarade = auNiveau(NiveauDoctorat::D1);
    $niveau = seanceDuNiveau($camarade, ['titre' => 'Avancement D1', 'lieu' => 'Salle Kakal', 'date' => '2026-12-16']);
    $mienne = seanceDuNiveau($this->moi, ['titre' => 'La mienne']);
    seanceDuNiveau(auNiveau(NiveauDoctorat::D2), ['titre' => 'Avancement D2']);
    seanceDuNiveau($camarade, ['titre' => 'Brouillon', 'statut' => StatutSeance::Brouillon]);
    seanceDuNiveau($camarade, ['titre' => 'Annulée', 'statut' => StatutSeance::Annulee]);
    seanceDuNiveau($camarade, ['titre' => 'Soutenance', 'type' => TypeSeance::Soutenance]);
    seanceDuNiveau($camarade, ['titre' => 'Candidats', 'type' => TypeSeance::PresentationProjet]);

    $this->actingAs($this->moi->user)->getJson(route('documents-niveau.index'))->assertOk()
        ->assertJsonCount(2, 'data.programmes')
        ->assertJsonPath('data.niveau', 'D1')
        ->assertJsonPath('data.programmes.0.titre', 'Avancement D1')
        ->assertJsonPath('data.programmes.0.lieu', 'Salle Kakal')
        ->assertJsonPath('data.programmes.0.mon_heure', null)
        ->assertJsonPath('data.programmes.0.passee', false)
        ->assertJsonPath('data.programmes.1.titre', 'La mienne')
        ->assertJsonPath('data.programmes.1.mon_heure', '08:00');

    foreach ([$niveau, $mienne] as $seance) {
        expect($this->get(route('seances.programme', [$seance, 'pdf']))->assertOk()->getContent())->toStartWith('%PDF');
        $this->get(route('seances.programme', [$seance, 'xlsx']))->assertForbidden();
    }
});

it('refuses the programme of a session of another level, a draft, a cancelled session and the selection of candidates', function (array $valeurs, NiveauDoctorat $niveau): void {
    $seance = seanceDuNiveau(auNiveau($niveau), $valeurs);

    $this->actingAs($this->moi->user)->get(route('seances.programme', [$seance, 'pdf']))->assertForbidden();
})->with([
    'autre niveau' => [[], NiveauDoctorat::D2],
    'brouillon' => [['statut' => StatutSeance::Brouillon], NiveauDoctorat::D1],
    'annulée' => [['statut' => StatutSeance::Annulee], NiveauDoctorat::D1],
    'candidats' => [['type' => TypeSeance::PresentationProjet], NiveauDoctorat::D1],
    'soutenance' => [['type' => TypeSeance::Soutenance], NiveauDoctorat::D1],
]);

it('lists only the active students of the same level who agreed to appear in the directory', function (): void {
    auNiveau(NiveauDoctorat::D1, ['nom' => 'Camarade', 'est_retardataire' => true]);
    auNiveau(NiveauDoctorat::D1, ['nom' => 'Discret', 'visible_annuaire' => false]);
    auNiveau(NiveauDoctorat::D1, ['nom' => 'Parti', 'statut' => StatutDoctorant::Abandon]);
    auNiveau(NiveauDoctorat::D2, ['nom' => 'Ancien']);
    auNiveau(null, ['nom' => 'Candide', 'statut' => StatutDoctorant::Candidat]);

    $this->actingAs($this->moi->user)->getJson(route('documents-niveau.index'))->assertOk()
        ->assertJsonPath('data.liste.nombre', 2)
        ->assertJsonPath('data.liste.titre', 'Liste des doctorants en première année ('.AnneeUniversitaire::courante()->libelle.')');

    $reponse = $this->get(route('documents-niveau.liste'))->assertOk();
    expect($reponse->getContent())->toStartWith('%PDF')
        ->and($reponse->headers->get('Content-Disposition'))->toContain('liste-des-doctorants-en-premiere-annee')
        ->and($reponse->headers->get('Cache-Control'))->toContain('no-store');

    $noms = Doctorant::query()->duNiveauDe($this->moi)->where('visible_annuaire', true)->orderBy('nom')->pluck('nom')->all();
    expect($noms)->toBe(['Camarade', 'Moi']);
});

it('never says that students are late in the title given to a student', function (): void {
    $html = ListeDoctorants::pour(collect([auNiveau(NiveauDoctorat::D1, ['est_retardataire' => true])]), ListeDoctorants::titreNiveau('D1'))->html();

    expect(mb_strtolower($html))->not->toContain('retardataire');
});

it('gives nothing but their own sessions to a student without any registration', function (): void {
    $sans = auNiveau(null);
    seanceDuNiveau($this->moi);

    $this->actingAs($sans->user)->getJson(route('documents-niveau.index'))->assertOk()
        ->assertJsonPath('data.niveau', null)->assertJsonPath('data.liste', null)->assertJsonCount(0, 'data.programmes');
    $this->get(route('documents-niveau.liste'))->assertNotFound();
});

it('keeps these documents for students', function (): void {
    $this->getJson(route('documents-niveau.index'))->assertUnauthorized();
    $this->get(route('documents-niveau.liste'))->assertRedirect();

    foreach ([superAdmin(), User::factory()->membreEad(EquipeAccueil::factory()->create())->create(), auNiveau(null, ['statut' => StatutDoctorant::Candidat])->user] as $compte) {
        $this->actingAs($compte)->getJson(route('documents-niveau.index'))->assertForbidden();
        $this->actingAs($compte)->get(route('documents-niveau.liste'))->assertForbidden();
    }
});

it('archives a session once its last passage is over, at the hour of Madagascar', function (): void {
    $seance = seanceDuNiveau($this->moi);
    $passee = fn (): bool => $this->actingAs($this->moi->user)->getJson(route('documents-niveau.index'))->assertOk()
        ->assertJsonPath('data.programmes.0.annee', AnneeUniversitaire::courante()->libelle)->json('data.programmes.0.passee');

    /* Passage de 8 h 00 à 8 h 10 à Mahajanga, soit 5 h 10 en temps universel */
    $this->travelTo('2026-12-17 05:05');
    expect($passee())->toBeFalse();
    $this->travelTo('2026-12-17 05:10');
    expect($passee())->toBeTrue();

    $this->get(route('seances.programme', [$seance, 'pdf']))->assertOk();
});

it('keeps in the archives the sessions of the previous years where the student spoke, and only those', function (): void {
    $ancienne = AnneeUniversitaire::factory()->rentree(2025)->create();
    $mienne = seanceDuNiveau($this->moi, ['titre' => 'La mienne, 2025', 'date' => '2025-12-17', 'annee_universitaire_id' => $ancienne->id]);
    $autre = seanceDuNiveau(auNiveau(NiveauDoctorat::D1), ['titre' => 'Une autre, 2025', 'date' => '2025-12-17', 'annee_universitaire_id' => $ancienne->id]);
    $brouillon = seanceDuNiveau($this->moi, ['statut' => StatutSeance::Brouillon, 'annee_universitaire_id' => $ancienne->id]);

    $this->actingAs($this->moi->user)->getJson(route('documents-niveau.index'))->assertOk()
        ->assertJsonCount(1, 'data.programmes')
        ->assertJsonPath('data.programmes.0.titre', 'La mienne, 2025')
        ->assertJsonPath('data.programmes.0.annee', $ancienne->libelle);
    $this->get(route('seances.programme', [$mienne, 'pdf']))->assertOk();
    $this->get(route('seances.programme', [$autre, 'pdf']))->assertForbidden();
    $this->get(route('seances.programme', [$brouillon, 'pdf']))->assertForbidden();
});
