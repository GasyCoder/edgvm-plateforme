<?php

use App\Enums\NiveauDoctorat;
use App\Enums\RoleIntervenant;
use App\Enums\StatutDoctorant;
use App\Enums\StatutSeance;
use App\Enums\TypeSeance;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Support\ProgrammeSeance;

beforeEach(function (): void {
    $this->travelTo('2026-12-01 09:00');
    anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1', 'nom' => 'Biodiversité']);
    $this->admin = superAdmin();
    $this->seance = Seance::factory()->create([
        'type' => 'seminaire', 'titre' => 'Séminaire doctoral de décembre', 'lieu' => 'Amphi A',
        'date' => '2026-12-10', 'heure_debut' => '08:00', 'duree_passage' => 30, 'statut' => StatutSeance::Publiee,
    ]);
});

function programmer(Seance $seance, string $nom, string $debut, string $fin, ?EquipeAccueil $equipe = null, array $doctorant = [], array $passage = []): Passage
{
    $personne = Doctorant::factory()->dansEquipe($equipe ?? test()->equipe)->create(['nom' => $nom, 'prenoms' => 'Aina', ...$doctorant]);
    Inscription::factory()->for($personne)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create();

    return Passage::factory()->for($seance)->for($personne)->entre('2026-12-10 '.$debut, '2026-12-10 '.$fin)->create($passage);
}

function intervenir(Passage $passage, string $nom, RoleIntervenant $role, array $valeurs = []): MembreEquipe
{
    $membre = MembreEquipe::factory()->create(['nom' => $nom, 'titre' => 'Pr', ...$valeurs]);
    $passage->intervenants()->attach($membre, ['role' => $role->value]);

    return $membre;
}

/** Texte de la première feuille d'un classeur téléchargé, lignes indexées par numéro. */
function feuilleExcel(string $contenu): string
{
    $chemin = tempnam(sys_get_temp_dir(), 'test');
    file_put_contents($chemin, $contenu);
    $archive = new ZipArchive;
    expect($archive->open($chemin))->toBeTrue();
    $feuille = (string) $archive->getFromName('xl/worksheets/sheet1.xml');
    $archive->close();
    unlink($chemin);

    return html_entity_decode($feuille, ENT_QUOTES | ENT_XML1);
}

it('gives the school the programme of a session as a PDF and as an Excel file', function (): void {
    $passage = programmer($this->seance, 'Rabe', '08:00', '08:30', passage: ['sujet' => 'Les lémuriens & la forêt sèche']);
    intervenir($passage, 'RAKOTO Jean', RoleIntervenant::Moderateur);
    intervenir($passage, 'ZAFY Hery', RoleIntervenant::Jury);

    $pdf = $this->actingAs($this->admin)->get(route('seances.programme', [$this->seance, 'pdf']))->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($pdf->headers->get('Content-Disposition'))->toContain('programme-seminaire-doctoral-de-decembre-2026-12-10.pdf')
        ->and($pdf->getContent())->toStartWith('%PDF');

    $excel = $this->get(route('seances.programme', [$this->seance, 'xlsx']))->assertOk();
    expect($excel->headers->get('Content-Disposition'))->toContain('programme-seminaire-doctoral-de-decembre-2026-12-10.xlsx');
    expect(feuilleExcel($excel->streamedContent()))
        ->toContain('Séminaire doctoral de décembre')->toContain('Jeudi 10 décembre 2026')->toContain('Amphi A')
        ->toContain('08:00')->toContain('08:30')->toContain('RABE Aina')->toContain('EAD 1')
        ->toContain('Les lémuriens & la forêt sèche')->toContain('Pr RAKOTO Jean')->toContain('Pr ZAFY Hery');
});

it('lists the passages in order, with their breaks, and the thesis subject when none was typed', function (): void {
    programmer($this->seance, 'Zafy', '10:00', '10:30', doctorant: ['sujet_these' => 'Sujet de thèse de Zafy']);
    programmer($this->seance, 'Rabe', '08:00', '08:30', passage: ['sujet' => 'Sujet saisi']);
    programmer($this->seance, 'Soa', '08:35', '09:05', passage: ['sujet' => 'Autre sujet']);

    $programme = ProgrammeSeance::pour($this->seance, $this->admin);

    expect($programme->lignes()->pluck('pause')->all())->toBe([false, false, true, false])
        ->and($programme->lignes()->pluck('debut')->all())->toBe(['08:00', '08:35', '09:05', '10:00'])
        ->and($programme->lignes()[2]['fin'])->toBe('10:00')
        ->and($programme->lignes()[3]['numero'])->toBe(3)
        ->and($programme->lignes()[3]['sujet'])->toBe('Sujet de thèse de Zafy')
        ->and($programme->horaire())->toBe('08:00 à 10:30');
});

