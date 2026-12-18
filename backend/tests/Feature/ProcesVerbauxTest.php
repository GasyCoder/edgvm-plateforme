<?php

use App\Enums\AvisEvaluation;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Enums\StatutSeance;
use App\Enums\TypeSeance;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use App\Models\User;
use App\Support\GenerateurFichesEvaluation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->travelTo('2026-12-15 10:00');
    Storage::fake(ProcesVerbal::DISQUE);
    $this->annee = anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
});

/**
 * Passage d'un doctorant inscrit au niveau donné, dans une séance (séminaire par défaut) du 10/12/2026.
 *
 * @param  array<string, mixed>  $seance
 */
function passagePv(EquipeAccueil $equipe, string $niveau = 'D2', array $seance = [], bool $derogation = false): Passage
{
    $doctorant = Doctorant::factory()->dansEquipe($equipe)->create(['sujet_these' => 'Résistance du riz à la sécheresse', 'directeur_these' => 'Pr RAKOTO Jean']);
    $inscription = Inscription::factory()->for($doctorant)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::from($niveau));
    ($derogation ? $inscription->derogation() : $inscription)->create();
    $seance = Seance::factory()->create(['date' => '2026-12-10', 'annee_universitaire_id' => AnneeUniversitaire::courante()->id, ...$seance]);

    return Passage::factory()->for($seance)->for($doctorant)->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
}

/**
 * @return array<string, mixed>
 */
function saisiePv(array $valeurs = []): array
{
    return [
        'version' => 'these',
        'avis_rapport' => 'valide',
        'remarques_rapport' => 'Rapport conforme.',
        'credits_accordes' => 120,
        'articles_publies' => 2,
        'avis_document' => 'valide_sous_reserve',
        'remarques_ecole' => 'D3, dérogation 06 mois',
        'formations_suivies' => 2,
        'avis_comite' => 'valide_sous_reserve',
        'remarques_generales' => 'Renforcer les tests en laboratoire.',
        'observation_comite' => null,
        'derogation_a_deposer' => true,
        'evalue_le' => '2026-12-10',
        ...$valeurs,
    ];
}

it('prints prefilled evaluation forms for the chosen passages, in one PDF', function (): void {
    $passage = passagePv($this->equipe);
    $autre = Passage::factory()->for($passage->seance)->entre('2026-12-10 08:30', '2026-12-10 09:00')->create();
    $membre = MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RABE Hery']);
    $passage->intervenants()->attach($membre->id, ['role' => 'jury']);

    $this->actingAs($this->admin)->get(route('seances.fiches-evaluation', [$passage->seance, 'passages' => [$passage->id, $autre->id]]))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $html = GenerateurFichesEvaluation::html(collect([$passage->load(['seance', 'doctorant.equipeAccueil', 'intervenants'])]));
    expect($html)->toContain("FICHE D'ÉVALUATION")
        ->toContain(e($passage->doctorant->nomComplet()))
        ->toContain('RÉSISTANCE DU RIZ À LA SÉCHERESSE')
        ->toContain('Pr RAKOTO Jean')
        ->toContain('Pr RABE Hery (Jury)')
        ->toContain('Évaluation du document de thèse')
        ->not->toContain($passage->doctorant->matricule)
        ->toContain('Niveau : <strong>Doctorant en deuxième année (D2)</strong>')
        ->toContain('EAD 1 : <strong>'.e($this->equipe->nom).'</strong>')
        ->not->toContain('Co-directeur')
        ->and(substr_count($html, '<th class="ajourne">Ajourné(e)</th>'))->toBe(3);
});

it('prints the co-director of the thesis under the director', function (): void {
    $passage = passagePv($this->equipe);
    $passage->doctorant->update(['co_directeur' => 'Dr RABE Hery']);
    $doctorant = $passage->doctorant->fresh()->load(['inscriptionCourante', 'equipeAccueil']);

    expect(GenerateurFichesEvaluation::fiche($doctorant)['co_directeur'])->toBe('Dr RABE Hery')
        ->and(GenerateurFichesEvaluation::html(collect([$doctorant])))
        ->toContain('Nom du Directeur de thèse : <strong>Pr RAKOTO Jean</strong>')
        ->toContain('Nom du Co-directeur de thèse : <strong>Dr RABE Hery</strong>');
});

