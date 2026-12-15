<?php

use App\Enums\NiveauDoctorat;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\FraisDoctorant;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\ConvocationIntervenant;
use App\Notifications\ConvocationPassage;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->annee = anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
});

function doctorantSeance(EquipeAccueil $equipe, string $nom, string $niveau = 'D2'): Doctorant
{
    $doctorant = Doctorant::factory()->dansEquipe($equipe)->create(['nom' => $nom]);
    Inscription::factory()->for($doctorant)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::from($niveau))->create();

    return $doctorant;
}

function seanceLe(string $date = '2026-12-10', array $valeurs = []): Seance
{
    return Seance::factory()->create(['date' => $date, 'heure_debut' => '08:00', 'duree_passage' => 30, ...$valeurs]);
}

it('creates a session and lists it for the school', function (): void {
    $id = $this->actingAs($this->admin)->postJson(route('seances.store'), [
        'type' => 'seminaire', 'titre' => 'Séminaire doctoral de décembre', 'lieu' => 'Amphi A', 'date' => now()->addDays(10)->toDateString(),
        'heure_debut' => '08:00', 'duree_passage' => 20, 'pause' => 5, 'exige_paiement_solde' => true,
    ])->assertCreated()->assertJsonPath('data.type_libelle', 'Séminaire doctoral')->assertJsonPath('data.statut', 'brouillon')->json('data.id');

    $this->actingAs($this->admin)->getJson(route('seances.index'))->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.passages_count', 0);
    $this->actingAs($this->admin)->postJson(route('seances.store'), ['type' => 'fete', 'titre' => '', 'date' => 'demain', 'heure_debut' => '8h', 'duree_passage' => 2])
        ->assertJsonValidationErrors(['type', 'titre', 'date', 'heure_debut', 'duree_passage']);
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->postJson(route('seances.store'), [])->assertForbidden();
});

it('counts the sessions of each period and what the school still has to do, and filters on it', function (): void {
    $this->travelTo('2026-12-01 09:00');
    $vide = seanceLe('2026-12-10', ['titre' => 'Vide']);
    $aConvoquer = seanceLe('2026-12-11', ['titre' => 'A convoquer', 'type' => 'autre']);
    Passage::factory()->for($aConvoquer)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-11 08:00', '2026-12-11 08:30')->create();
    $convoquee = seanceLe('2026-12-12', ['titre' => 'Convoquee', 'statut' => 'publiee']);
    Passage::factory()->for($convoquee)->for(doctorantSeance($this->equipe, 'Zafy'))->entre('2026-12-12 08:00', '2026-12-12 08:30')->create();
    seanceLe('2026-12-13', ['statut' => 'annulee']);
    seanceLe('2026-11-20');

    $this->actingAs($this->admin)->getJson(route('seances.index'))->assertOk()
        ->assertJsonPath('compteurs', ['a_venir' => 4, 'passees' => 1, 'sans_passage' => 1, 'a_convoquer' => 1]);
    $this->actingAs($this->admin)->getJson(route('seances.index', ['etat' => 'sans_passage']))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $vide->id);
    $this->actingAs($this->admin)->getJson(route('seances.index', ['etat' => 'a_convoquer']))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $aConvoquer->id);
    $this->actingAs($this->admin)->getJson(route('seances.index', ['type' => 'autre']))->assertJsonPath('compteurs.a_venir', 1)->assertJsonPath('compteurs.a_convoquer', 1);
    $this->actingAs($this->admin)->getJson(route('seances.index', ['etat' => 'inconnu']))->assertJsonCount(4, 'data');

    $membre = User::factory()->membreEad($this->equipe)->create();
    $this->actingAs($membre)->getJson(route('seances.index', ['etat' => 'sans_passage']))->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('compteurs', ['a_venir' => 2, 'passees' => 0]);
});

