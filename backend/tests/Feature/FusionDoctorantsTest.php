<?php

use App\Enums\StatutAnomalie;
use App\Enums\TypeAnomalie;
use App\Models\AnneeUniversitaire;
use App\Models\Anomalie;
use App\Models\Doctorant;
use App\Models\FraisDoctorant;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\Paiement;
use App\Models\Passage;
use App\Models\PieceJointe;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use App\Models\User;

/**
 * Deux dossiers de la même personne (même CIN) et leur anomalie de doublon.
 *
 * @return array{0: Doctorant, 1: Doctorant, 2: Anomalie}
 */
function doublon(array $premier = [], array $second = []): array
{
    $a = Doctorant::factory()->create(['numero_piece' => '401011012345', 'nom' => 'BEZARA', 'prenoms' => 'Roussel Forent', 'matricule' => '128-26', ...$premier]);
    $b = Doctorant::factory()->create(['numero_piece' => '401011012345', 'nom' => 'BEZARA', 'prenoms' => 'Roussel Florent', 'matricule' => '269-26', ...$second]);

    return [$a, $b, Anomalie::query()->where('type', TypeAnomalie::DoublonProbable)->sole()];
}

it('compares two files and tells which one can be kept', function (): void {
    [$a, $b, $anomalie] = doublon();
    Paiement::factory()->for($a)->create();
    $b->user->forceFill(['derniere_connexion_le' => now()])->save();

    $reponse = $this->actingAs(superAdmin())->getJson(route('anomalies.fusion', $anomalie))->assertOk();

    expect($reponse->json('data.gardable'))->toBe([$a->uuid])
        ->and($reponse->json('data.refus'))->toBeNull()
        ->and($reponse->json('data.connexion'))->toBe([$a->uuid => false, $b->uuid => true])
        ->and(collect($reponse->json('data.champs'))->pluck('champ')->all())->toContain('prenoms', 'matricule', 'email')
        ->and(collect($reponse->json('data.champs'))->firstWhere('champ', 'prenoms'))->toBe(['champ' => 'prenoms', 'libelle' => 'Prénoms', 'a' => 'Roussel Forent', 'b' => 'Roussel Florent']);
});

it('merges two files of the same person', function (): void {
    $admin = superAdmin();
    [$garde, $absorbe, $anomalie] = doublon();
    $courante = AnneeUniversitaire::factory()->rentree(2025)->courante()->create();
    $passee = AnneeUniversitaire::factory()->rentree(2024)->create();
    Inscription::factory()->for($garde)->for($courante, 'anneeUniversitaire')->create();
    $ancienne = Inscription::factory()->for($absorbe)->for($passee, 'anneeUniversitaire')->create();
    $frais = FraisDoctorant::factory()->for($absorbe)->create(['inscription_id' => $ancienne->id, 'montant_paye' => 0]);
    $passage = Passage::factory()->for($absorbe)->create();
    $pv = ProcesVerbal::factory()->pour($passage)->create();
    $piece = PieceJointe::factory()->for($absorbe)->create();
    $membre = MembreEquipe::factory()->create();
    $absorbe->commissionLecture()->attach($membre);
    $absorbe->comiteSuivi()->attach($membre, ['ordre' => 1]);
    $compteAbsorbe = $absorbe->user;

    $this->actingAs($admin)->postJson(route('anomalies.fusionner', $anomalie), [
        'garder' => $garde->uuid,
        'choix' => ['prenoms' => 'absorbe', 'matricule' => 'absorbe'],
    ])->assertOk()->assertJsonPath('data.id', $garde->uuid);

    expect(Doctorant::query()->find($absorbe->id))->toBeNull()
        ->and(User::query()->find($compteAbsorbe->id))->toBeNull()
        ->and($garde->fresh())->prenoms->toBe('Roussel Florent')->matricule->toBe('269-26')
        ->and($ancienne->fresh()->doctorant_id)->toBe($garde->id)
        ->and($frais->fresh()->doctorant_id)->toBe($garde->id)
        ->and($passage->fresh()->doctorant_id)->toBe($garde->id)
        ->and($pv->fresh()->doctorant_id)->toBe($garde->id)
        ->and($piece->fresh()->doctorant_id)->toBe($garde->id)
        ->and($garde->commissionLecture()->pluck('membres_equipe.id')->all())->toBe([$membre->id])
        ->and($garde->comiteSuivi()->pluck('membres_equipe.id')->all())->toBe([$membre->id]);
});