it('prints the director and co-director as written in the team members directory, however the file spells them', function (): void {
    MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'ROUKIA']);
    MembreEquipe::factory()->create(['titre' => 'Dr', 'nom' => 'RASOLONJATOVO Zozime Martial']);
    $passage = passagePv($this->equipe);
    $passage->doctorant->update(['directeur_these' => 'Professeur ROUKIA Djoudi', 'co_directeur' => 'Docteur RASOLONJATOVO Martial Zozime']);
    $doctorant = $passage->doctorant->fresh()->load(['inscriptionCourante', 'equipeAccueil']);

    expect(GenerateurFichesEvaluation::fiche($doctorant))->toMatchArray(['directeur' => 'Pr ROUKIA', 'co_directeur' => 'Dr RASOLONJATOVO Zozime Martial'])
        ->and(GenerateurFichesEvaluation::html(collect([$doctorant])))
        ->toContain('Nom du Directeur de thèse : <strong>Pr ROUKIA</strong>')
        ->toContain('Nom et signature du directeur de thèse : <strong>Pr ROUKIA</strong>')
        ->toContain('Nom du Co-directeur de thèse : <strong>Dr RASOLONJATOVO Zozime Martial</strong>');
});

it('keeps the name written in the file when nobody, or more than one person, matches it in the directory', function (): void {
    MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RANDRIA Jean']);
    MembreEquipe::factory()->create(['titre' => 'Dr', 'nom' => 'RANDRIA Paul']);
    $passage = passagePv($this->equipe);
    $passage->doctorant->update(['directeur_these' => 'Professeur RANDRIA', 'co_directeur' => 'Docteur INCONNU Marc']);

    expect(GenerateurFichesEvaluation::fiche($passage->doctorant->fresh()))->toMatchArray(['directeur' => 'Professeur RANDRIA', 'co_directeur' => 'Docteur INCONNU Marc']);
});

it('prints the level of the year on the form, in words', function (string $niveau, bool $derogation, string $texte): void {
    $passage = passagePv($this->equipe, $niveau, derogation: $derogation);

    expect(GenerateurFichesEvaluation::fiche($passage)['niveau'])->toBe($texte)
        ->and(GenerateurFichesEvaluation::fiche($passage->doctorant->load('inscriptionCourante'))['niveau'])->toBe($texte);
})->with([
    'D1' => ['D1', false, 'Doctorant en première année (D1)'],
    'D2' => ['D2', false, 'Doctorant en deuxième année (D2)'],
    'D3' => ['D3', false, 'Doctorant en troisième année (D3)'],
    'dérogation' => ['D3', true, 'Doctorant en dérogation (au-delà de la troisième année)'],
]);

it('evaluates a student not registered again yet at their last level, then registers them at the next one', function (): void {
    $passage = passagePv($this->equipe, 'D1', ['statut' => 'publiee']);
    $suivante = AnneeUniversitaire::factory()->rentree(2027)->create();
    $suivante->definirCommeCourante();
    $passage->seance->update(['annee_universitaire_id' => $suivante->id]);

    expect(GenerateurFichesEvaluation::fiche($passage->fresh())['niveau'])->toContain('D1');
    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv(['admis' => true, 'derogation_a_deposer' => false]))->assertCreated();

    expect(ProcesVerbal::query()->sole()->niveau)->toBe('D1')
        ->and($passage->doctorant->inscriptions()->where('annee_universitaire_id', $suivante->id)->sole()->niveau)->toBe(NiveauDoctorat::D2);
});

it('leaves the level and the team blank when they are unknown', function (): void {
    $doctorant = Doctorant::factory()->create(['equipe_accueil_id' => null]);

    expect(GenerateurFichesEvaluation::fiche($doctorant->load('inscriptionCourante')))->toMatchArray(['niveau' => null, 'equipe' => null])
        ->and(GenerateurFichesEvaluation::html(collect([$doctorant])))->toContain('Niveau : <strong></strong>')->toContain("Équipe d'accueil : <strong></strong>");
});

it('prints a QR code to the platform at the bottom of each form, on a single page', function (): void {
    config(['app.url' => 'https://plateforme.edgvm.test']);
    $passage = passagePv($this->equipe);
    $passage->doctorant->update(['sujet_these' => str_repeat('Caractérisation biochimique et valorisation multifonctionnelle des tiges ', 3), 'co_directeur' => 'Professeur RASOANANDRASANA Emilienne Hanitra']);
    $doctorants = collect([$passage->doctorant->fresh()->load('inscriptionCourante'), passagePv($this->equipe, 'D1')->doctorant->load('inscriptionCourante')]);

    $html = GenerateurFichesEvaluation::html($doctorants);
    expect(substr_count($html, '<img class="qr" src="data:image/png;base64,'))->toBe(2)
        ->and($html)->toContain('plateforme.edgvm.test');

    preg_match_all('#/Type\s*/Page[^s]#', GenerateurFichesEvaluation::generer($doctorants), $pages);
    expect($pages[0])->toHaveCount(2);
});