it('lists candidates by level and team and refuses those who have not paid everything when required', function (): void {
    $seance = seanceLe(valeurs: ['exige_paiement_solde' => true]);
    $solde = doctorantSeance($this->equipe, 'Solde', 'D1');
    $doit = doctorantSeance($this->equipe, 'Doit', 'D1');
    FraisDoctorant::factory()->for($doit)->create(['montant' => 700_000, 'montant_paye' => 200_000]);
    doctorantSeance(EquipeAccueil::factory()->create(), 'Ailleurs', 'D1');
    doctorantSeance($this->equipe, 'Troisieme', 'D3');

    $candidats = $this->actingAs($this->admin)->getJson(route('seances.candidats', [$seance, 'niveau' => 'D1', 'equipe' => $this->equipe->id]))->assertOk()->json('data');
    expect(collect($candidats)->pluck('nom_complet')->all())->toBe(['DOIT '.$doit->prenoms, 'SOLDE '.$solde->prenoms])
        ->and($candidats[0]['raison'])->toContain('Paiement non soldé : reste 500')
        ->and($candidats[1]['raison'])->toBeNull();

    $reponse = $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$solde->uuid, $doit->uuid]])->assertOk();
    expect($reponse->json('ajoutes'))->toBe(1)->and($reponse->json('refuses.0.raison'))->toContain('Paiement non soldé');

    $seance->update(['exige_paiement_solde' => false]);
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$doit->uuid, $solde->uuid]])
        ->assertJsonPath('ajoutes', 1)->assertJsonPath('refuses.0.raison', 'Déjà programmé dans cette séance.');
});

it('schedules passages one after another with the pause, then recalculates them', function (): void {
    $seance = seanceLe(valeurs: ['duree_passage' => 20, 'pause' => 10]);
    $a = doctorantSeance($this->equipe, 'Aaa');
    $b = doctorantSeance($this->equipe, 'Bbb');
    $c = doctorantSeance($this->equipe, 'Ccc');

    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$a->uuid, $b->uuid, $c->uuid]])
        ->assertJsonPath('data.passages.*.heure_debut', ['08:00', '08:30', '09:00'])
        ->assertJsonPath('data.passages.2.heure_fin', '09:20')
        ->assertJsonPath('data.heure_fin', '09:20');

    $ids = $seance->passages()->pluck('id')->all();
    $this->actingAs($this->admin)->postJson(route('seances.replanifier', $seance), ['ordre' => array_reverse($ids)])
        ->assertOk()->assertJsonPath('data.passages.0.doctorant.nom_complet', fn (string $nom) => str_starts_with($nom, 'CCC'));

    $this->actingAs($this->admin)->putJson(route('seances.update', $seance), [...$seance->only(['type', 'titre']), 'type' => 'seminaire', 'date' => '2026-12-11', 'heure_debut' => '14:00', 'duree_passage' => 20, 'pause' => 0])
        ->assertOk()->assertJsonPath('data.passages.*.debut', ['2026-12-11T14:00', '2026-12-11T14:20', '2026-12-11T14:40']);
});