it('never prints registration numbers, payments nor contact details', function (): void {
    $passage = programmer($this->seance, 'Rabe', '08:00', '08:30');
    intervenir($passage, 'RAKOTO Jean', RoleIntervenant::Moderateur, ['email' => 'rakoto@exemple.mg', 'telephone' => '+261340000001']);

    $html = ProgrammeSeance::pour($this->seance, $this->admin)->html();
    $excel = feuilleExcel($this->actingAs($this->admin)->get(route('seances.programme', [$this->seance, 'xlsx']))->streamedContent());

    foreach ([$html, $excel] as $contenu) {
        expect($contenu)->toContain('RABE Aina')
            ->not->toContain($passage->doctorant->matricule)
            ->not->toContain('rakoto@exemple.mg')
            ->not->toContain($passage->doctorant->user->email);
    }
});

it('says candidate for a project presentation and names every jury role for a defence', function (): void {
    $selection = Seance::factory()->create(['type' => TypeSeance::PresentationProjet, 'date' => '2026-12-10', 'heure_debut' => '08:00', 'statut' => StatutSeance::Publiee]);
    programmer($selection, 'Candide', '08:00', '08:30', doctorant: ['statut' => StatutDoctorant::Candidat]);
    expect(ProgrammeSeance::pour($selection, $this->admin)->html())->toContain('>Candidat<')->not->toContain('>Niveau<');

    $soutenance = Seance::factory()->create(['type' => TypeSeance::Soutenance, 'date' => '2026-12-10', 'heure_debut' => '08:00', 'statut' => StatutSeance::Publiee]);
    intervenir(programmer($soutenance, 'Docteur', '08:00', '08:30'), 'RAKOTO Jean', RoleIntervenant::President);
    expect(ProgrammeSeance::pour($soutenance, $this->admin)->html())->toContain('Pr RAKOTO Jean (Président du jury)')->not->toContain('Modération');
});

it('marks a draft as provisional and a cancelled session as cancelled', function (): void {
    programmer($this->seance, 'Rabe', '08:00', '08:30');
    expect(ProgrammeSeance::pour($this->seance, $this->admin)->mention())->toBeNull();

    $this->seance->update(['statut' => StatutSeance::Brouillon]);
    expect(ProgrammeSeance::pour($this->seance, $this->admin)->mention())->toBe('Programme provisoire');

    $this->seance->update(['statut' => StatutSeance::Annulee]);
    expect(ProgrammeSeance::pour($this->seance, $this->admin)->mention())->toBe('Séance annulée');
});

it('gives a team member only the passages they may see, and says so', function (): void {
    programmer($this->seance, 'Rabe', '08:00', '08:30');
    programmer($this->seance, 'Zafy', '08:30', '09:00', EquipeAccueil::factory()->create());
    $membre = User::factory()->membreEad($this->equipe)->create();

    $excel = feuilleExcel($this->actingAs($membre)->get(route('seances.programme', [$this->seance, 'xlsx']))->assertOk()->streamedContent());

    expect($excel)->toContain('RABE Aina')->not->toContain('ZAFY')->toContain('Extrait');
    expect(ProgrammeSeance::pour($this->seance, $this->admin)->estExtrait())->toBeFalse();
});

it('refuses students, strangers to the session and guests', function (string $format): void {
    $passage = programmer($this->seance, 'Rabe', '08:00', '08:30');
    $adresse = route('seances.programme', [$this->seance, $format]);

    $this->get($adresse)->assertRedirect();
    $this->actingAs($passage->doctorant->user)->get($adresse)->assertForbidden();
    $this->actingAs(Doctorant::factory()->create()->user)->get($adresse)->assertForbidden();
    $this->actingAs(User::factory()->membreEad(EquipeAccueil::factory()->create())->create())->get($adresse)->assertForbidden();
})->with(['pdf', 'xlsx']);

it('answers 404 for a session without any passage', function (): void {
    $this->actingAs($this->admin)->get(route('seances.programme', [$this->seance, 'pdf']))->assertNotFound();
});