it('prints blank evaluation forms for every student of the filtered list, without candidates', function (): void {
    passagePv($this->equipe, 'D1');
    passagePv($this->equipe, 'D2');
    passagePv($this->equipe, 'D2');
    Doctorant::factory()->create(['statut' => StatutDoctorant::Candidat]);
    $pages = fn ($reponse): int => preg_match_all('#/Type\s*/Page[^s]#', $reponse->assertOk()->getContent());

    expect($pages($this->actingAs($this->admin)->get(route('doctorants.fiches-evaluation', ['tous' => 1, 'niveau' => 'D2']))))->toBe(2)
        ->and($pages($this->actingAs($this->admin)->get(route('doctorants.fiches-evaluation', ['tous' => 1]))))->toBe(3);
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->get(route('doctorants.fiches-evaluation', ['tous' => 1]))->assertForbidden();
});

it('prints blank evaluation forms for the students ticked in the list, without candidates', function (): void {
    $d1 = passagePv($this->equipe, 'D1')->doctorant;
    $d2 = passagePv($this->equipe, 'D2')->doctorant;
    $candidat = Doctorant::factory()->create(['statut' => StatutDoctorant::Candidat]);

    $this->actingAs($this->admin)->get(route('doctorants.fiches-evaluation', ['ids' => [$d1->uuid, $d2->uuid, $candidat->uuid]]))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($this->admin)->get(route('doctorants.fiches-evaluation', ['ids' => [$candidat->uuid]]))->assertNotFound();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->get(route('doctorants.fiches-evaluation', ['ids' => [$d1->uuid]]))->assertForbidden();
    $this->actingAs($d1->user)->get(route('doctorants.fiches-evaluation', ['ids' => [$d1->uuid]]))->assertForbidden();

    $d1->load('inscriptionCourante');
    expect(GenerateurFichesEvaluation::fiche($d1))->toMatchArray(['doctorant' => $d1->nomComplet(), 'directeur' => 'Pr RAKOTO Jean', 'comite' => []])
        ->and(GenerateurFichesEvaluation::fiche($d1)['libelles']['tableau_document'])->toBe('Évaluation relative à la formation doctorale 90 crédits');
});

it('chooses the first year version of the progress form for a D1 student, the later version otherwise', function (string $niveau, bool $derogation, string $version, string $titre): void {
    $passage = passagePv($this->equipe, $niveau, derogation: $derogation);

    $this->actingAs($this->admin)->getJson(route('passages.proces-verbal', $passage))
        ->assertOk()->assertJsonPath('data', null)->assertJsonPath('proposition.version', $version)->assertJsonPath('saisie_ouverte', true);
    expect(GenerateurFichesEvaluation::fiche($passage)['libelles']['tableau_rapport'])->toBe($titre);
})->with([
    'D1' => ['D1', false, 'projet_these', "Évaluation du rapport de l'état d'avancement"],
    'D2' => ['D2', false, 'these', 'Évaluation du document de thèse'],
    'dérogation' => ['D3', true, 'these', 'Évaluation du document de thèse'],
]);

it('refuses forms for defenses and cancelled sessions', function (array $seance): void {
    $passage = passagePv($this->equipe, seance: $seance);

    $this->actingAs($this->admin)->get(route('seances.fiches-evaluation', $passage->seance))->assertStatus(422);
    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv())->assertStatus(422);
})->with([
    'soutenance' => [['type' => TypeSeance::Soutenance]],
    'annulée' => [['statut' => StatutSeance::Annulee]],
]);

it('prints the form of a candidate but records no report for him', function (): void {
    $passage = passagePv($this->equipe, seance: ['type' => TypeSeance::PresentationProjet]);

    $this->actingAs($this->admin)->get(route('seances.fiches-evaluation', $passage->seance))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv())->assertStatus(422);
});