it('says plainly that a chosen passage no longer exists, and assigns nobody', function (): void {
    $seance = seanceLe();
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $membre = MembreEquipe::factory()->for($this->equipe)->create();
    $supprime = $passage->id;
    $passage->delete();

    $this->actingAs($this->admin)->postJson(route('seances.affecter', $seance), ['passages' => [$supprime], 'membres' => [$membre->id], 'role' => 'moderateur'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Ce passage n\'est plus dans la séance (retiré entre-temps) : la page est rechargée.');
    expect($membre->passages()->count())->toBe(0);
});

it('adds a moderator typed freely to the team members and assigns them', function (): void {
    $seance = seanceLe();
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $connu = MembreEquipe::factory()->for($this->equipe)->create();

    $this->actingAs($this->admin)->postJson(route('seances.affecter', $seance), [
        'passages' => [$passage->id],
        'membres' => [$connu->id],
        'nouveau' => ['titre' => 'Dr', 'nom' => '  RAZAFY   Hery ', 'email' => 'Hery.Razafy@Exemple.MG', 'equipe_accueil_id' => $this->equipe->id],
        'role' => 'moderateur',
    ])->assertOk()->assertJsonPath('message', fn (string $texte) => str_contains($texte, 'Dr RAZAFY Hery figure maintenant parmi les membres d\'équipe (EAD 1)'));

    $nouveau = MembreEquipe::query()->where('email', 'hery.razafy@exemple.mg')->sole();
    expect($nouveau->only(['titre', 'nom', 'equipe_accueil_id']))->toBe(['titre' => 'Dr', 'nom' => 'RAZAFY Hery', 'equipe_accueil_id' => $this->equipe->id])
        ->and($nouveau->fonction->value)->toBe('membre')
        ->and($passage->intervenants()->pluck('membres_equipe.id')->sort()->values()->all())->toBe([$connu->id, $nouveau->id]);
});

it('reuses the known person when the typed e-mail already exists', function (): void {
    $seance = seanceLe();
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $connu = MembreEquipe::factory()->for($this->equipe)->create(['email' => 'pr.rakoto@exemple.mg']);

    $this->actingAs($this->admin)->postJson(route('seances.affecter', $seance), [
        'passages' => [$passage->id],
        'nouveau' => ['titre' => 'Pr', 'nom' => 'RAKOTO', 'email' => 'PR.Rakoto@exemple.mg', 'equipe_accueil_id' => $this->equipe->id],
        'role' => 'moderateur',
    ])->assertOk();

    expect(MembreEquipe::query()->count())->toBe(1)
        ->and($passage->intervenants()->pluck('membres_equipe.id')->all())->toBe([$connu->id]);
});

it('creates nobody when the typed person cannot be assigned', function (): void {
    $seance = seanceLe();
    $a = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $b = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Zafy'))->entre('2026-12-10 08:15', '2026-12-10 08:45')->create();

    $this->actingAs($this->admin)->postJson(route('seances.affecter', $seance), [
        'passages' => [$a->id, $b->id],
        'nouveau' => ['titre' => 'Dr', 'nom' => 'RAZAFY Hery', 'email' => 'hery@exemple.mg', 'equipe_accueil_id' => $this->equipe->id],
        'role' => 'moderateur',
    ])->assertUnprocessable()->assertJsonPath('conflits.0', fn (string $texte) => str_contains($texte, 'Dr RAZAFY Hery ne peut pas être à deux passages'));

    expect(MembreEquipe::query()->count())->toBe(0);
});

it('rejects an incomplete free entry', function (array $nouveau, string $champ): void {
    $seance = seanceLe();
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $valide = ['titre' => 'Dr', 'nom' => 'RAZAFY Hery', 'email' => 'hery@exemple.mg', 'equipe_accueil_id' => $this->equipe->id];

    $this->actingAs($this->admin)->postJson(route('seances.affecter', $seance), ['passages' => [$passage->id], 'nouveau' => [...$valide, ...$nouveau], 'role' => 'moderateur'])
        ->assertUnprocessable()->assertJsonValidationErrors("nouveau.{$champ}");

    expect(MembreEquipe::query()->count())->toBe(0);
})->with([
    'sans grade' => [['titre' => ''], 'titre'],
    'sans nom' => [['nom' => '  '], 'nom'],
    'sans e-mail' => [['email' => ''], 'email'],
    'e-mail faux' => [['email' => 'hery'], 'email'],
    'équipe inconnue' => [['equipe_accueil_id' => 999], 'equipe_accueil_id'],
]);

it('forbids anyone but the school from adding a moderator freely', function (string $role): void {
    $seance = seanceLe();
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();

    $this->actingAs(User::factory()->{$role}()->create())->postJson(route('seances.affecter', $seance), [
        'passages' => [$passage->id],
        'nouveau' => ['titre' => 'Dr', 'nom' => 'RAZAFY Hery', 'email' => 'hery@exemple.mg', 'equipe_accueil_id' => $this->equipe->id],
        'role' => 'moderateur',
    ])->assertForbidden();

    expect(MembreEquipe::query()->count())->toBe(0);
})->with(['membreEad', 'doctorant']);

it('never books a moderator or jury member twice at the same time, even in another session', function (): void {
    $membre = MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RAKOTO Eliot', 'titre' => 'Pr']);
    $autre = MembreEquipe::factory()->for($this->equipe)->create();
    $seance = seanceLe();
    $ailleurs = seanceLe(valeurs: ['titre' => 'État d\'avancement EAD 1', 'type' => 'etat_avancement']);
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $suivant = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Zafy'))->entre('2026-12-10 08:30', '2026-12-10 09:00')->create();
    $occupant = Passage::factory()->for($ailleurs)->for(doctorantSeance($this->equipe, 'Bema'))->entre('2026-12-10 08:15', '2026-12-10 08:45')->create();
    $occupant->intervenants()->attach($membre->id, ['role' => 'jury']);

    $disponibilites = collect($this->actingAs($this->admin)->getJson(route('seances.disponibilites', [$seance, 'passages' => [$passage->id]]))->assertOk()->json('data'))->keyBy('id');
    expect($disponibilites[$membre->id]['occupations'][0])->toContain("État d'avancement EAD 1, 10/12 de 08:15 à 08:45")
        ->and($disponibilites[$autre->id]['occupations'])->toBe([]);

    $this->actingAs($this->admin)->postJson(route('seances.affecter', $seance), ['passages' => [$passage->id, $suivant->id], 'membres' => [$membre->id, $autre->id], 'role' => 'moderateur'])
        ->assertUnprocessable()->assertJsonPath('conflits.0', fn (string $texte) => str_contains($texte, 'Pr RAKOTO Eliot est déjà pris'));
    expect($passage->intervenants()->count())->toBe(0);

    $this->actingAs($this->admin)->postJson(route('seances.affecter', $seance), ['passages' => [$passage->id, $suivant->id], 'membres' => [$autre->id], 'role' => 'moderateur'])
        ->assertOk()->assertJsonPath('data.passages.0.intervenants.0.role_libelle', 'Modérateur');

    $ailleurs->update(['statut' => 'annulee']);
    $this->actingAs($this->admin)->postJson(route('seances.affecter', $seance), ['passages' => [$passage->id], 'membres' => [$membre->id], 'role' => 'moderateur'])->assertOk();

    $this->actingAs($this->admin)->deleteJson(route('passages.retirer-intervenant', [$passage, $membre]))->assertOk();
    expect($passage->intervenants()->pluck('membres_equipe.id')->all())->toBe([$autre->id]);
});

it('refuses to move a passage onto a slot where its moderator or student is busy', function (): void {
    $membre = MembreEquipe::factory()->for($this->equipe)->create();
    $seance = seanceLe();
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $passage->intervenants()->attach($membre->id, ['role' => 'moderateur']);
    $autre = Passage::factory()->for(seanceLe())->for(doctorantSeance($this->equipe, 'Zafy'))->entre('2026-12-10 10:00', '2026-12-10 10:30')->create();
    $autre->intervenants()->attach($membre->id, ['role' => 'jury']);

    $this->actingAs($this->admin)->putJson(route('passages.update', $passage), ['heure_debut' => '10:15', 'duree' => 30])->assertUnprocessable()->assertJsonValidationErrors('heure_debut');
    $this->actingAs($this->admin)->putJson(route('passages.update', $passage), ['heure_debut' => '11:00', 'duree' => 45, 'sujet' => 'Plantes du Boeny'])
        ->assertOk()->assertJsonPath('data.passages.0.heure_fin', '11:45')->assertJsonPath('data.passages.0.sujet', 'PLANTES DU BOENY');
});

it('sends the convocations to students and to moderators and jury, by e-mail and in the platform', function (): void {
    Notification::fake();
    $seance = seanceLe();
    $doctorant = doctorantSeance($this->equipe, 'Rabe');
    $passage = Passage::factory()->for($seance)->for($doctorant)->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $avecCompte = MembreEquipe::factory()->for($this->equipe)->create(['email' => 'membre@edgvm.mg']);
    $compte = User::factory()->membreEad($this->equipe)->create(['email' => 'membre@edgvm.mg']);
    $sansCompte = MembreEquipe::factory()->for($this->equipe)->create(['email' => 'externe@exemple.mg']);
    $sansEmail = MembreEquipe::factory()->for($this->equipe)->create(['email' => null, 'nom' => 'SANS Courriel', 'titre' => 'Dr']);
    $passage->intervenants()->attach([$avecCompte->id => ['role' => 'moderateur'], $sansCompte->id => ['role' => 'jury'], $sansEmail->id => ['role' => 'jury']]);

    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seance), ['intervenants' => true])
        ->assertOk()->assertJsonPath('sans_email', ['Dr SANS Courriel'])->assertJsonPath('data.statut', 'publiee');

    Notification::assertSentTo($doctorant->user, ConvocationPassage::class, function (ConvocationPassage $n) use ($doctorant): bool {
        $donnees = $n->toArray($doctorant->user);

        return str_contains($donnees['message'], 'de 08:00 à 08:30') && str_contains($donnees['message'], 'Modération') && $donnees['lien'] === '/seances/'.$n->passage->seance_id;
    });
    Notification::assertSentTo($compte, ConvocationIntervenant::class, fn (ConvocationIntervenant $n, array $canaux) => $canaux === ['database', 'mail']);
    Notification::assertSentOnDemand(ConvocationIntervenant::class, function (ConvocationIntervenant $n, array $canaux, AnonymousNotifiable $dest): bool {
        $html = (string) $n->toMail($dest)->render();

        return $dest->routes['mail'] === 'externe@exemple.mg' && $canaux === ['mail'] && str_contains($html, '>Niveau<') && str_contains($html, '>D2<');
    });
    expect($passage->fresh()->convoque_le)->not->toBeNull();

    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seance), ['nouveaux' => true])->assertUnprocessable();
    $this->actingAs($this->admin)->deleteJson(route('seances.destroy', $seance))->assertStatus(409);
    $this->actingAs($this->admin)->postJson(route('seances.annuler', $seance))->assertOk()->assertJsonPath('data.statut', 'annulee');
});

