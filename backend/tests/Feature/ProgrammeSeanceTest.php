<?php

use App\Enums\NiveauDoctorat;
use App\Enums\RoleIntervenant;
use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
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
use App\Notifications\ConvocationIntervenant;
use App\Notifications\ConvocationPassage;
use App\Notifications\ProgrammeSeanceEnvoye;
use App\Support\CodeQr;
use App\Support\ListeDoctorants;
use App\Support\ProgrammeSeance;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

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
        ->toContain('LES LÉMURIENS & LA FORÊT SÈCHE')->toContain('Pr RAKOTO Jean')->toContain('Modération')
        ->not->toContain('Pr ZAFY Hery')->not->toContain('Jury');
});

it('follows the academic year in progress for the sessions to come, never for the past ones', function (): void {
    $ancienne = AnneeUniversitaire::courante();
    $this->seance->update(['annee_universitaire_id' => $ancienne->id]);
    $passee = Seance::factory()->create(['date' => '2026-11-20', 'annee_universitaire_id' => $ancienne->id]);
    programmer($this->seance, 'Rabe', '08:00', '08:30');
    $nouvelle = AnneeUniversitaire::factory()->rentree(2027)->create();

    $this->actingAs($this->admin)->putJson(route('annees.update', $nouvelle), [
        'libelle' => $nouvelle->libelle, 'debut' => $nouvelle->debut->toDateString(), 'fin' => $nouvelle->fin->toDateString(), 'est_courante' => true,
    ])->assertOk();

    expect($this->seance->fresh()->annee_universitaire_id)->toBe($nouvelle->id)
        ->and($passee->fresh()->annee_universitaire_id)->toBe($ancienne->id)
        ->and(ProgrammeSeance::complet($this->seance->fresh())->html())->toContain('2027-2028')->not->toContain('2026-2027');
});

it('keeps the last known level of a student not registered again yet, ignoring a cancelled registration', function (): void {
    $passage = programmer($this->seance, 'Rabe', '08:00', '08:30');
    $annulee = AnneeUniversitaire::factory()->rentree(2027)->create();
    Inscription::factory()->for($passage->doctorant)->for($annulee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D3)->create(['statut' => StatutInscription::Annulee]);
    AnneeUniversitaire::factory()->rentree(2028)->create()->definirCommeCourante();

    expect(ProgrammeSeance::complet($this->seance->fresh())->lignes()->first()['niveau'])->toBe('D2')
        ->and(ListeDoctorants::deSeance($this->seance->fresh())->lignes()->first()['niveau'])->toBe('D2');
});