it('keeps a form on one page with a long title, a co-director and four moderators, with room to sign', function (string $niveau, bool $derogation): void {
    $passage = passagePv($this->equipe, $niveau, derogation: $derogation);
    $this->equipe->update(['nom' => str_pad('Sciences ', 96, 'de la vie et ')]);
    $passage->doctorant->update(['sujet_these' => str_pad('', 210, 'Gouvernance des financements de la biodiversité '), 'co_directeur' => 'Pr RABE Hery']);
    foreach (['RAKOTOARISOA Jean Michel', 'ANDRIANASOLO Jacky Michel', 'RAZAFINDRAKOTO Marie', 'RASOLOFOMANANA Haja Nirina'] as $ordre => $nom) {
        $passage->intervenants()->attach(MembreEquipe::factory()->create(['titre' => 'Professeur Titulaire', 'nom' => $nom])->id, ['role' => 'moderateur', 'ordre' => $ordre]);
    }
    $sources = collect([$passage->fresh()]);

    expect(preg_match_all('#/Type\s*/Page[^s]#', GenerateurFichesEvaluation::generer($sources)))->toBe(1)
        ->and(GenerateurFichesEvaluation::html($sources))->toContain('fiche-evaluation serree');
})->with(['D1' => ['D1', false], 'D2' => ['D2', false], 'dérogation' => ['D3', true]]);

it('lets only the school print the forms', function (): void {
    $passage = passagePv($this->equipe);

    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->get(route('seances.fiches-evaluation', $passage->seance))->assertForbidden();
    $this->actingAs($passage->doctorant->user)->get(route('seances.fiches-evaluation', $passage->seance))->assertForbidden();
});

it('records the report of a passage, then updates it', function (): void {
    $passage = passagePv($this->equipe, 'D3');

    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv())
        ->assertCreated()
        ->assertJsonPath('data.avis_comite', 'valide_sous_reserve')
        ->assertJsonPath('data.avis_comite_libelle', 'Validé sous réserve')
        ->assertJsonPath('data.credits_accordes', 120)
        ->assertJsonPath('data.niveau', 'D3')
        ->assertJsonPath('data.rappels.0.type', 'corrections')
        ->assertJsonPath('data.rappels.1.type', 'derogation');

    $autreAdmin = superAdmin();
    $this->actingAs($autreAdmin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv(['avis_comite' => 'valide', 'derogation_a_deposer' => false]))
        ->assertOk()->assertJsonPath('message', 'PV mis à jour.')->assertJsonPath('data.rappels', []);

    expect(ProcesVerbal::query()->count())->toBe(1)
        ->and($passage->procesVerbal()->first()->saisi_par)->toBe($autreAdmin->id);

    $this->actingAs($this->admin)->getJson(route('seances.show', $passage->seance))
        ->assertJsonPath('data.passages.0.proces_verbal.avis_comite', 'valide')
        ->assertJsonPath('data.fiches_evaluation', true);
});

it('validates the report', function (array $valeurs, string $champ): void {
    $passage = passagePv($this->equipe);

    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv($valeurs))
        ->assertJsonValidationErrors([$champ]);
})->with([
    'avis du comité manquant' => [['avis_comite' => null], 'avis_comite'],
    'avis inconnu' => [['avis_rapport' => 'peut_etre'], 'avis_rapport'],
    'crédits au delà de 150' => [['credits_accordes' => 151], 'credits_accordes'],
    'crédits négatifs' => [['credits_accordes' => -1], 'credits_accordes'],
    'date manquante' => [['evalue_le' => null], 'evalue_le'],
    'date future' => [['evalue_le' => '2026-12-20'], 'evalue_le'],
    'version inconnue' => [['version' => 'autre'], 'version'],
]);

it('opens the report entry on the day of the session', function (): void {
    $passage = passagePv($this->equipe, seance: ['date' => '2026-12-20']);

    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv())->assertStatus(422);
    $this->actingAs($this->admin)->getJson(route('passages.proces-verbal', $passage))->assertJsonPath('saisie_ouverte', false);
});

it('lets only the school record a report', function (): void {
    $passage = passagePv($this->equipe);

    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv())->assertForbidden();
    $this->actingAs($passage->doctorant->user)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv())->assertForbidden();
});

it('shows reports to the team and to the student, never to another student', function (): void {
    $passage = passagePv($this->equipe);
    ProcesVerbal::factory()->pour($passage)->create(['remarques_ecole' => 'Réservé à l\'École']);
    $doctorant = $passage->doctorant;

    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->getJson(route('doctorants.proces-verbaux', $doctorant))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.remarques_ecole', 'Réservé à l\'École');
    $this->actingAs($doctorant->user)->getJson(route('doctorants.proces-verbaux', $doctorant))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.remarques_ecole');
    $this->actingAs($doctorant->user)->getJson(route('passages.proces-verbal', $passage))->assertOk()->assertJsonPath('proposition', null);

    $this->actingAs(Doctorant::factory()->create()->user)->getJson(route('doctorants.proces-verbaux', $doctorant))->assertForbidden();
    $this->actingAs(Doctorant::factory()->create()->user)->getJson(route('passages.proces-verbal', $passage))->assertForbidden();
    $this->actingAs(User::factory()->membreEad(EquipeAccueil::factory()->create())->create())->getJson(route('doctorants.proces-verbaux', $doctorant))->assertForbidden();
});