it('convenes the students alone by default, whether the moderators have an e-mail or not', function (): void {
    Notification::fake();
    $seance = seanceLe();
    $doctorant = doctorantSeance($this->equipe, 'Rabe');
    $passage = Passage::factory()->for($seance)->for($doctorant)->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $passage->intervenants()->attach([
        MembreEquipe::factory()->create(['email' => null])->id => ['role' => 'moderateur'],
        MembreEquipe::factory()->create(['email' => 'moderateur@exemple.mg'])->id => ['role' => 'moderateur'],
    ]);

    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seance))->assertOk()
        ->assertJsonPath('message', 'Programme détaillé envoyé à 1 doctorant(s), chacun avec son programme et le programme complet en PDF.')
        ->assertJsonPath('sans_email', [])
        ->assertJsonPath('data.passages.0.convocation', 'a_jour');

    Notification::assertSentTo($doctorant->user, ConvocationPassage::class);
    Notification::assertSentOnDemandTimes(ConvocationIntervenant::class, 0);
    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seance), ['mode' => 'tous', 'intervenants' => 'peut-être'])->assertJsonValidationErrors('intervenants');
});

it('shows a student only their own passage, and a team member those of their students', function (): void {
    $this->travelTo('2026-12-01 09:00');
    $seance = seanceLe();
    $rabe = doctorantSeance($this->equipe, 'Rabe');
    $zafy = doctorantSeance(EquipeAccueil::factory()->create(), 'Zafy');
    Passage::factory()->for($seance)->for($rabe)->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    Passage::factory()->for($seance)->for($zafy)->entre('2026-12-10 08:30', '2026-12-10 09:00')->create();

    $this->actingAs($rabe->user)->getJson(route('seances.show', $seance))->assertOk()->assertJsonCount(1, 'data.passages')->assertJsonPath('data.passages.0.doctorant.id', $rabe->uuid);
    $this->actingAs($rabe->user)->getJson(route('seances.index'))->assertJsonCount(1, 'data');
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->getJson(route('seances.show', $seance))->assertOk()->assertJsonCount(1, 'data.passages');
    $this->actingAs(Doctorant::factory()->create()->user)->getJson(route('seances.show', $seance))->assertForbidden();
    $this->actingAs($rabe->user)->postJson(route('seances.passages', $seance), ['doctorants' => [$rabe->uuid]])->assertForbidden();
});

