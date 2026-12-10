<?php

use App\Enums\NiveauDoctorat;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\PieceJointe;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake(PieceJointe::DISQUE);
    $this->annee = anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create();
    $this->admin = superAdmin();
});

function inscriptionD3(EquipeAccueil $equipe, array $attributs = []): Inscription
{
    $doctorant = Doctorant::factory()->dansEquipe($equipe)->create();

    return Inscription::factory()->for($doctorant)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')
        ->niveau(NiveauDoctorat::D3)->create($attributs);
}

function demandeDerogation(string $nom = 'demande.pdf'): UploadedFile
{
    return str_ends_with($nom, '.pdf')
        ? UploadedFile::fake()->create($nom, 300, 'application/pdf')
        : UploadedFile::fake()->image($nom, 800, 1100);
}

it('switches a D3 enrolment of the current year into a derogation, with the request attached', function (string $fichier): void {
    $inscription = inscriptionD3($this->equipe);

    $this->actingAs($this->admin)
        ->postJson(route('inscriptions.derogation', $inscription), [
            'motif' => 'Retard des analyses de laboratoire.',
            'duree_mois' => 6,
            'demande' => demandeDerogation($fichier),
        ])
        ->assertOk()
        ->assertJsonPath('data.est_derogation', true)
        ->assertJsonPath('data.derogation_en_attente', true)
        ->assertJsonPath('data.duree_derogation_mois', 6)
        ->assertJsonPath('data.motif_derogation', 'Retard des analyses de laboratoire.')
        ->assertJsonPath('data.demande_derogation.nom_original', $fichier);

    $inscription->refresh();
    $piece = $inscription->demandeDerogation;

    expect($inscription)
        ->est_derogation->toBeTrue()
        ->niveau->toBe(NiveauDoctorat::D3)
        ->decision_derogation->toBeNull()
        ->duree_derogation_mois->toBe(6)
        ->and($piece->categorie->value)->toBe('demande_derogation')
        ->and($piece->doctorant_id)->toBe($inscription->doctorant_id);
    Storage::disk(PieceJointe::DISQUE)->assertExists($piece->chemin);
})->with(['demande.pdf', 'scan.jpg', 'scan.png']);