it('attaches the signed form, replaces it and serves it according to rights', function (): void {
    $passage = passagePv($this->equipe);
    $pv = ProcesVerbal::factory()->pour($passage)->create();

    $this->actingAs($this->admin)->post(route('proces-verbaux.fiche-signee.deposer', $pv), ['fichier' => UploadedFile::fake()->create('fiche.pdf', 300, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.fiche_signee.nom', 'fiche.pdf');
    $premier = $pv->fresh()->fiche_signee_chemin;
    Storage::disk(ProcesVerbal::DISQUE)->assertExists($premier);

    $this->actingAs($this->admin)->post(route('proces-verbaux.fiche-signee.deposer', $pv), ['fichier' => UploadedFile::fake()->image('fiche.jpg')], ['Accept' => 'application/json'])->assertOk();
    Storage::disk(ProcesVerbal::DISQUE)->assertMissing($premier);
    Storage::disk(ProcesVerbal::DISQUE)->assertExists($pv->fresh()->fiche_signee_chemin);

    $this->actingAs($passage->doctorant->user)->get(route('proces-verbaux.fiche-signee', $pv))->assertForbidden();
    $pv->refresh()->update(['resultat_notifie_le' => now()]);
    $this->actingAs($passage->doctorant->user)->get(route('proces-verbaux.fiche-signee', $pv))->assertOk();
    $this->actingAs(Doctorant::factory()->create()->user)->get(route('proces-verbaux.fiche-signee', $pv))->assertForbidden();
    $this->actingAs($passage->doctorant->user)->post(route('proces-verbaux.fiche-signee.deposer', $pv), ['fichier' => UploadedFile::fake()->image('x.jpg')], ['Accept' => 'application/json'])->assertForbidden();

    $this->actingAs($this->admin)->deleteJson(route('proces-verbaux.fiche-signee.retirer', $pv))->assertOk()->assertJsonPath('data.fiche_signee', null);
    expect(Storage::disk(ProcesVerbal::DISQUE)->allFiles())->toBe([]);
});

it('refuses a signed form of another type or too large', function (UploadedFile $fichier): void {
    $pv = ProcesVerbal::factory()->pour(passagePv($this->equipe))->create();

    $this->actingAs($this->admin)->post(route('proces-verbaux.fiche-signee.deposer', $pv), ['fichier' => $fichier], ['Accept' => 'application/json'])
        ->assertJsonValidationErrors(['fichier']);
})->with([
    'document Word' => fn () => UploadedFile::fake()->create('fiche.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
    'plus de 10 Mo' => fn () => UploadedFile::fake()->create('fiche.pdf', 10_300, 'application/pdf'),
]);

it('reminds what the form plans after the committee opinion', function (): void {
    $passage = passagePv($this->equipe);

    $pv = ProcesVerbal::factory()->pour($passage)->avis(AvisEvaluation::NonValide)->create(['evalue_le' => '2026-12-10']);
    expect($pv->rappels())->toHaveCount(1)
        ->and($pv->rappels()[0])->toMatchArray(['type' => 'nouvelle_presentation', 'echeance' => '2026-12-24', 'en_retard' => false]);

    $this->travelTo('2026-12-26');
    expect($pv->rappels()[0]['en_retard'])->toBeTrue();

    $pv->update(['avis_comite' => AvisEvaluation::Valide]);
    expect($pv->rappels())->toBe([]);
});

it('lists the reports of a student from the most recent', function (): void {
    $ancien = passagePv($this->equipe);
    ProcesVerbal::factory()->pour($ancien)->avis(AvisEvaluation::NonValide)->create(['evalue_le' => '2026-06-10']);
    $seance = Seance::factory()->create(['date' => '2026-12-12']);
    $recent = Passage::factory()->for($seance)->for($ancien->doctorant)->entre('2026-12-12 08:00', '2026-12-12 08:30')->create();
    ProcesVerbal::factory()->pour($recent)->avis(AvisEvaluation::Valide)->create(['evalue_le' => '2026-12-12']);

    $this->actingAs($this->admin)->getJson(route('doctorants.proces-verbaux', $ancien->doctorant))
        ->assertJsonPath('data.0.evalue_le', '2026-12-12')
        ->assertJsonPath('data.0.rappels', [])
        ->assertJsonPath('data.1.avis_comite', 'non_valide');
});

it('keeps a passage and its session once a report is recorded', function (): void {
    $passage = passagePv($this->equipe);
    ProcesVerbal::factory()->pour($passage)->create();

    $this->actingAs($this->admin)->deleteJson(route('passages.destroy', $passage))->assertStatus(409);
    $this->actingAs($this->admin)->deleteJson(route('seances.destroy', $passage->seance))->assertStatus(409);
    expect(Passage::query()->whereKey($passage->id)->exists())->toBeTrue();
});

it('records a report from the student file, outside any session', function (): void {
    $doctorant = passagePv($this->equipe, 'D1')->doctorant;

    $this->actingAs($this->admin)->getJson(route('doctorants.proces-verbaux.nouveau', $doctorant))
        ->assertOk()->assertJsonPath('proposition.version', 'projet_these')->assertJsonPath('proposition.evalue_le', '2026-12-15');

    $this->actingAs($this->admin)->postJson(route('doctorants.proces-verbaux.creer', $doctorant), saisiePv(['version' => 'projet_these']))
        ->assertCreated()->assertJsonPath('data.seance', null)->assertJsonPath('data.niveau', 'D1');

    $this->actingAs($this->admin)->getJson(route('doctorants.proces-verbaux', $doctorant))->assertJsonCount(1, 'data');
});

it('attaches a report from the student file to one of their past sessions', function (): void {
    $passage = passagePv($this->equipe);
    $doctorant = $passage->doctorant;
    $futur = Passage::factory()->for(Seance::factory()->create(['date' => '2026-12-20']))->for($doctorant)->entre('2026-12-20 08:00', '2026-12-20 08:30')->create();
    $autre = passagePv($this->equipe);

    $this->actingAs($this->admin)->getJson(route('doctorants.proces-verbaux.nouveau', $doctorant))
        ->assertJsonCount(1, 'passages')->assertJsonPath('passages.0.id', $passage->id);

    $creer = fn (int $id) => $this->actingAs($this->admin)->postJson(route('doctorants.proces-verbaux.creer', $doctorant), saisiePv(['passage_id' => $id]));
    $creer($autre->id)->assertJsonValidationErrors(['passage_id' => "Cette séance n'est pas celle du doctorant."]);
    $creer($futur->id)->assertJsonValidationErrors(['passage_id']);
    $creer($passage->id)->assertCreated()->assertJsonPath('data.seance.id', $passage->seance_id);
    $creer($passage->id)->assertJsonValidationErrors(['passage_id' => 'Le PV de cette séance est déjà saisi : modifiez-le.']);

    $this->actingAs($this->admin)->getJson(route('doctorants.proces-verbaux.nouveau', $doctorant))->assertJsonCount(0, 'passages');
});

it('updates a report from the student file', function (): void {
    $pv = ProcesVerbal::factory()->pour(passagePv($this->equipe))->create();

    $this->actingAs($this->admin)->putJson(route('proces-verbaux.modifier', $pv), saisiePv(['avis_comite' => 'non_valide']))
        ->assertOk()->assertJsonPath('data.avis_comite', 'non_valide');
    $this->actingAs($this->admin)->putJson(route('proces-verbaux.modifier', $pv), saisiePv(['credits_accordes' => 200]))->assertJsonValidationErrors(['credits_accordes']);
});

it('lets only the school record a report from the student file', function (): void {
    $doctorant = passagePv($this->equipe)->doctorant;
    $pv = ProcesVerbal::factory()->pour($doctorant->passages()->first())->create();

    foreach ([User::factory()->membreEad($this->equipe)->create(), $doctorant->user] as $utilisateur) {
        $this->actingAs($utilisateur)->getJson(route('doctorants.proces-verbaux.nouveau', $doctorant))->assertForbidden();
        $this->actingAs($utilisateur)->postJson(route('doctorants.proces-verbaux.creer', $doctorant), saisiePv())->assertForbidden();
        $this->actingAs($utilisateur)->putJson(route('proces-verbaux.modifier', $pv), saisiePv())->assertForbidden();
    }
});

it('prints a recorded report on the evaluation form, without the school remarks for the student', function (): void {
    $passage = passagePv($this->equipe);
    $pv = ProcesVerbal::factory()->pour($passage)->avis(AvisEvaluation::ValideSousReserve)->create([
        'credits_accordes' => 120, 'articles_publies' => 2, 'formations_suivies' => 2,
        'remarques_ecole' => 'Réservé à l\'École', 'derogation_a_deposer' => true, 'evalue_le' => '2026-12-10',
    ]);

    $this->actingAs($this->admin)->get(route('proces-verbaux.pdf', $pv))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($passage->doctorant->user)->get(route('proces-verbaux.pdf', $pv))->assertForbidden();
    $pv->refresh()->update(['resultat_notifie_le' => now()]);
    $this->actingAs($passage->doctorant->user)->get(route('proces-verbaux.pdf', $pv))->assertOk();
    $this->actingAs(Doctorant::factory()->create()->user)->get(route('proces-verbaux.pdf', $pv))->assertForbidden();

    $pv->load(['doctorant', 'passage.seance', 'passage.intervenants']);
    expect(GenerateurFichesEvaluation::html(collect([$pv])))
        ->toContain('120</span>/150')->toContain('02 articles publiés')->toContain('02 formations')
        ->toContain('Demande de dérogation à déposer.')->toContain('10 / 12 / 2026')->toContain('Réservé à l');
    expect(GenerateurFichesEvaluation::html(collect([$pv]), remarquesEcole: false))->not->toContain('Réservé à l');
});

it('gives the school the latest report of each student in the list', function (): void {
    $doctorant = passagePv($this->equipe)->doctorant;
    $pv = ProcesVerbal::factory()->pour($doctorant->passages()->first())->create();
    $sans = passagePv($this->equipe)->doctorant;

    $lignes = collect($this->actingAs($this->admin)->getJson(route('doctorants.index'))->assertOk()->json('data'))->keyBy('id');
    expect($lignes[$doctorant->uuid]['dernier_pv_id'])->toBe($pv->id)
        ->and($lignes[$sans->uuid]['dernier_pv_id'])->toBeNull();

    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->getJson(route('doctorants.index'))
        ->assertJsonMissingPath('data.0.dernier_pv_id');
});

it('enrols an admitted student at the next level for the next year, with the usual fees', function (string $niveau, string $suivant, int $montant): void {
    tarifsInscription();
    $suivante = AnneeUniversitaire::factory()->rentree(2027)->create();
    $passage = passagePv($this->equipe, $niveau);

    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv(['admis' => true]))
        ->assertCreated()
        ->assertJsonPath('data.admis', true)
        ->assertJsonPath('message', "PV enregistré. Inscrit en {$suivant} pour 2027-2028 (en attente), avec les frais obligatoires.");

    $inscription = $passage->doctorant->inscriptions()->where('annee_universitaire_id', $suivante->id)->sole();
    expect($inscription)
        ->niveau->value->toBe($suivant)
        ->type->value->toBe('reinscription')
        ->statut->value->toBe('en_attente')
        ->code_redoublement->value->toBe('nouveau')
        ->est_derogation->toBeFalse()
        ->and($inscription->frais()->sum('montant'))->toBe($montant);
})->with([
    'D1 vers D2' => ['D1', 'D2', 1_200_000],
    'D2 vers D3' => ['D2', 'D3', 1_200_000],
]);

it('enrols nobody when the student is not admitted, is in D3 or in derogation', function (string $niveau, bool $derogation, ?bool $admis): void {
    AnneeUniversitaire::factory()->rentree(2027)->create();
    $passage = passagePv($this->equipe, $niveau, derogation: $derogation);

    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv(['admis' => $admis]))
        ->assertCreated()->assertJsonPath('message', 'PV enregistré.');

    expect($passage->doctorant->inscriptions()->count())->toBe(1);
})->with([
    'D1 non admis' => ['D1', false, false],
    'D1 sans réponse' => ['D1', false, null],
    'D3 admis' => ['D3', false, true],
    'dérogation admise' => ['D3', true, true],
]);

it('saves the report but explains why the admitted student could not be enrolled', function (): void {
    $passage = passagePv($this->equipe, 'D1');

    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv(['admis' => true]))
        ->assertCreated()
        ->assertJsonPath('message', 'PV enregistré. Année 2027-2028 absente : créez-la, puis inscrivez le doctorant en D2.');

    $suivante = AnneeUniversitaire::factory()->rentree(2027)->create();
    Inscription::factory()->for($passage->doctorant)->for($suivante, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();

    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv(['admis' => true]))
        ->assertOk()
        ->assertJsonPath('message', 'PV mis à jour. Attention : admis en D2, mais déjà inscrit en D1 pour 2027-2028. Corrigez son inscription depuis sa fiche.');

    expect($passage->doctorant->inscriptions()->count())->toBe(2);
});

it('enrols an admitted student only once when the report is saved again', function (): void {
    tarifsInscription();
    $suivante = AnneeUniversitaire::factory()->rentree(2027)->create();
    $passage = passagePv($this->equipe, 'D1');
    $enregistrer = fn () => $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv(['admis' => true]));

    $enregistrer()->assertCreated();
    $enregistrer()->assertOk()->assertJsonPath('message', 'PV mis à jour. Déjà inscrit en D2 pour 2027-2028 : inscription laissée telle quelle.');

    expect($passage->doctorant->inscriptions()->where('annee_universitaire_id', $suivante->id)->count())->toBe(1);
});