it('gives a student the time of their own passage in the list, never those of the others', function (): void {
    $this->travelTo('2026-12-01 09:00');
    $seance = seanceLe();
    $rabe = doctorantSeance($this->equipe, 'Rabe');
    Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Zafy'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    Passage::factory()->for($seance)->for($rabe)->entre('2026-12-10 08:30', '2026-12-10 09:00')->create();

    $this->actingAs($rabe->user)->getJson(route('seances.index'))->assertOk()
        ->assertJsonCount(1, 'data.0.passages')
        ->assertJsonPath('data.0.passages.0.doctorant.id', $rabe->uuid)
        ->assertJsonPath('data.0.passages.0.heure_debut', '08:30');
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->getJson(route('seances.index'))->assertOk()->assertJsonMissingPath('data.0.passages');
});

it('sends only what is needed: never sent, or changed since, and also one passage or a selection', function (): void {
    Notification::fake();
    $seance = seanceLe();
    $moderateur = MembreEquipe::factory()->for($this->equipe)->create(['email' => 'moderateur@exemple.mg']);
    $jury = MembreEquipe::factory()->for($this->equipe)->create(['email' => 'jury@exemple.mg']);
    [$a, $b, $c] = collect(['Aaa', 'Bbb', 'Ccc'])->map(fn (string $nom, int $i) => Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, $nom))
        ->entre(sprintf('2026-12-10 %02d:00', 8 + $i), sprintf('2026-12-10 %02d:30', 8 + $i))->create())->all();
    foreach ([$a, $b, $c] as $passage) {
        $passage->intervenants()->attach($moderateur->id, ['role' => 'moderateur']);
    }

    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seance), ['mode' => 'passages', 'passages' => [$a->id], 'intervenants' => true])
        ->assertOk()->assertJsonPath('envoyes', 1)
        ->assertJsonPath('data.passages.0.convocation', 'a_jour')->assertJsonPath('data.passages.1.convocation', 'jamais');
    Notification::assertSentTo($a->doctorant->user, ConvocationPassage::class);
    Notification::assertNotSentTo($b->doctorant->user, ConvocationPassage::class);
    Notification::assertSentOnDemand(ConvocationIntervenant::class, fn (ConvocationIntervenant $n) => $n->passages->count() === 3);

    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seance))->assertOk()->assertJsonPath('envoyes', 2);
    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seance))->assertUnprocessable()->assertJsonPath('message', 'Tout le monde a déjà reçu une convocation à jour.');

    Notification::fake();
    $this->actingAs($this->admin)->putJson(route('passages.update', $b), ['heure_debut' => '11:00', 'duree' => 30])->assertOk();
    $this->actingAs($this->admin)->postJson(route('seances.affecter', $seance), ['passages' => [$c->id], 'membres' => [$jury->id], 'role' => 'moderateur'])
        ->assertJsonPath('data.passages.1.convocation', 'modifiee');
    expect($a->fresh()->etatConvocation())->toBe('a_jour');

    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seance), ['mode' => 'intelligent'])->assertOk()->assertJsonPath('envoyes', 2);
    Notification::assertNotSentTo($a->doctorant->user, ConvocationPassage::class);
    Notification::assertSentTo($b->doctorant->user, ConvocationPassage::class);
    Notification::assertSentTo($c->doctorant->user, ConvocationPassage::class);

    $seance->update(['lieu' => 'Salle B']);
    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seance), ['mode' => 'tous'])->assertOk()->assertJsonPath('envoyes', 3);
});