it('switches only a D3 enrolment of the current year, not cancelled, not already a derogation', function (): void {
    $basculer = fn (Inscription $inscription) => $this->actingAs($this->admin)->postJson(route('inscriptions.derogation', $inscription), [
        'motif' => 'Retard.', 'duree_mois' => 3, 'demande' => demandeDerogation(),
    ]);

    $d2 = Inscription::factory()->for(Doctorant::factory()->dansEquipe($this->equipe))->for($this->annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create();
    $basculer($d2)->assertUnprocessable()->assertJsonValidationErrors(['inscription' => 'D3']);

    $deja = Inscription::factory()->for(Doctorant::factory()->dansEquipe($this->equipe))->for($this->annee, 'anneeUniversitaire')->derogation(null)->create();
    $basculer($deja)->assertUnprocessable()->assertJsonValidationErrors(['inscription' => 'déjà une dérogation']);

    $basculer(inscriptionD3($this->equipe, ['statut' => 'annulee']))->assertUnprocessable()->assertJsonValidationErrors(['inscription' => 'annulée']);

    $passee = Inscription::factory()->for(Doctorant::factory()->dansEquipe($this->equipe))
        ->for(AnneeUniversitaire::factory()->rentree(2024)->create(), 'anneeUniversitaire')->niveau(NiveauDoctorat::D3)->create();
    $basculer($passee)->assertUnprocessable()->assertJsonValidationErrors(['inscription' => 'année en cours']);

    expect($d2->fresh()->est_derogation)->toBeFalse()
        ->and($passee->fresh()->est_derogation)->toBeFalse()
        ->and(PieceJointe::count())->toBe(0);
});

it('asks for a reason, a period of 3, 6, 9 or 12 months and a PDF or image request', function (array $donnees, array $erreurs): void {
    $inscription = inscriptionD3($this->equipe);

    $this->actingAs($this->admin)->postJson(route('inscriptions.derogation', $inscription), $donnees)
        ->assertUnprocessable()->assertJsonValidationErrors($erreurs);

    expect($inscription->fresh()->est_derogation)->toBeFalse();
})->with([
    'nothing' => fn () => [[], ['motif', 'duree_mois', 'demande']],
    'period of 5 months' => fn () => [['motif' => 'Retard.', 'duree_mois' => 5, 'demande' => demandeDerogation()], ['duree_mois']],
    'Word document' => fn () => [['motif' => 'Retard.', 'duree_mois' => 6, 'demande' => UploadedFile::fake()->create('demande.docx', 100)], ['demande']],
]);

it('forbids students and team members from switching an enrolment', function (): void {
    $inscription = inscriptionD3($this->equipe);
    $donnees = ['motif' => 'Retard.', 'duree_mois' => 6, 'demande' => demandeDerogation()];

    $this->actingAs($inscription->doctorant->user)->postJson(route('inscriptions.derogation', $inscription), $donnees)->assertForbidden();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->postJson(route('inscriptions.derogation', $inscription), $donnees)->assertForbidden();
    $this->actingAs(Doctorant::factory()->create()->user)->postJson(route('inscriptions.derogation', $inscription), $donnees)->assertForbidden();

    expect($inscription->fresh()->est_derogation)->toBeFalse();
});

it('forgets the period and the request link when the derogation is removed', function (): void {
    $inscription = inscriptionD3($this->equipe);
    $this->actingAs($this->admin)->postJson(route('inscriptions.derogation', $inscription), ['motif' => 'Retard.', 'duree_mois' => 9, 'demande' => demandeDerogation()])->assertOk();

    $this->actingAs($this->admin)->putJson(route('inscriptions.update', $inscription), [
        'annee_universitaire_id' => $this->annee->id, 'niveau' => 'D3', 'type' => 'reinscription', 'est_derogation' => false, 'statut' => 'validee',
    ])->assertOk()->assertJsonPath('data.duree_derogation_mois', null);

    expect($inscription->fresh())->duree_derogation_mois->toBeNull()->demande_derogation_id->toBeNull()
        ->and(PieceJointe::count())->toBe(1);
});

it('shows the derogation request on the file to the school, not to a team member', function (): void {
    $inscription = inscriptionD3($this->equipe);
    $this->actingAs($this->admin)->postJson(route('inscriptions.derogation', $inscription), ['motif' => 'Retard.', 'duree_mois' => 12, 'demande' => demandeDerogation()])->assertOk();

    $this->actingAs($this->admin)->getJson(route('doctorants.show', $inscription->doctorant))
        ->assertJsonPath('data.inscriptions.0.duree_derogation_mois', 12)
        ->assertJsonPath('data.inscriptions.0.demande_derogation.categorie', 'demande_derogation');

    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->getJson(route('doctorants.show', $inscription->doctorant))
        ->assertOk()->assertJsonMissingPath('data.inscriptions.0.demande_derogation');
});

it('switches several D3 enrolments at once, each with its own request', function (): void {
    $premiere = inscriptionD3($this->equipe);
    $seconde = inscriptionD3($this->equipe);

    $this->actingAs($this->admin)->postJson(route('inscriptions.derogations'), [
        'motif' => 'Retard des analyses.',
        'duree_mois' => 12,
        'lignes' => [
            ['inscription' => $premiere->id, 'demande' => demandeDerogation('premiere.pdf')],
            ['inscription' => $seconde->id, 'demande' => demandeDerogation('seconde.png')],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('message', '2 doctorants passent en dérogation.')
        ->assertJsonCount(2, 'data');

    foreach ([[$premiere, 'premiere.pdf'], [$seconde, 'seconde.png']] as [$inscription, $fichier]) {
        $inscription->refresh();
        expect($inscription)
            ->est_derogation->toBeTrue()
            ->decision_derogation->toBeNull()
            ->motif_derogation->toBe('Retard des analyses.')
            ->duree_derogation_mois->toBe(12)
            ->and($inscription->demandeDerogation->nom_original)->toBe($fichier)
            ->and($inscription->demandeDerogation->doctorant_id)->toBe($inscription->doctorant_id);
    }
});

it('switches nothing when one enrolment of the batch cannot be switched or lacks its request', function (): void {
    $valide = inscriptionD3($this->equipe);
    $d2 = Inscription::factory()->for(Doctorant::factory()->dansEquipe($this->equipe))->for($this->annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create();
    $sansDemande = inscriptionD3($this->equipe);

    $this->actingAs($this->admin)->postJson(route('inscriptions.derogations'), [
        'motif' => 'Retard.',
        'duree_mois' => 6,
        'lignes' => [
            ['inscription' => $valide->id, 'demande' => demandeDerogation()],
            ['inscription' => $d2->id, 'demande' => demandeDerogation()],
            ['inscription' => $sansDemande->id],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lignes.1.inscription' => 'D3', 'lignes.2.demande']);

    expect($valide->fresh()->est_derogation)->toBeFalse()
        ->and(PieceJointe::count())->toBe(0);
    expect(Storage::disk(PieceJointe::DISQUE)->allFiles())->toBe([]);
});

it('asks for a reason, a period and at least one enrolment for a batch', function (): void {
    $this->actingAs($this->admin)->postJson(route('inscriptions.derogations'), ['lignes' => []])
        ->assertUnprocessable()->assertJsonValidationErrors(['motif', 'duree_mois', 'lignes']);
});

it('forbids students and team members from switching a batch', function (): void {
    $inscription = inscriptionD3($this->equipe);
    $donnees = ['motif' => 'Retard.', 'duree_mois' => 6, 'lignes' => [['inscription' => $inscription->id, 'demande' => demandeDerogation()]]];

    $this->actingAs($inscription->doctorant->user)->postJson(route('inscriptions.derogations'), $donnees)->assertForbidden();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->postJson(route('inscriptions.derogations'), $donnees)->assertForbidden();

    expect($inscription->fresh()->est_derogation)->toBeFalse();
});

it('attaches the request letter and the period to a derogation recorded without them', function (): void {
    $inscription = inscriptionD3($this->equipe, ['est_derogation' => true, 'motif_derogation' => 'Plus de trois ans d\'inscription.']);

    $this->actingAs($this->admin)->postJson(route('inscriptions.demande-derogation', $inscription), ['demande' => demandeDerogation('lettre.pdf'), 'duree_mois' => 6])
        ->assertOk()
        ->assertJsonPath('data.duree_derogation_mois', 6)
        ->assertJsonPath('data.demande_derogation.nom_original', 'lettre.pdf')
        ->assertJsonPath('data.motif_derogation', 'Plus de trois ans d\'inscription.')
        ->assertJsonPath('data.derogation_en_attente', true);

    $piece = $inscription->fresh()->demandeDerogation;
    expect($piece->categorie->value)->toBe('demande_derogation')
        ->and($piece->doctorant_id)->toBe($inscription->doctorant_id);
    Storage::disk(PieceJointe::DISQUE)->assertExists($piece->chemin);
});

it('replaces the request letter and keeps the previous one among the attachments', function (): void {
    $inscription = inscriptionD3($this->equipe);
    $this->actingAs($this->admin)->postJson(route('inscriptions.derogation', $inscription), ['motif' => 'Retard.', 'duree_mois' => 3, 'demande' => demandeDerogation('ancienne.pdf')])->assertOk();
    $ancienne = $inscription->fresh()->demande_derogation_id;

    $this->actingAs($this->admin)->postJson(route('inscriptions.demande-derogation', $inscription), ['demande' => demandeDerogation('nouvelle.jpg')])
        ->assertOk()
        ->assertJsonPath('data.demande_derogation.nom_original', 'nouvelle.jpg')
        ->assertJsonPath('data.duree_derogation_mois', 3);

    expect($inscription->fresh()->demande_derogation_id)->not->toBe($ancienne)
        ->and(PieceJointe::query()->whereKey($ancienne)->exists())->toBeTrue();
});

it('records the period alone, without a letter', function (): void {
    $inscription = inscriptionD3($this->equipe, ['est_derogation' => true, 'motif_derogation' => 'Retard.']);

    $this->actingAs($this->admin)->postJson(route('inscriptions.demande-derogation', $inscription), ['duree_mois' => 12])
        ->assertOk()->assertJsonPath('data.duree_derogation_mois', 12)->assertJsonPath('data.demande_derogation', null);
});

it('completes only a derogation, with a letter or a period', function (): void {
    $derogation = inscriptionD3($this->equipe, ['est_derogation' => true, 'motif_derogation' => 'Retard.']);

    $this->actingAs($this->admin)->postJson(route('inscriptions.demande-derogation', inscriptionD3($this->equipe)), ['demande' => demandeDerogation()])
        ->assertUnprocessable()->assertJsonValidationErrors(['inscription' => "n'est pas une dérogation"]);
    $this->actingAs($this->admin)->postJson(route('inscriptions.demande-derogation', $derogation), [])
        ->assertUnprocessable()->assertJsonValidationErrors(['demande']);
    $this->actingAs($this->admin)->postJson(route('inscriptions.demande-derogation', $derogation), ['demande' => UploadedFile::fake()->create('lettre.docx', 50), 'duree_mois' => 5])
        ->assertUnprocessable()->assertJsonValidationErrors(['demande', 'duree_mois']);

    expect(PieceJointe::count())->toBe(0);
});

it('forbids students and team members from attaching a derogation letter', function (): void {
    $inscription = inscriptionD3($this->equipe, ['est_derogation' => true, 'motif_derogation' => 'Retard.']);

    $this->actingAs($inscription->doctorant->user)->postJson(route('inscriptions.demande-derogation', $inscription), ['demande' => demandeDerogation()])->assertForbidden();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->postJson(route('inscriptions.demande-derogation', $inscription), ['demande' => demandeDerogation()])->assertForbidden();

    expect(PieceJointe::count())->toBe(0);
});
