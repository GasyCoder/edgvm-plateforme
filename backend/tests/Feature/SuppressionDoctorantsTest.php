<?php

use App\Enums\StatutDeclaration;
use App\Enums\StatutDoctorant;
use App\Models\Acte;
use App\Models\DeclarationVersement;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\FraisDoctorant;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\ModeleActe;
use App\Models\Paiement;
use App\Models\Passage;
use App\Models\PieceJointe;
use App\Models\ProcesVerbal;
use App\Models\User;
use Database\Seeders\ModelesActesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function acteDuDossier(Doctorant $doctorant): Acte
{
    test()->seed(ModelesActesSeeder::class);

    return Acte::query()->create([
        'numero' => 'EDGVM/2026/000001', 'code_verification' => 'code-test', 'modele_acte_id' => ModeleActe::query()->value('id'), 'doctorant_id' => $doctorant->id,
        'titre' => 'Attestation', 'contenu' => '<p>Texte</p>', 'signataire' => [], 'delivre_le' => now(),
    ]);
}

function recuDuDossier(Doctorant $doctorant): DeclarationVersement
{
    return DeclarationVersement::query()->create([
        'doctorant_id' => $doctorant->id, 'frais' => [], 'nom_payeur' => 'RABE Aina', 'autre_motif' => 'Tee-shirt', 'montant' => 40_000, 'date_versement' => '2026-12-10', 'mode' => 'virement', 'reference' => 'REF-1',
        'justificatif_chemin' => 'recus/recu.jpg', 'justificatif_nom' => 'recu.jpg', 'justificatif_type' => 'image/jpeg', 'justificatif_taille' => 1000, 'statut' => StatutDeclaration::EnAttente,
    ]);
}

beforeEach(function (): void {
    Storage::fake('local');
    $this->admin = superAdmin();
    $this->equipe = EquipeAccueil::factory()->create();
    $this->doctorant = Doctorant::factory()->dansEquipe($this->equipe)->create(['nom' => 'Rabe', 'prenoms' => 'Aina']);
});

it('deletes the whole file of a student: account, registrations, fees, presentations and attachments', function (): void {
    $inscription = Inscription::factory()->for($this->doctorant)->create();
    FraisDoctorant::factory()->for($this->doctorant)->create(['inscription_id' => $inscription->id]);
    $passage = Passage::factory()->for($this->doctorant)->create();
    $passage->intervenants()->attach(MembreEquipe::factory()->create()->id, ['role' => 'moderateur']);
    $this->doctorant->commissionLecture()->attach(MembreEquipe::factory()->create()->id);
    $this->doctorant->comiteSuivi()->attach(MembreEquipe::factory()->create()->id, ['ordre' => 1]);
    $this->actingAs($this->admin)->post(route('pieces.store', $this->doctorant->uuid), ['fichier' => UploadedFile::fake()->create('diplome.pdf', 20, 'application/pdf'), 'categorie' => 'autre'], ['Accept' => 'application/json'])->assertCreated();
    $chemin = PieceJointe::query()->where('doctorant_id', $this->doctorant->id)->value('chemin');
    $autre = Doctorant::factory()->create();

    $this->actingAs($this->admin)->deleteJson(route('doctorants.destroy', $this->doctorant))
        ->assertOk()->assertJsonPath('message', 'Dossier de RABE Aina supprimé.');

    expect($this->doctorant->fresh())->toBeNull()
        ->and(User::query()->whereKey($this->doctorant->user_id)->exists())->toBeFalse()
        ->and(Inscription::query()->whereKey($inscription->id)->exists())->toBeFalse()
        ->and(FraisDoctorant::query()->where('doctorant_id', $this->doctorant->id)->exists())->toBeFalse()
        ->and(Passage::query()->whereKey($passage->id)->exists())->toBeFalse()
        ->and($passage->seance->fresh())->not->toBeNull()
        ->and($autre->fresh())->not->toBeNull();
    Storage::disk('local')->assertMissing($chemin);
});

it('keeps a file that holds an official record, and says which one', function (Closure $engager, string $raison): void {
    $engager($this->doctorant);

    $this->actingAs($this->admin)->deleteJson(route('doctorants.destroy', $this->doctorant))
        ->assertUnprocessable()->assertJsonPath('message', fn (string $message) => str_contains($message, 'RABE Aina') && str_contains($message, $raison) && str_contains($message, 'Abandon'));

    expect($this->doctorant->fresh())->not->toBeNull()->and($this->doctorant->user->fresh())->not->toBeNull();
})->with([
    'un paiement, même annulé' => [fn (Doctorant $d) => Paiement::factory()->for($d)->create(['annule_le' => now()]), 'paiement'],
    'un acte délivré' => [fn (Doctorant $d) => acteDuDossier($d), 'acte'],
    "un PV d'évaluation" => [fn (Doctorant $d) => ProcesVerbal::factory()->for($d)->for(Passage::factory()->for($d))->create(), "PV d'évaluation"],
    'un reçu à vérifier' => [fn (Doctorant $d) => recuDuDossier($d), 'reçu'],
    'une soutenance évaluée' => [fn (Doctorant $d) => Passage::factory()->for($d)->create(['mention' => 'tres_honorable']), 'soutenance'],
]);

it('deletes the chosen students at once, and names those it keeps', function (): void {
    $paye = Doctorant::factory()->create(['nom' => 'Soa', 'prenoms' => 'Lala']);
    Paiement::factory()->for($paye)->create();
    $candidat = Doctorant::factory()->create(['statut' => StatutDoctorant::Candidat]);
    $ids = [$this->doctorant->uuid, $paye->uuid, $candidat->uuid];

    $this->actingAs($this->admin)->postJson(route('doctorants.supprimer-lot'), ['ids' => $ids])
        ->assertOk()->assertJsonPath('supprimes', 1)->assertJsonPath('gardes', ['SOA Lala'])
        ->assertJsonPath('message', fn (string $message) => str_starts_with($message, '1 dossier supprimé.') && str_contains($message, 'SOA Lala'));

    expect($this->doctorant->fresh())->toBeNull()->and($paye->fresh())->not->toBeNull()->and($candidat->fresh())->not->toBeNull();

    $this->actingAs($this->admin)->postJson(route('doctorants.supprimer-lot'), ['ids' => [$paye->uuid]])->assertConflict();
    $this->actingAs($this->admin)->postJson(route('doctorants.supprimer-lot'), ['ids' => []])->assertUnprocessable()->assertJsonValidationErrors('ids');
});

it('lets only the school delete a file', function (Closure $qui): void {
    $this->actingAs($qui($this->doctorant, $this->equipe));

    $this->deleteJson(route('doctorants.destroy', $this->doctorant))->assertForbidden();
    $this->postJson(route('doctorants.supprimer-lot'), ['ids' => [$this->doctorant->uuid]])->assertForbidden();
    expect($this->doctorant->fresh())->not->toBeNull();
})->with([
    'un membre de son équipe' => fn (Doctorant $d, EquipeAccueil $equipe) => User::factory()->membreEad($equipe)->create(),
    'le doctorant lui-même' => fn (Doctorant $d) => $d->user,
    'un autre doctorant' => fn () => Doctorant::factory()->create()->user,
]);