it('only asks for moderators in a communication session, keeps the whole jury for a defence', function (string $type, array $roles, string $refuse): void {
    $seance = seanceLe(valeurs: ['type' => $type]);
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $membre = MembreEquipe::factory()->for($this->equipe)->create();

    $this->actingAs($this->admin)->getJson(route('seances.show', $seance))->assertOk()->assertJsonPath('data.roles.*.valeur', $roles);
    $this->actingAs($this->admin)->postJson(route('seances.affecter', $seance), ['passages' => [$passage->id], 'membres' => [$membre->id], 'role' => $refuse])
        ->assertUnprocessable()->assertJsonValidationErrors('role');
    expect($passage->intervenants()->count())->toBe(0);
})->with([
    'séminaire' => ['seminaire', ['moderateur'], 'jury'],
    'présentation de projet' => ['presentation_projet', ['moderateur'], 'jury'],
    'soutenance' => ['soutenance', ['president', 'rapporteur_interne', 'rapporteur_externe', 'rapporteur', 'examinateur', 'directeur', 'co_directeur', 'co_encadrant'], 'moderateur'],
]);

it('lists the people of a team, or only those from outside the university', function (): void {
    $seance = seanceLe(valeurs: ['type' => 'soutenance']);
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 09:00')->create();
    $interne = MembreEquipe::factory()->for($this->equipe)->create();
    $autreEquipe = MembreEquipe::factory()->for(EquipeAccueil::factory()->create())->create();
    $exterieur = MembreEquipe::factory()->create(['equipe_accueil_id' => null]);
    $ids = fn (array $filtre) => collect($this->actingAs($this->admin)->getJson(route('seances.disponibilites', [$seance, 'passages' => [$passage->id], ...$filtre]))->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

    expect($ids([]))->toBe(collect([$interne->id, $autreEquipe->id, $exterieur->id])->sort()->values()->all())
        ->and($ids(['equipe' => $this->equipe->id]))->toBe([$interne->id])
        ->and($ids(['equipe' => 'exterieurs']))->toBe([$exterieur->id]);
    $this->actingAs(User::factory()->membreEad()->create())->getJson(route('seances.disponibilites', [$seance, 'passages' => [$passage->id], 'equipe' => 'exterieurs']))->assertForbidden();
});

it('replaces a moderator by another one on one passage or on all their passages, keeping the role', function (): void {
    $ancien = MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RAKOTO Eliot', 'titre' => 'Pr']);
    $nouveau = MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RABE Lova', 'titre' => 'Dr']);
    $reste = MembreEquipe::factory()->for($this->equipe)->create();
    $seance = seanceLe();
    $premier = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $second = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Zafy'))->entre('2026-12-10 08:30', '2026-12-10 09:00')->create();
    $troisieme = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Bema'))->entre('2026-12-10 09:00', '2026-12-10 09:30')->create();
    foreach ([$premier, $second, $troisieme] as $passage) {
        $passage->intervenants()->attach([$ancien->id => ['role' => 'moderateur'], $reste->id => ['role' => 'moderateur']]);
    }

    $this->actingAs($this->admin)->postJson(route('seances.remplacer', $seance), ['ancien' => $ancien->id, 'membre' => $nouveau->id, 'passages' => [$premier->id]])
        ->assertOk()->assertJsonPath('message', 'Dr RABE Lova remplace Pr RAKOTO Eliot sur 1 passage.');
    expect($premier->intervenants()->pluck('membres_equipe.id')->all())->toEqualCanonicalizing([$reste->id, $nouveau->id])
        ->and($second->intervenants()->whereKey($ancien->id)->exists())->toBeTrue();

    $this->actingAs($this->admin)->postJson(route('seances.remplacer', $seance), ['ancien' => $ancien->id, 'membre' => $nouveau->id, 'passages' => [$second->id, $troisieme->id]])
        ->assertOk()->assertJsonPath('data.passages.2.intervenants.1.role', 'moderateur');
    expect(DB::table('intervenants_passage')->where('membre_equipe_id', $ancien->id)->count())->toBe(0)
        ->and(DB::table('intervenants_passage')->where('membre_equipe_id', $nouveau->id)->where('role', 'moderateur')->count())->toBe(3);
});

it('only removes the former moderator where the replacement already moderates', function (): void {
    $ancien = MembreEquipe::factory()->for($this->equipe)->create();
    $nouveau = MembreEquipe::factory()->for($this->equipe)->create();
    $seance = seanceLe();
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $passage->intervenants()->attach([$ancien->id => ['role' => 'moderateur'], $nouveau->id => ['role' => 'moderateur']]);

    $this->actingAs($this->admin)->postJson(route('seances.remplacer', $seance), ['ancien' => $ancien->id, 'membre' => $nouveau->id, 'passages' => [$passage->id]])->assertOk();

    expect($passage->intervenants()->pluck('membres_equipe.id')->all())->toBe([$nouveau->id]);
});

it('gives the jury role of the former member to the replacement in a defence', function (): void {
    $ancien = MembreEquipe::factory()->for($this->equipe)->create();
    $nouveau = MembreEquipe::factory()->for($this->equipe)->create();
    $seance = seanceLe(valeurs: ['type' => 'soutenance']);
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 09:00')->create();
    $passage->intervenants()->attach($ancien->id, ['role' => 'president']);

    $this->actingAs($this->admin)->postJson(route('seances.remplacer', $seance), ['ancien' => $ancien->id, 'membre' => $nouveau->id, 'passages' => [$passage->id]])->assertOk();

    expect($passage->intervenants()->first())->id->toBe($nouveau->id)->pivot->role->toBe('president');
});

it('changes nothing when the replacement is busy at one of the times', function (): void {
    $ancien = MembreEquipe::factory()->for($this->equipe)->create();
    $nouveau = MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RABE Lova', 'titre' => 'Dr']);
    $seance = seanceLe();
    $premier = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $second = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Zafy'))->entre('2026-12-10 08:30', '2026-12-10 09:00')->create();
    $premier->intervenants()->attach($ancien->id, ['role' => 'moderateur']);
    $second->intervenants()->attach($ancien->id, ['role' => 'moderateur']);
    $ailleurs = Passage::factory()->for(seanceLe(valeurs: ['titre' => 'État d\'avancement EAD 1']))->for(doctorantSeance($this->equipe, 'Bema'))->entre('2026-12-10 08:40', '2026-12-10 09:10')->create();
    $ailleurs->intervenants()->attach($nouveau->id, ['role' => 'moderateur']);

    $this->actingAs($this->admin)->postJson(route('seances.remplacer', $seance), ['ancien' => $ancien->id, 'membre' => $nouveau->id, 'passages' => [$premier->id, $second->id]])
        ->assertUnprocessable()->assertJsonPath('conflits.0', fn (string $texte) => str_contains($texte, 'Dr RABE Lova est déjà pris'));

    expect($premier->intervenants()->pluck('membres_equipe.id')->all())->toBe([$ancien->id])
        ->and($second->intervenants()->pluck('membres_equipe.id')->all())->toBe([$ancien->id]);
});

it('rejects a replacement that makes no sense', function (Closure $donnees, string $champ): void {
    $ancien = MembreEquipe::factory()->for($this->equipe)->create();
    $nouveau = MembreEquipe::factory()->for($this->equipe)->create();
    $seance = seanceLe();
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $passage->intervenants()->attach($ancien->id, ['role' => 'moderateur']);
    $libre = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Zafy'))->entre('2026-12-10 08:30', '2026-12-10 09:00')->create();
    $ailleurs = Passage::factory()->for(seanceLe())->for(doctorantSeance($this->equipe, 'Bema'))->entre('2026-12-10 10:00', '2026-12-10 10:30')->create();
    $ailleurs->intervenants()->attach($ancien->id, ['role' => 'moderateur']);

    $this->actingAs($this->admin)->postJson(route('seances.remplacer', $seance), $donnees($ancien, $nouveau, $passage, $libre, $ailleurs))
        ->assertUnprocessable()->assertJsonValidationErrors($champ);

    expect($passage->intervenants()->pluck('membres_equipe.id')->all())->toBe([$ancien->id]);
})->with([
    'same person' => [fn ($ancien, $nouveau, $passage) => ['ancien' => $ancien->id, 'membre' => $ancien->id, 'passages' => [$passage->id]], 'membre'],
    'no replacement' => [fn ($ancien, $nouveau, $passage) => ['ancien' => $ancien->id, 'passages' => [$passage->id]], 'membre'],
    'not on that passage' => [fn ($ancien, $nouveau, $passage, $libre) => ['ancien' => $ancien->id, 'membre' => $nouveau->id, 'passages' => [$libre->id]], 'passages.0'],
    'passage of another session' => [fn ($ancien, $nouveau, $passage, $libre, $ailleurs) => ['ancien' => $ancien->id, 'membre' => $nouveau->id, 'passages' => [$ailleurs->id]], 'passages.0'],
    'no passage' => [fn ($ancien, $nouveau) => ['ancien' => $ancien->id, 'membre' => $nouveau->id, 'passages' => []], 'passages'],
]);

it('forbids anyone but the school from replacing a moderator', function (string $role): void {
    $ancien = MembreEquipe::factory()->for($this->equipe)->create();
    $nouveau = MembreEquipe::factory()->for($this->equipe)->create();
    $seance = seanceLe();
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $passage->intervenants()->attach($ancien->id, ['role' => 'moderateur']);

    $this->actingAs(User::factory()->{$role}()->create())->postJson(route('seances.remplacer', $seance), ['ancien' => $ancien->id, 'membre' => $nouveau->id, 'passages' => [$passage->id]])
        ->assertForbidden();

    expect($passage->intervenants()->pluck('membres_equipe.id')->all())->toBe([$ancien->id]);
})->with(['membreEad', 'doctorant']);

it('removes a moderator from all the chosen passages at once, and only from them', function (): void {
    $membre = MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RAKOTO Eliot', 'titre' => 'Pr']);
    $seance = seanceLe();
    $passages = collect(['08:00', '08:30', '09:00'])->map(fn (string $h, int $i) => Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, "Doc{$i}"))
        ->entre("2026-12-10 {$h}", '2026-12-10 '.CarbonImmutable::parse("2026-12-10 {$h}")->addMinutes(30)->format('H:i'))->create());
    $passages->each(fn (Passage $p) => $p->intervenants()->attach($membre->id, ['role' => 'moderateur']));

    $this->actingAs($this->admin)->postJson(route('seances.retirer-intervenant', $seance), ['ancien' => $membre->id, 'passages' => [$passages[0]->id, $passages[1]->id]])
        ->assertOk()->assertJsonPath('message', 'Pr RAKOTO Eliot retiré de 2 passages.');

    expect($passages->map(fn (Passage $p) => $p->intervenants()->count())->all())->toBe([0, 0, 1]);
});

it('refuses to remove a moderator from a passage they do not moderate, or for someone else than the school', function (): void {
    $membre = MembreEquipe::factory()->for($this->equipe)->create();
    $seance = seanceLe();
    $passage = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Rabe'))->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $libre = Passage::factory()->for($seance)->for(doctorantSeance($this->equipe, 'Zafy'))->entre('2026-12-10 08:30', '2026-12-10 09:00')->create();
    $passage->intervenants()->attach($membre->id, ['role' => 'moderateur']);

    $this->actingAs($this->admin)->postJson(route('seances.retirer-intervenant', $seance), ['ancien' => $membre->id, 'passages' => [$passage->id, $libre->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('passages.1');
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->postJson(route('seances.retirer-intervenant', $seance), ['ancien' => $membre->id, 'passages' => [$passage->id]])
        ->assertForbidden();

    expect($passage->intervenants()->count())->toBe(1);
});