it('warns the school that the next enrolment stays when an admission is corrected, and removes nothing', function (): void {
    tarifsInscription();
    $suivante = AnneeUniversitaire::factory()->rentree(2027)->create();
    $passage = passagePv($this->equipe, 'D1');
    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv(['admis' => true]))->assertCreated()->assertJsonMissingPath('avertissement');
    $pv = $passage->procesVerbal()->sole();

    $this->putJson(route('proces-verbaux.modifier', $pv), saisiePv(['admis' => false]))
        ->assertOk()
        ->assertJsonPath('data.admis', false)
        ->assertJsonPath('message', 'PV mis à jour.')
        ->assertJsonPath('avertissement', "L'inscription en D2 pour 2027-2028 (En attente) et ses frais restent au dossier : annulez-la depuis la fiche du doctorant si elle n'a plus lieu d'être.");
    expect($passage->doctorant->inscriptions()->where('annee_universitaire_id', $suivante->id)->count())->toBe(1);

    $this->putJson(route('proces-verbaux.modifier', $pv), saisiePv(['admis' => false]))->assertOk()->assertJsonMissingPath('avertissement');
});

it('enrols an admitted student from a report entered in the student file', function (): void {
    AnneeUniversitaire::factory()->rentree(2027)->create();
    $doctorant = passagePv($this->equipe, 'D2')->doctorant;

    $this->actingAs($this->admin)->postJson(route('doctorants.proces-verbaux.creer', $doctorant), saisiePv(['admis' => true]))
        ->assertCreated()->assertJsonPath('message', 'PV enregistré. Inscrit en D3 pour 2027-2028 (en attente), avec les frais obligatoires.');
});