it('shows only the moderators, never the jury, outside a defence', function (): void {
    $premier = programmer($this->seance, 'Rabe', '08:00', '08:30');
    $second = programmer($this->seance, 'Soa', '08:30', '09:00');
    foreach ([$premier, $second] as $passage) {
        intervenir($passage, 'RAKOTO Jean', RoleIntervenant::Moderateur);
    }
    intervenir($premier, 'ZAFY Hery', RoleIntervenant::Jury);

    $html = ProgrammeSeance::pour($this->seance, $this->admin)->html();

    expect($html)->toContain('Modération')->toContain('Pr RAKOTO Jean')->not->toContain('Jury')->not->toContain('ZAFY');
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
        ->and($programme->lignes()->pluck('sujet')->all())->toBe(['SUJET SAISI', 'AUTRE SUJET', '', 'SUJET DE THÈSE DE ZAFY'])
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

it('prints nothing about a draft and marks a cancelled session as cancelled', function (): void {
    programmer($this->seance, 'Rabe', '08:00', '08:30');
    expect(ProgrammeSeance::pour($this->seance, $this->admin)->mention())->toBeNull();

    $this->seance->update(['statut' => StatutSeance::Brouillon]);
    expect(ProgrammeSeance::pour($this->seance, $this->admin)->mention())->toBeNull()
        ->and(ProgrammeSeance::pour($this->seance, $this->admin)->html())->not->toContain('provisoire');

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

it('prints a QR code that leads anyone to a page confirming the programme, with initials only', function (): void {
    intervenir($passage = programmer($this->seance, 'Rabe', '08:00', '08:30'), 'RAKOTO Jean', RoleIntervenant::Moderateur, ['email' => 'rakoto@exemple.mg']);
    $modifiee = $this->seance->fresh()->updated_at;

    $programme = ProgrammeSeance::pour($this->seance, $this->admin);
    $adresse = $programme->adresseVerification();
    expect($programme->html())->toContain('src="'.CodeQr::image($adresse).'"')
        ->and(feuilleExcel(file_get_contents($programme->excel())))->toContain($adresse)
        ->and($this->seance->fresh()->updated_at->equalTo($modifiee))->toBeTrue()
        ->and(ProgrammeSeance::pour($this->seance->fresh(), $this->admin)->adresseVerification())->toBe($adresse);

    $this->get($adresse)->assertOk()
        ->assertSee('Programme authentique et à jour')->assertSee('Séminaire doctoral de décembre')->assertSee('Amphi A')
        ->assertSee('08:00 à 08:30')->assertSee('R. A.')->assertSee('EAD 1')
        ->assertDontSee('RABE')->assertDontSee('Aina')->assertDontSee('RAKOTO')->assertDontSee($passage->doctorant->matricule);
});

it('warns that a printed programme is out of date once anything announced changes', function (Closure $changer): void {
    $passage = programmer($this->seance, 'Rabe', '08:00', '08:30', passage: ['sujet' => 'Premier sujet']);
    $adresse = ProgrammeSeance::pour($this->seance, $this->admin)->adresseVerification();

    $changer($this->seance->fresh(), $passage);

    $this->get($adresse)->assertOk()->assertSee('Programme modifié')->assertDontSee('authentique et à jour');
    $this->get(ProgrammeSeance::pour($this->seance->fresh(), $this->admin)->adresseVerification())->assertSee('Programme authentique et à jour');
})->with([
    'le lieu' => [fn (Seance $seance) => $seance->update(['lieu' => 'Amphi B'])],
    'un horaire' => [fn (Seance $seance, Passage $passage) => $passage->update(['fin' => '2026-12-10 08:45'])],
    'un sujet' => [fn (Seance $seance, Passage $passage) => $passage->update(['sujet' => 'Autre sujet'])],
    'le jury' => [fn (Seance $seance, Passage $passage) => intervenir($passage, 'ZAFY Hery', RoleIntervenant::Jury)],
    'un passage de plus' => [fn (Seance $seance) => programmer($seance, 'Soa', '09:00', '09:30')],
]);

it('says when the checked session is cancelled or unknown, treats a draft like any programme, and distrusts a forged link', function (): void {
    programmer($this->seance, 'Rabe', '08:00', '08:30');
    $adresse = ProgrammeSeance::pour($this->seance, $this->admin)->adresseVerification();
    $sansEmpreinte = strtok($adresse, '?');

    $this->get($sansEmpreinte)->assertOk()->assertSee('Programme modifié');
    $this->get($sansEmpreinte.'?v=000000000000')->assertSee('Programme modifié');
    $this->get($sansEmpreinte.'?v[]=1')->assertOk()->assertSee('Programme modifié');
    $this->get(route('programmes.verifier', 'inconnu'))->assertNotFound()->assertSee('Aucun programme ne correspond à ce code');
    $this->get(route('programmes.verifier', $this->seance->id))->assertNotFound();

    $this->seance->update(['statut' => StatutSeance::Brouillon]);
    $this->get($adresse)->assertSee('Programme authentique et à jour')->assertDontSee('provisoire');
    $this->seance->update(['statut' => StatutSeance::Annulee]);
    $this->get($adresse)->assertSee('Séance annulée');
});

it('keeps the verification code out of the API', function (): void {
    programmer($this->seance, 'Rabe', '08:00', '08:30');
    $code = $this->seance->codeVerification();

    expect($this->actingAs($this->admin)->getJson(route('seances.show', $this->seance))->assertOk()->getContent())->not->toContain($code);
});

it('lays the Excel programme out as a readable sheet: centred titles, nothing frozen, rows tall enough', function (): void {
    programmer($this->seance, 'Rabe', '08:00', '08:30', passage: ['sujet' => str_repeat('Les lémuriens de la forêt sèche. ', 8)]);

    $feuille = feuilleExcel(file_get_contents(ProgrammeSeance::pour($this->seance, $this->admin)->excel()));
    preg_match('/<row r="(\d+)" ht="(\d+)"[^>]*><c r="A\1" s="\d+"><v>1</', $feuille, $ligne);

    expect($feuille)->toContain('<mergeCell ref="A1:H1"/>')->toContain('horizontalCentered="1"')->not->toContain('state="frozen"')
        ->and((int) $ligne[2])->toBeGreaterThan(80);
});

/**
 * @return array<int, string>
 */
function titresDeTheses(): array
{
    return [
        'Les pratiques de survie de la population Malagasy face à l\'inflation progressive du secteur informel : cas de la ville de Mahajanga',
        'Diversification des potentialités des ressources halieutiques, cas de gisements de Saccostrea cucullata (Born, 1778) : biomasse exploitable et salubrité dans la région Boeny (Nord-Ouest de Madagascar)',
        'Influence de la culture organisationnelle sur la performance des services publics locaux : étude des collectivités territoriales de la Région Analamanga (Madagascar)',
    ];
}

it('fits fifteen people on one page, even with long thesis titles', function (TypeSeance $type): void {
    $this->seance->update(['type' => $type]);
    foreach (range(0, 14) as $i) {
        $debut = now()->setTime(8, 0)->addMinutes(20 * $i);
        $passage = programmer($this->seance, 'RANDRIANARIVELO', $debut->format('H:i'), $debut->addMinutes(20)->format('H:i'), passage: ['sujet' => titresDeTheses()[$i % 3]]);
        intervenir($passage, 'ANDRIANASOLONANTENAINA Jacky '.$i, RoleIntervenant::Moderateur, ['titre' => 'Professeur Titulaire']);
    }

    $pdf = ProgrammeSeance::pour($this->seance->fresh(), $this->admin)->pdf();

    expect(preg_match_all('#/Type\s*/Page\b(?!s)#', $pdf))->toBe(1);
})->with([TypeSeance::PresentationProjet, TypeSeance::Seminaire]);

it('keeps the roomiest layout for a short programme and goes on to other pages for a very long one', function (): void {
    programmer($this->seance, 'Rabe', '08:00', '08:30');
    $court = ProgrammeSeance::pour($this->seance->fresh(), $this->admin);
    expect($court->html())->toContain('<body class="aere">');

    foreach (range(1, 45) as $i) {
        $debut = now()->setTime(8, 30)->addMinutes(10 * $i);
        programmer($this->seance, 'Soa', $debut->format('H:i'), $debut->addMinutes(10)->format('H:i'), passage: ['sujet' => titresDeTheses()[1]]);
    }
    expect(preg_match_all('#/Type\s*/Page\b(?!s)#', ProgrammeSeance::pour($this->seance->fresh(), $this->admin)->pdf()))->toBeGreaterThan(1);
});

/** Quatre modérateurs aux noms longs, les mêmes pour chaque moitié des passages. */
function programmeCharge(Seance $seance, int $nombre): ProgrammeSeance
{
    $equipes = collect([0, 1])->map(fn (int $moitie) => collect([
        'Professeur Titulaire' => 'ASSOUMACOU Elia Béatrice', 'Professeur titulaire' => 'RAJAONARISON Jean François', 'Professeur' => 'TSIMANGATAKA Andriamampiandra Tsimiovalaza', 'Docteur HDR' => 'RAKOTOARIVELO Jean Baptiste',
    ])->map(fn (string $nom, string $titre) => MembreEquipe::factory()->create(['nom' => $nom.' '.$moitie, 'titre' => $titre])->id)->values());

    foreach (range(0, $nombre - 1) as $i) {
        $debut = now()->setTime(8, 0)->addMinutes(10 * $i);
        $passage = programmer($seance, 'RANDRIANARIVELO', $debut->format('H:i'), $debut->addMinutes(10)->format('H:i'), passage: ['sujet' => titresDeTheses()[$i % 3]]);
        $passage->intervenants()->attach($equipes[$i < $nombre / 2 ? 0 : 1], ['role' => RoleIntervenant::Moderateur->value]);
    }

    return ProgrammeSeance::pour($seance->fresh(), test()->admin);
}

it('lists the moderators one per line with a dash and a short grade, in the PDF and in Excel', function (): void {
    $programme = programmeCharge($this->seance, 2);
    $excel = feuilleExcel(file_get_contents($programme->excel()));

    expect($programme->html())
        ->toContain('>- Pr Tit. ASSOUMACOU Elia Béatrice 0</div>')->toContain('>- Pr Tit. RAJAONARISON Jean François 0</div>')
        ->toContain('>- Pr TSIMANGATAKA Andriamampiandra Tsimiovalaza 0</div>')->toContain('>- Dr HDR RAKOTOARIVELO Jean Baptiste 0</div>')
        ->and($excel)->toContain("- Pr Tit. ASSOUMACOU Elia Béatrice 0\n- ");
});

it('writes a single moderator without any dash', function (): void {
    intervenir(programmer($this->seance, 'Rabe', '08:00', '08:30'), 'RAKOTO Jean', RoleIntervenant::Moderateur);

    expect(ProgrammeSeance::pour($this->seance, $this->admin)->html())->toContain('>Pr RAKOTO Jean</div>')->not->toContain('- Pr RAKOTO Jean');
});

it('says that the time of a passage includes the questions and answers', function (): void {
    programmer($this->seance, 'Rabe', '08:00', '08:30');

    expect(ProgrammeSeance::pour($this->seance, $this->admin)->informations()['Passages'])->toBe('1 doctorant, 30 minutes par passage, questions et réponses incluses');
});

it('splits the time of a passage between the presentation and the questions once the school gives it', function (): void {
    $passage = programmer($this->seance, 'Rabe', '08:00', '08:30');
    $valeurs = ['type' => 'seminaire', 'titre' => $this->seance->titre, 'date' => '2026-12-10', 'heure_debut' => '08:00', 'duree_passage' => 30];

    foreach ([0, 30, 45, 'dix'] as $refuse) {
        $this->actingAs($this->admin)->putJson(route('seances.update', $this->seance), [...$valeurs, 'duree_questions' => $refuse])->assertJsonValidationErrors('duree_questions');
    }
    $this->putJson(route('seances.update', $this->seance), [...$valeurs, 'duree_questions' => 10])->assertOk()->assertJsonPath('data.duree_questions', 10);

    $partage = '20 min de présentation et 10 min de questions et réponses';
    expect(ProgrammeSeance::pour($this->seance->fresh(), $this->admin)->informations()['Passages'])->toBe('1 doctorant, 30 minutes par passage : '.$partage)
        ->and((string) (new ConvocationPassage($passage->fresh()))->toMail($passage->doctorant->user)->render())->toContain($partage);

    $passage->update(['fin' => '2026-12-10 08:45']);
    expect((string) (new ConvocationPassage($passage->fresh()))->toMail($passage->doctorant->user)->render())->not->toContain($partage);
});

it('puts fewer people on a sheet rather than losing the QR code when the lists are very long', function (): void {
    $programme = programmeCharge($this->seance, 12);
    $this->seance->passages->each(function (Passage $passage): void {
        foreach (range(1, 6) as $i) {
            intervenir($passage, 'RABE Hery '.$i, RoleIntervenant::Moderateur);
        }
    });
    $programme = ProgrammeSeance::pour($this->seance->fresh(), $this->admin);

    expect(preg_match_all('#/Type\s*/Page\b(?!s)#', $programme->pdf()))->toBe(3)
        ->and(substr_count($programme->html('serre', 5), 'alt="QR code"'))->toBe(4);
});

it('prints the QR code at the top right as well as next to the signature', function (): void {
    programmer($this->seance, 'Rabe', '08:00', '08:30');

    expect(substr_count(ProgrammeSeance::pour($this->seance, $this->admin)->html(), 'alt="QR code"'))->toBe(2);
});

it('puts ten people on each sheet, even with four moderators and long titles', function (int $nombre, int $feuilles): void {
    $programme = programmeCharge($this->seance, $nombre);

    expect(preg_match_all('#/Type\s*/Page\b(?!s)#', $programme->pdf()))->toBe($feuilles)
        ->and(substr_count($programme->html('serre', 10), '<thead>'))->toBe($feuilles)
        /* Un QR code en haut de chaque feuille, et celui de la signature */
        ->and(substr_count($programme->html('serre', 10), 'alt="QR code"'))->toBe($feuilles + 1);
})->with([[25, 3], [44, 5]]);

it('attaches to each convocation the programme of that student, and the complete programme as a second file', function (): void {
    programmer($this->seance, 'Zafy', '08:00', '08:30', EquipeAccueil::factory()->create(['sigle' => 'EAD 7']));
    $passage = programmer($this->seance, 'Rabe', '08:30', '09:00', passage: ['sujet' => 'Lémuriens']);
    intervenir($passage, 'RAKOTO Jean', RoleIntervenant::Moderateur);

    $courriel = (new ConvocationPassage($passage->fresh()))->toMail($passage->doctorant->user);
    $programme = ProgrammeSeance::individuel($passage->fresh());

    expect($courriel->rawAttachments)->toHaveCount(2)
        ->and($courriel->rawAttachments[0]['name'])->toBe('programme-rabe-aina-2026-12-10.pdf')
        ->and($courriel->rawAttachments[0]['data'])->toStartWith('%PDF')
        ->and($courriel->rawAttachments[1]['name'])->toBe('programme-complet-seminaire-doctoral-de-decembre-2026-12-10.pdf')
        ->and($courriel->rawAttachments[1]['data'])->toBe(ProgrammeSeance::complet($this->seance->fresh())->pdfEnMemoire())
        ->and((string) $courriel->render())->toContain('Votre programme personnel et le programme complet de la séance sont joints')
        ->and($programme->passages)->toHaveCount(1)
        ->and($programme->lignes()->first()['numero'])->toBe(2)
        ->and($programme->informations())->toMatchArray(['Horaire' => '08:30 à 09:00'])->not->toHaveKey('Passages')
        ->and($programme->html())->toContain('PROGRAMME INDIVIDUEL')->toContain('RABE Aina')->toContain('LÉMURIENS')->toContain('RAKOTO Jean')
        ->not->toContain('ZAFY')->not->toContain('EAD 7')->not->toContain('Extrait');
});

it('gives a candidate their own programme too, without the name of any other candidate, and the complete programme apart', function (): void {
    $selection = Seance::factory()->create(['type' => TypeSeance::PresentationProjet, 'date' => '2026-12-10', 'heure_debut' => '08:00', 'statut' => StatutSeance::Publiee]);
    programmer($selection, 'Autre', '08:00', '08:30', doctorant: ['statut' => StatutDoctorant::Candidat]);
    $passage = programmer($selection, 'Candide', '08:30', '09:00', doctorant: ['statut' => StatutDoctorant::Candidat]);

    $courriel = (new ConvocationPassage($passage->fresh()))->toMail($passage->doctorant->user);

    expect($courriel->rawAttachments)->toHaveCount(2)
        ->and($courriel->rawAttachments[0]['name'])->toBe('programme-candide-aina-2026-12-10.pdf')
        ->and($courriel->rawAttachments[1]['name'])->toStartWith('programme-complet-')
        ->and(ProgrammeSeance::individuel($passage->fresh())->html())->toContain('CANDIDE Aina')->not->toContain('AUTRE');
});

it('attaches to the e-mail of a moderator the passages they moderate, and the complete programme as a second file', function (): void {
    programmer($this->seance, 'Zafy', '08:00', '08:30');
    $passage = programmer($this->seance, 'Rabe', '08:30', '09:00');
    $membre = intervenir($passage, 'RAKOTO Jean', RoleIntervenant::Moderateur, ['email' => 'rakoto@exemple.mg']);

    $seance = $this->seance->fresh()->load(['passages.doctorant.inscriptionCourante', 'passages.intervenants']);
    $siens = $seance->passages->filter(fn (Passage $p) => $p->intervenants->contains('id', $membre->id))->values();
    $courriel = (new ConvocationIntervenant($seance, $membre, $siens))->toMail(new AnonymousNotifiable);

    expect($courriel->rawAttachments)->toHaveCount(2)
        ->and($courriel->rawAttachments[0]['name'])->toBe('programme-rakoto-jean-2026-12-10.pdf')
        ->and($courriel->rawAttachments[0]['data'])->toStartWith('%PDF')
        ->and($courriel->rawAttachments[1]['name'])->toBe('programme-complet-seminaire-doctoral-de-decembre-2026-12-10.pdf')
        ->and((string) $courriel->render())->toContain('le programme complet de la séance')
        ->and(ProgrammeSeance::deIntervenant($seance, $membre)->html())->toContain('RABE Aina')->toContain('Extrait : passages où vous intervenez.')->not->toContain('ZAFY');
});

it('checks a personal programme on its own passage only', function (): void {
    $autre = programmer($this->seance, 'Zafy', '08:00', '08:30', EquipeAccueil::factory()->create(['sigle' => 'EAD 7']));
    $passage = programmer($this->seance, 'Rabe', '08:30', '09:00');
    $adresse = ProgrammeSeance::individuel($passage->fresh())->adresseVerification();

    $this->get($adresse)->assertOk()->assertSee('Programme authentique et à jour')->assertSee('08:30 à 09:00')->assertDontSee('08:00 à 08:30')->assertDontSee('EAD 7');

    /* Le passage d'un autre change : cette fiche reste juste */
    $autre->update(['sujet' => 'Autre sujet']);
    $this->get($adresse)->assertSee('Programme authentique et à jour');

    /* L'empreinte ne vaut que pour ce passage */
    $this->get(str_replace('p='.$passage->id, 'p='.$autre->id, $adresse))->assertSee('Programme modifié');
    $this->get($adresse.'x')->assertOk()->assertSee('Programme modifié');
    $this->get($adresse.'&p[]=1')->assertOk()->assertSee('Programme modifié');

    $passage->update(['fin' => '2026-12-10 09:15']);
    $this->get($adresse)->assertSee('Programme modifié');
    $passage->delete();
    $this->get($adresse)->assertOk()->assertSee('Programme modifié')->assertDontSee('EAD 7');
});

it('draws the attached programme once for everybody, and again as soon as it changes', function (): void {
    $passage = programmer($this->seance, 'Rabe', '08:00', '08:30');

    $premier = ProgrammeSeance::complet($this->seance->fresh())->pdfEnMemoire();
    $this->travel(5)->minutes();
    expect(ProgrammeSeance::complet($this->seance->fresh())->pdfEnMemoire())->toBe($premier);

    $passage->update(['sujet' => 'Nouveau sujet']);
    expect(ProgrammeSeance::complet($this->seance->fresh())->pdfEnMemoire())->not->toBe($premier);
});

it('publishes the session before the first convocation leaves', function (): void {
    $this->seance->update(['statut' => StatutSeance::Brouillon]);
    programmer($this->seance, 'Rabe', '08:00', '08:30');
    $statuts = [];
    Event::listen(NotificationSending::class, function (NotificationSending $envoi) use (&$statuts): void {
        $statuts[$envoi->channel] = $this->seance->fresh()->statut;
    });

    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $this->seance))->assertOk();

    expect($statuts)->toBe(['database' => StatutSeance::Publiee, 'mail' => StatutSeance::Publiee]);
});

it('sends the programme to an address typed by the school', function (): void {
    Notification::fake();
    programmer($this->seance, 'Rabe', '08:00', '08:30');

    $this->actingAs($this->admin)->postJson(route('seances.envoyer-programme', $this->seance), ['email' => ' Pr.Rakoto@Exemple.mg '])
        ->assertOk()->assertJsonPath('message', 'Programme envoyé à pr.rakoto@exemple.mg.');

    Notification::assertSentOnDemand(ProgrammeSeanceEnvoye::class, function (ProgrammeSeanceEnvoye $n, array $canaux, AnonymousNotifiable $dest): bool {
        $courriel = $n->toMail($dest);
        $html = (string) $courriel->render();

        return $dest->routes['mail'] === 'pr.rakoto@exemple.mg' && $canaux === ['mail']
            && $courriel->rawAttachments[0]['name'] === 'programme-seminaire-doctoral-de-decembre-2026-12-10.pdf'
            && str_contains($html, 'Amphi A') && str_contains($html, 'Jeudi 10 décembre 2026') && ! str_contains($html, 'Votre passage');
    });
    expect($this->seance->passages()->whereNotNull('convoque_le')->count())->toBe(0);
});

it('sends their own programme, and the complete programme apart, when it leaves from the passage of a student', function (): void {
    Notification::fake();
    programmer($this->seance, 'Soa', '08:00', '08:30');
    $passage = programmer($this->seance, 'Rabe', '08:30', '09:00');

    $this->actingAs($this->admin)->postJson(route('seances.envoyer-programme', $this->seance), ['email' => 'rabe@exemple.mg', 'passage' => $passage->id])->assertOk();

    Notification::assertSentOnDemand(ProgrammeSeanceEnvoye::class, function (ProgrammeSeanceEnvoye $n, array $canaux, AnonymousNotifiable $dest): bool {
        $courriel = $n->toMail($dest);
        $html = (string) $courriel->render();

        return count($courriel->rawAttachments) === 2 && $courriel->rawAttachments[0]['name'] === 'programme-rabe-aina-2026-12-10.pdf'
            && $courriel->rawAttachments[1]['name'] === 'programme-complet-seminaire-doctoral-de-decembre-2026-12-10.pdf' && ! str_contains($html, 'SOA')
            && str_contains($html, 'RABE Aina') && str_contains($html, 'Votre passage') && str_contains($html, '08:30 à 09:00');
    });
});

it('refuses a wrong address, a passage of another session, an empty or a cancelled session', function (): void {
    Notification::fake();
    $adresse = route('seances.envoyer-programme', $this->seance);
    $this->actingAs($this->admin)->postJson($adresse, ['email' => 'rabe@exemple.mg'])->assertUnprocessable()->assertJsonPath('message', 'Aucun passage au programme.');

    programmer($this->seance, 'Rabe', '08:00', '08:30');
    $ailleurs = programmer(Seance::factory()->create(), 'Soa', '08:00', '08:30');
    foreach (['', 'rabe', ['a@exemple.mg'], 'a@exemple.mg, b@exemple.mg'] as $email) {
        $this->postJson($adresse, ['email' => $email])->assertJsonValidationErrors('email');
    }
    $this->postJson($adresse, ['email' => 'rabe@exemple.mg', 'passage' => $ailleurs->id])->assertJsonValidationErrors('passage');

    $this->seance->update(['statut' => StatutSeance::Annulee]);
    $this->postJson($adresse, ['email' => 'rabe@exemple.mg'])->assertStatus(409);
    Notification::assertNothingSent();
});

it('lets nobody but the school send the programme', function (): void {
    Notification::fake();
    $passage = programmer($this->seance, 'Rabe', '08:00', '08:30');
    $adresse = route('seances.envoyer-programme', $this->seance);

    $this->postJson($adresse, ['email' => 'rabe@exemple.mg'])->assertUnauthorized();
    $this->actingAs($passage->doctorant->user)->postJson($adresse, ['email' => 'rabe@exemple.mg'])->assertForbidden();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->postJson($adresse, ['email' => 'rabe@exemple.mg'])->assertForbidden();
    Notification::assertNothingSent();
});

it('gives the address of a student to the school only', function (): void {
    $passage = programmer($this->seance, 'Rabe', '08:00', '08:30');

    $this->actingAs($this->admin)->getJson(route('seances.show', $this->seance))->assertJsonPath('data.passages.0.doctorant.email', $passage->doctorant->user->email);
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->getJson(route('seances.show', $this->seance))->assertOk()->assertJsonPath('data.passages.0.doctorant.email', null);
});

it('always lists the moderators in their column, on every line, even when they are the same for every passage', function (): void {
    $moderateur = intervenir(programmer($this->seance, 'Rabe', '08:00', '08:30'), 'RAKOTO Jean', RoleIntervenant::Moderateur);
    programmer($this->seance, 'Soa', '08:30', '09:00')->intervenants()->attach($moderateur, ['role' => RoleIntervenant::Moderateur->value]);

    $html = ProgrammeSeance::pour($this->seance->fresh(), $this->admin)->html();

    expect($html)->toContain('<th class="comite">Modération</th>')->not->toContain('class="commun"')
        ->and(substr_count($html, '>Pr RAKOTO Jean</div>'))->toBe(2);
});

it('names the level under the title when every student of the programme is at the same level', function (): void {
    programmer($this->seance, 'Rabe', '08:00', '08:30');
    programmer($this->seance, 'Soa', '08:30', '09:00');

    expect(ProgrammeSeance::complet($this->seance->fresh())->html())->toContain('Doctorants en deuxième année (D2)');
    $excel = $this->actingAs($this->admin)->get(route('seances.programme', [$this->seance, 'xlsx']))->assertOk();
    expect(feuilleExcel($excel->streamedContent()))->toContain('Doctorants en deuxième année (D2)');

    $autre = programmer($this->seance, 'Vola', '09:00', '09:30');
    $autre->doctorant->inscriptions()->first()->update(['niveau' => NiveauDoctorat::D1]);

    expect(ProgrammeSeance::complet($this->seance->fresh())->html())->not->toContain('Doctorants en');
});