it('keeps the e-mail of the absorbed file without breaking uniqueness', function (): void {
    [$garde, $absorbe, $anomalie] = doublon();
    $absorbe->user->update(['email' => 'florent@exemple.mg', 'telephone' => '+261340000009']);

    $this->actingAs(superAdmin())->postJson(route('anomalies.fusionner', $anomalie), [
        'garder' => $garde->uuid,
        'choix' => ['email' => 'absorbe', 'telephone' => 'absorbe'],
    ])->assertOk();

    expect($garde->user->fresh())->email->toBe('florent@exemple.mg')->telephone->toBe('+261340000009');
});

it('refuses when both files have payments or acts', function (): void {
    [$a, $b, $anomalie] = doublon();
    Paiement::factory()->for($a)->create();
    Paiement::factory()->for($b)->create();

    $this->actingAs(superAdmin())->getJson(route('anomalies.fusion', $anomalie))
        ->assertJsonPath('data.refus', 'Les deux dossiers ont des paiements ou des actes délivrés : la fusion n\'est pas possible.');
    $this->actingAs(superAdmin())->postJson(route('anomalies.fusionner', $anomalie), ['garder' => $a->uuid])->assertUnprocessable();

    expect(Doctorant::query()->count())->toBe(2);
});

it('refuses to absorb the file that has payments', function (): void {
    [$a, $b, $anomalie] = doublon();
    Paiement::factory()->for($a)->create();

    $this->actingAs(superAdmin())->postJson(route('anomalies.fusionner', $anomalie), ['garder' => $b->uuid])
        ->assertUnprocessable()->assertJsonValidationErrors(['garder']);

    expect(Doctorant::query()->count())->toBe(2);
});

it('refuses when both files are in the same session', function (): void {
    [$a, $b, $anomalie] = doublon();
    $seance = Seance::factory()->create();
    Passage::factory()->for($seance)->for($a)->entre('2026-12-20 08:00', '2026-12-20 08:30')->create(['ordre' => 1]);
    Passage::factory()->for($seance)->for($b)->entre('2026-12-20 08:30', '2026-12-20 09:00')->create(['ordre' => 2]);

    $this->actingAs(superAdmin())->postJson(route('anomalies.fusionner', $anomalie), ['garder' => $a->uuid])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Les deux dossiers sont programmés dans la même séance : retirez l\'un des passages avant de fusionner.');
});

it('drops the absorbed inscription of a year already held by the kept file', function (): void {
    [$garde, $absorbe, $anomalie] = doublon();
    $annee = AnneeUniversitaire::factory()->rentree(2025)->courante()->create();
    $gardee = Inscription::factory()->for($garde)->for($annee, 'anneeUniversitaire')->create();
    $doublee = Inscription::factory()->for($absorbe)->for($annee, 'anneeUniversitaire')->create();
    $fraisDouble = FraisDoctorant::factory()->for($absorbe)->create(['inscription_id' => $doublee->id, 'montant_paye' => 0]);

    $this->actingAs(superAdmin())->postJson(route('anomalies.fusionner', $anomalie), ['garder' => $garde->uuid])->assertOk();

    expect(Inscription::query()->find($doublee->id))->toBeNull()
        ->and(FraisDoctorant::query()->find($fraisDouble->id))->toBeNull()
        ->and($garde->inscriptions()->pluck('id')->all())->toBe([$gardee->id]);
});

it('resolves the duplicate anomaly and removes the absorbed anomalies', function (): void {
    $admin = superAdmin();
    [$garde, $absorbe, $anomalie] = doublon([], ['prenoms' => null]);
    $anomalieAbsorbe = Anomalie::query()->where('doctorant_id', $absorbe->id)->where('type', TypeAnomalie::PrenomManquant)->sole();
    $emailAbsorbe = $absorbe->user->email;

    $this->actingAs($admin)->postJson(route('anomalies.fusionner', $anomalie), ['garder' => $garde->uuid])->assertOk();

    expect($anomalie->fresh())
        ->statut->toBe(StatutAnomalie::Reparee)
        ->action->toBe('fusion')
        ->doctorant_id->toBe($garde->id)
        ->doctorant_lie_id->toBeNull()
        ->traitee_par->toBe($admin->id)
        ->and($anomalie->fresh()->avant)->toMatchArray(['nom' => 'BEZARA', 'prenoms' => null, 'matricule' => '269-26', 'email' => $emailAbsorbe])
        ->and(Anomalie::query()->find($anomalieAbsorbe->id))->toBeNull();
});

it('forbids the merge to team members and students', function (): void {
    [$a, $b, $anomalie] = doublon();

    foreach ([User::factory()->membreEad($a->equipeAccueil)->create(), $a->user] as $utilisateur) {
        $this->actingAs($utilisateur)->getJson(route('anomalies.fusion', $anomalie))->assertForbidden();
        $this->actingAs($utilisateur)->postJson(route('anomalies.fusionner', $anomalie), ['garder' => $a->uuid])->assertForbidden();
    }

    expect(Doctorant::query()->count())->toBe(2);
});