it('refuses an admission answer that is not yes or no', function (): void {
    $passage = passagePv($this->equipe, 'D1');

    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv(['admis' => 'peut-être']))
        ->assertUnprocessable()->assertJsonValidationErrors('admis');
});

it('prints the admission boxes on the form, ticked from the report', function (): void {
    $passage = passagePv($this->equipe, 'D1');
    $blanche = GenerateurFichesEvaluation::html(collect([$passage->doctorant->load(['inscriptionCourante', 'equipeAccueil'])]));
    expect($blanche)->toContain('ADMIS :')->toContain('<span class="case"></span> Oui')->toContain('<span class="case"></span> Non');

    $pv = ProcesVerbal::factory()->pour($passage)->create(['admis' => true]);
    $pv->load(['doctorant.equipeAccueil', 'passage.seance', 'passage.intervenants']);
    expect(GenerateurFichesEvaluation::html(collect([$pv])))
        ->toContain('<span class="case"><span class="saisie">X</span></span> Oui')
        ->toContain('<span class="case"></span> Non');
});

it('keeps the derogation request to file for D3 students only', function (string $niveau, bool $derogation, bool $attendu): void {
    $passage = passagePv($this->equipe, $niveau, derogation: $derogation);

    $this->actingAs($this->admin)->putJson(route('passages.proces-verbal.enregistrer', $passage), saisiePv(['derogation_a_deposer' => true]))
        ->assertCreated()->assertJsonPath('data.derogation_a_deposer', $attendu);
    $this->actingAs($this->admin)->putJson(route('proces-verbaux.modifier', $passage->procesVerbal()->first()), saisiePv(['derogation_a_deposer' => true]))
        ->assertOk()->assertJsonPath('data.derogation_a_deposer', $attendu);
})->with([
    'D1' => ['D1', false, false],
    'D2' => ['D2', false, false],
    'D3' => ['D3', false, true],
    'dérogation' => ['D3', true, true],
]);

it('gives the level of the student when a report is entered from the file', function (): void {
    $passage = passagePv($this->equipe, 'D3');

    $this->actingAs($this->admin)->getJson(route('doctorants.proces-verbaux.nouveau', $passage->doctorant))
        ->assertOk()
        ->assertJsonPath('proposition.niveau', 'D3')
        ->assertJsonPath('passages.0.niveau', 'D3');
});
