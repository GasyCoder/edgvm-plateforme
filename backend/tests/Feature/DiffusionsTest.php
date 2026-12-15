<?php

use App\Enums\NiveauDoctorat;
use App\Enums\StatutEnvoi;
use App\Enums\StatutSeance;
use App\Jobs\EnvoyerDiffusion;
use App\Models\Diffusion;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\InformationEcole;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
});

/**
 * @param  array<string, mixed>  $champs
 */
function brouillon(array $champs = []): Diffusion
{
    return Diffusion::query()->create([
        'objet' => 'Réunion de rentrée',
        'contenu' => '<p>Tous les doctorants sont attendus.</p>',
        'sujet' => 'information',
        'cible' => 'doctorants',
        'statut' => 'brouillon',
        ...$champs,
    ]);
}

function doctorantActif(?EquipeAccueil $equipe = null): Doctorant
{
    return Doctorant::factory()->when($equipe, fn ($f) => $f->dansEquipe($equipe))->create();
}

it('lets the school write a draft with attachments', function (): void {
    $reponse = $this->actingAs(superAdmin())->post(route('diffusions.store'), [
        'objet' => 'Calendrier des séminaires',
        'contenu' => '<p>Voici le calendrier.</p><script>alert(1)</script><p><a href="javascript:alert(1)">ici</a> <a href="https://edgvm.mahajanga-univ.mg" onclick="x()">le site</a></p>',
        'sujet' => 'seance',
        'cible' => 'tous',
        'pieces' => [UploadedFile::fake()->create('calendrier.pdf', 200, 'application/pdf')],
    ], ['Accept' => 'application/json'])->assertCreated();

    $diffusion = Diffusion::query()->sole();
    expect($diffusion->statut->value)->toBe('brouillon')
        ->and($diffusion->contenu)->not->toContain('script')->not->toContain('javascript')->not->toContain('onclick')
        ->toContain('href="https://edgvm.mahajanga-univ.mg"')
        ->and($diffusion->pieces)->toHaveCount(1)
        ->and($reponse->json('data.pieces.0.nom'))->toBe('calendrier.pdf');
    Storage::disk('local')->assertExists($diffusion->pieces->first()->chemin);
});

it('keeps chosen attachments and removes the others when a draft is saved', function (): void {
    $admin = superAdmin();
    $this->actingAs($admin)->post(route('diffusions.store'), [
        'sujet' => 'information', 'cible' => 'doctorants',
        'pieces' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')],
    ], ['Accept' => 'application/json'])->assertCreated();
    $diffusion = Diffusion::query()->sole();
    [$gardee, $retiree] = $diffusion->pieces->all();

    $this->actingAs($admin)->post(route('diffusions.update', $diffusion), [
        'sujet' => 'information', 'cible' => 'doctorants', 'pieces_gardees' => [$gardee->id],
    ], ['Accept' => 'application/json'])->assertOk();

    expect($diffusion->pieces()->pluck('id')->all())->toBe([$gardee->id]);
    Storage::disk('local')->assertMissing($retiree->chemin);
});

it('refuses e-mails to anyone but the school', function (User $user): void {
    $this->actingAs($user)->getJson(route('diffusions.index'))->assertForbidden();
    $this->actingAs($user)->postJson(route('diffusions.store'), ['sujet' => 'information', 'cible' => 'tous'])->assertForbidden();
    $this->actingAs($user)->getJson(route('diffusions.destinataires', ['cible' => 'tous']))->assertForbidden();
    $this->actingAs($user)->postJson(route('diffusions.envoyer', brouillon()))->assertForbidden();
})->with([
    'doctorant' => fn () => User::factory()->doctorant()->create(),
    'membre' => fn () => User::factory()->membreEad()->create(),
]);

it('rejects invalid drafts', function (array $champs, string $erreur): void {
    $this->actingAs(superAdmin())->post(route('diffusions.store'), $champs, ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors($erreur);
})->with([
    'sans sujet' => [['cible' => 'tous'], 'sujet'],
    'sujet inconnu' => [['sujet' => 'autre', 'cible' => 'tous'], 'sujet'],
    'destinataires inconnus' => [['sujet' => 'information', 'cible' => 'parents'], 'cible'],
    'fichier interdit' => [fn () => ['sujet' => 'information', 'cible' => 'tous', 'pieces' => [UploadedFile::fake()->create('virus.exe', 10)]], 'pieces.0'],
    'trop de pièces' => [fn () => ['sujet' => 'information', 'cible' => 'tous', 'pieces' => array_map(fn (int $i) => UploadedFile::fake()->create("p{$i}.pdf", 10, 'application/pdf'), range(1, 6))], 'pieces'],
    'trop lourd' => [fn () => ['sujet' => 'information', 'cible' => 'tous', 'pieces' => [UploadedFile::fake()->create('a.pdf', 6000, 'application/pdf'), UploadedFile::fake()->create('b.pdf', 6000, 'application/pdf')]], 'pieces'],
    'séance annulée' => [fn () => ['sujet' => 'seance', 'cible' => 'tous', 'seance_id' => Seance::factory()->create(['statut' => StatutSeance::Annulee])->id], 'seance_id'],
]);

it('counts the recipients: active doctoral students, team members, one e-mail per address', function (): void {
    $equipe = EquipeAccueil::factory()->create();
    doctorantActif($equipe);
    doctorantActif();
    Doctorant::factory()->create(['statut' => 'suspendu']);
    Doctorant::factory()->create(['user_id' => User::factory()->doctorant()->inactif()]);
    MembreEquipe::factory()->create(['equipe_accueil_id' => $equipe->id]);
    MembreEquipe::factory()->create(['email' => null]);
    $compte = User::factory()->membreEad($equipe)->create();
    MembreEquipe::factory()->create(['email' => mb_strtoupper($compte->email), 'equipe_accueil_id' => $equipe->id]);
    $admin = superAdmin();

    $this->actingAs($admin)->getJson(route('diffusions.destinataires', ['cible' => 'tous']))->assertOk()
        ->assertJsonPath('data.doctorants', 2)->assertJsonPath('data.membres', 2)->assertJsonPath('data.total', 4)
        ->assertJsonPath('data.sans_adresse.membres', 1);
    $this->actingAs($admin)->getJson(route('diffusions.destinataires', ['cible' => 'membres', 'equipe_accueil_id' => $equipe->id]))->assertOk()
        ->assertJsonPath('data.membres', 2)->assertJsonPath('data.doctorants', 0)->assertJsonPath('data.sans_adresse.membres', 0);
    $this->actingAs($admin)->getJson(route('diffusions.destinataires', ['cible' => 'doctorants', 'equipe_accueil_id' => $equipe->id]))->assertOk()
        ->assertJsonPath('data.total', 1);
});

it('filters doctoral students by level', function (): void {
    $annee = anneeCourante();
    $d2 = doctorantActif();
    Inscription::factory()->niveau(NiveauDoctorat::D2)->create(['doctorant_id' => $d2->id, 'annee_universitaire_id' => $annee->id]);
    $d1 = doctorantActif();
    Inscription::factory()->create(['doctorant_id' => $d1->id, 'annee_universitaire_id' => $annee->id]);

    $this->actingAs(superAdmin())->getJson(route('diffusions.destinataires', ['cible' => 'doctorants', 'niveau' => 'D2']))->assertOk()
        ->assertJsonPath('data.total', 1);
});

it('sends the e-mail once, spaced out, with the bell for accounts', function (): void {
    Queue::fake();
    Notification::fake();
    $doctorant = doctorantActif();
    $membre = MembreEquipe::factory()->create();
    $diffusion = brouillon(['cible' => 'tous']);

    $this->actingAs(superAdmin())->postJson(route('diffusions.envoyer', $diffusion))->assertOk()
        ->assertJsonPath('data.statut', 'envoyee')->assertJsonPath('data.suivi.total', 2);

    expect($diffusion->destinataires()->pluck('email')->sort()->values()->all())
        ->toBe(collect([$doctorant->user->email, $membre->email])->map(fn ($e) => mb_strtolower($e))->sort()->values()->all());
    Queue::assertPushed(EnvoyerDiffusion::class, 2);
    Notification::assertSentTo($doctorant->user, InformationEcole::class);

    $this->actingAs(superAdmin())->postJson(route('diffusions.envoyer', $diffusion))->assertConflict();
    $this->actingAs(superAdmin())->post(route('diffusions.update', $diffusion), ['sujet' => 'information', 'cible' => 'tous'], ['Accept' => 'application/json'])->assertConflict();
    Queue::assertPushed(EnvoyerDiffusion::class, 2);
});

it('refuses to send an incomplete e-mail or one without recipients', function (): void {
    Queue::fake();
    $admin = superAdmin();
    doctorantActif();

    $this->actingAs($admin)->postJson(route('diffusions.envoyer', brouillon(['objet' => null, 'contenu' => '<p> </p>'])))
        ->assertUnprocessable()->assertJsonValidationErrors(['objet', 'contenu']);
    $this->actingAs($admin)->postJson(route('diffusions.envoyer', brouillon(['sujet' => 'seance'])))
        ->assertUnprocessable()->assertJsonValidationErrors('seance_id');
    $this->actingAs($admin)->postJson(route('diffusions.envoyer', brouillon(['cible' => 'membres'])))
        ->assertUnprocessable()->assertJsonValidationErrors('cible');
    Queue::assertNothingPushed();
});

it('mails each person once and records the result', function (): void {
    Notification::fake();
    $doctorant = doctorantActif();
    $diffusion = brouillon(['statut' => 'envoyee', 'envoyee_le' => now()]);
    $destinataire = $diffusion->destinataires()->create(['type' => 'doctorant', 'user_id' => $doctorant->user_id, 'nom' => 'RAKOTO Jean', 'email' => 'jean@exemple.mg']);

    (new EnvoyerDiffusion($destinataire->id))->handle();
    (new EnvoyerDiffusion($destinataire->id))->handle();

    Notification::assertSentOnDemandTimes(InformationEcole::class, 1);
    Notification::assertSentOnDemand(InformationEcole::class, fn (InformationEcole $n, array $canaux, AnonymousNotifiable $a) => $a->routes['mail'] === 'jean@exemple.mg' && $n->avecBouton);
    expect($destinataire->fresh()->statut)->toBe(StatutEnvoi::Envoye);
});

it('marks failures and resends only them', function (): void {
    Queue::fake();
    $diffusion = brouillon(['statut' => 'envoyee', 'envoyee_le' => now()]);
    $echec = $diffusion->destinataires()->create(['type' => 'membre', 'nom' => 'A', 'email' => 'a@exemple.mg']);
    $diffusion->destinataires()->create(['type' => 'membre', 'nom' => 'B', 'email' => 'b@exemple.mg', 'statut' => 'envoye']);

    (new EnvoyerDiffusion($echec->id))->failed(new RuntimeException('550 refusé', 550));
    expect($echec->fresh()->statut)->toBe(StatutEnvoi::Echec)->and($echec->fresh()->erreur)->toBe('Adresse refusée par la messagerie');

    $this->actingAs(superAdmin())->postJson(route('diffusions.relancer', $diffusion))->assertOk();
    Queue::assertPushed(EnvoyerDiffusion::class, fn (EnvoyerDiffusion $job) => $job->destinataireId === $echec->id);
    Queue::assertPushed(EnvoyerDiffusion::class, 1);
    $this->actingAs(superAdmin())->postJson(route('diffusions.relancer', $diffusion))->assertConflict();
});

it('sends a test only to the person signed in', function (): void {
    Notification::fake();
    $admin = superAdmin();
    doctorantActif();

    $this->actingAs($admin)->postJson(route('diffusions.essai', brouillon()))->assertOk();

    Notification::assertSentOnDemandTimes(InformationEcole::class, 1);
    Notification::assertSentOnDemand(InformationEcole::class, fn (InformationEcole $n, array $c, AnonymousNotifiable $a) => $a->routes['mail'] === $admin->email && $n->essai);
});

it('lets a recipient read the message and its attachment, never another person', function (): void {
    $lecteur = doctorantActif();
    $autre = doctorantActif();
    $diffusion = brouillon(['statut' => 'envoyee', 'envoyee_le' => now()]);
    Storage::disk('local')->put('diffusions/1/a.pdf', '%PDF');
    $piece = $diffusion->pieces()->create(['chemin' => 'diffusions/1/a.pdf', 'nom_original' => 'note.pdf', 'type_mime' => 'application/pdf', 'taille' => 4]);
    $diffusion->destinataires()->create(['type' => 'doctorant', 'user_id' => $lecteur->user_id, 'nom' => 'X', 'email' => 'x@exemple.mg']);

    $this->actingAs($lecteur->user)->getJson(route('diffusions.show', $diffusion))->assertOk()
        ->assertJsonPath('data.objet', 'Réunion de rentrée')->assertJsonMissingPath('data.destinataires')->assertJsonMissingPath('data.cible');
    $this->actingAs($lecteur->user)->get(route('diffusions.piece', $piece))->assertOk();

    $this->actingAs($autre->user)->getJson(route('diffusions.show', $diffusion))->assertForbidden();
    $this->actingAs($autre->user)->get(route('diffusions.piece', $piece))->assertForbidden();
});

it('hides drafts from their future recipients', function (): void {
    $lecteur = doctorantActif();
    $diffusion = brouillon();
    $diffusion->destinataires()->create(['type' => 'doctorant', 'user_id' => $lecteur->user_id, 'nom' => 'X', 'email' => 'x@exemple.mg']);

    $this->actingAs($lecteur->user)->getJson(route('diffusions.show', $diffusion))->assertForbidden();
});

it('deletes a draft and its files', function (): void {
    $diffusion = brouillon();
    Storage::disk('local')->put('diffusions/9/a.pdf', '%PDF');
    $diffusion->pieces()->create(['chemin' => 'diffusions/9/a.pdf', 'nom_original' => 'a.pdf', 'type_mime' => 'application/pdf', 'taille' => 4]);

    $this->actingAs(superAdmin())->deleteJson(route('diffusions.destroy', $diffusion))->assertNoContent();

    expect(Diffusion::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing('diffusions/9/a.pdf');
});

it('lists sent e-mails and drafts separately', function (): void {
    brouillon(['objet' => 'Brouillon A']);
    brouillon(['objet' => 'Envoyé B', 'statut' => 'envoyee', 'envoyee_le' => now()]);

    $this->actingAs(superAdmin())->getJson(route('diffusions.index'))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.objet', 'Envoyé B')
        ->assertJsonPath('compteurs.brouillons', 1)->assertJsonPath('compteurs.envoyes', 1);
    $this->actingAs(superAdmin())->getJson(route('diffusions.index', ['onglet' => 'brouillons']))->assertOk()
        ->assertJsonPath('data.0.objet', 'Brouillon A');
});

it('builds the e-mail with what it is about, the text and the attachments', function (): void {
    $seance = Seance::factory()->create(['statut' => StatutSeance::Publiee, 'lieu' => 'Salle 12']);
    $diffusion = brouillon(['sujet' => 'seance', 'seance_id' => $seance->id, 'contenu' => '<p>Venez <a href="https://exemple.mg/plan">au plan</a>.</p><ul><li><p>Point un</p></li></ul>']);
    Storage::disk('local')->put('diffusions/1/a.pdf', '%PDF');
    $diffusion->pieces()->create(['chemin' => 'diffusions/1/a.pdf', 'nom_original' => 'plan.pdf', 'type_mime' => 'application/pdf', 'taille' => 4]);

    $message = (new InformationEcole($diffusion->fresh(), 'RAKOTO Jean', avecBouton: true))->toMail(new AnonymousNotifiable);
    $html = (string) $message->render();

    expect($message->subject)->toContain('Réunion de rentrée')
        ->and($html)->toContain('Salle 12')->toContain('Bonjour RAKOTO Jean')->toContain('href="https://exemple.mg/plan"')
        ->toContain('plan.pdf')->toContain('/messages/'.$diffusion->id)
        ->and($message->rawAttachments + $message->attachments)->toHaveCount(1);
});

it('finds doctoral students, candidates and team members to write to', function (): void {
    $candidat = Doctorant::factory()->create(['nom' => 'RASOA', 'statut' => 'candidat', 'user_id' => User::factory()->doctorant()->inactif()]);
    $membre = MembreEquipe::factory()->create(['nom' => 'RASOAMANANA Hery']);
    MembreEquipe::factory()->create(['nom' => 'RASOANIRINA Sans', 'email' => null]);

    $reponse = $this->actingAs(superAdmin())->getJson(route('diffusions.personnes', ['recherche' => 'raso']))->assertOk();

    expect(collect($reponse->json('data'))->pluck('cle')->all())
        ->toContain("doctorant:{$candidat->id}", "membre:{$membre->id}")
        ->and(collect($reponse->json('data'))->firstWhere('cle', "doctorant:{$candidat->id}")['type'])->toBe('candidat')
        ->and(collect($reponse->json('data'))->pluck('nom')->implode(','))->not->toContain('RASOANIRINA');
});

it('refuses the people search to anyone but the school', function (): void {
    $this->actingAs(User::factory()->doctorant()->create())->getJson(route('diffusions.personnes', ['recherche' => 'ra']))->assertForbidden();
});

it('sends to chosen people: a candidate, a member and a typed address', function (): void {
    Queue::fake();
    Notification::fake();
    $candidat = Doctorant::factory()->create(['statut' => 'candidat', 'user_id' => User::factory()->doctorant()->inactif()]);
    $membre = MembreEquipe::factory()->create();
    doctorantActif();
    $admin = superAdmin();

    $this->actingAs($admin)->post(route('diffusions.store'), [
        'objet' => 'Votre dossier', 'contenu' => '<p>Bonjour</p>', 'sujet' => 'information', 'cible' => 'personnes',
        'personnes' => ["doctorant:{$candidat->id}", "membre:{$membre->id}", 'adresse:Invite@Exemple.mg', 'adresse:invite@exemple.mg'],
    ], ['Accept' => 'application/json'])->assertCreated()
        ->assertJsonPath('data.personnes.0.type', 'candidat')->assertJsonCount(3, 'data.personnes');
    $diffusion = Diffusion::query()->sole();

    $this->actingAs($admin)->postJson(route('diffusions.envoyer', $diffusion))->assertOk()->assertJsonPath('data.suivi.total', 3);

    expect($diffusion->destinataires()->pluck('email')->sort()->values()->all())
        ->toBe(collect([$candidat->user->email, $membre->email, 'invite@exemple.mg'])->map(fn ($e) => mb_strtolower($e))->sort()->values()->all())
        ->and($diffusion->destinataires()->where('type', 'candidat')->value('user_id'))->toBeNull();
    Queue::assertPushed(EnvoyerDiffusion::class, 3);
    Notification::assertNothingSentTo($candidat->user);
});

it('rejects unknown people and bad addresses', function (array $personnes): void {
    $this->actingAs(superAdmin())->post(route('diffusions.store'), ['sujet' => 'information', 'cible' => 'personnes', 'personnes' => $personnes], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('personnes');
})->with([
    'adresse invalide' => [['adresse:pas-une-adresse']],
    'doctorant inconnu' => [['doctorant:99999']],
    'forme inconnue' => [['parent:3']],
]);

it('asks for at least one person before sending to chosen people', function (): void {
    $this->actingAs(superAdmin())->postJson(route('diffusions.envoyer', brouillon(['cible' => 'personnes', 'personnes' => []])))
        ->assertUnprocessable()->assertJsonValidationErrors('personnes');
});

it('prepares an e-mail to one doctoral student from their file', function (): void {
    $candidat = Doctorant::factory()->create(['statut' => 'candidat', 'user_id' => User::factory()->doctorant()->inactif()]);

    $this->actingAs(superAdmin())->getJson(route('diffusions.personnes', ['doctorant' => $candidat->uuid]))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.cle', "doctorant:{$candidat->id}")->assertJsonPath('data.0.type', 'candidat');
    $this->actingAs(superAdmin())->getJson(route('diffusions.personnes', ['doctorant' => 'inconnu']))->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs(doctorantActif()->user)->getJson(route('diffusions.personnes', ['doctorant' => $candidat->uuid]))->assertForbidden();
});

it('prepares an e-mail to chosen team members from their list', function (): void {
    $un = MembreEquipe::factory()->create();
    $deux = MembreEquipe::factory()->create();
    $sansAdresse = MembreEquipe::factory()->create(['email' => null]);

    $this->actingAs(superAdmin())->getJson(route('diffusions.personnes', ['membres' => "{$un->id},{$deux->id},{$sansAdresse->id}"]))->assertOk()
        ->assertJsonCount(2, 'data')->assertJsonPath('data.0.cle', "membre:{$un->id}")->assertJsonPath('data.1.type', 'membre');
    $this->actingAs(User::factory()->membreEad()->create())->getJson(route('diffusions.personnes', ['membres' => (string) $un->id]))->assertForbidden();
});

it('deletes several e-mails at once, sent ones included, with their files', function (): void {
    $brouillon = brouillon();
    $envoye = brouillon(['statut' => 'envoyee', 'envoyee_le' => now()]);
    $garde = brouillon(['objet' => 'À garder']);
    Storage::disk('local')->put('diffusions/x/a.pdf', '%PDF');
    $envoye->pieces()->create(['chemin' => 'diffusions/x/a.pdf', 'nom_original' => 'a.pdf', 'type_mime' => 'application/pdf', 'taille' => 4]);
    $envoye->destinataires()->create(['type' => 'adresse', 'nom' => 'A', 'email' => 'a@exemple.mg', 'statut' => 'envoye']);

    $this->actingAs(superAdmin())->postJson(route('diffusions.supprimer'), ['ids' => [$brouillon->id, $envoye->id]])
        ->assertOk()->assertJsonPath('message', '2 e-mails supprimés.');

    expect(Diffusion::query()->pluck('id')->all())->toBe([$garde->id]);
    Storage::disk('local')->assertMissing('diffusions/x/a.pdf');
});

it('refuses bulk deletion to others and without a valid list', function (): void {
    $diffusion = brouillon();
    $this->actingAs(User::factory()->doctorant()->create())->postJson(route('diffusions.supprimer'), ['ids' => [$diffusion->id]])->assertForbidden();
    $this->actingAs(superAdmin())->postJson(route('diffusions.supprimer'), ['ids' => []])->assertUnprocessable()->assertJsonValidationErrors('ids');
    $this->actingAs(superAdmin())->postJson(route('diffusions.supprimer'), ['ids' => ['abc']])->assertUnprocessable();
    expect(Diffusion::query()->count())->toBe(1);
});

it('reuses an e-mail as a new draft, attachments copied', function (): void {
    $envoye = brouillon(['statut' => 'envoyee', 'envoyee_le' => now(), 'cible' => 'personnes', 'personnes' => ['adresse:a@exemple.mg']]);
    Storage::disk('local')->put('diffusions/y/a.pdf', '%PDF');
    $envoye->pieces()->create(['chemin' => 'diffusions/y/a.pdf', 'nom_original' => 'note.pdf', 'type_mime' => 'application/pdf', 'taille' => 4]);

    $reponse = $this->actingAs(superAdmin())->postJson(route('diffusions.dupliquer', $envoye))->assertCreated()
        ->assertJsonPath('data.statut', 'brouillon')->assertJsonPath('data.objet', 'Réunion de rentrée')->assertJsonPath('data.personnes.0.email', 'a@exemple.mg');

    $copie = Diffusion::query()->findOrFail($reponse->json('data.id'));
    expect($copie->pieces)->toHaveCount(1)->and($copie->pieces->first()->chemin)->not->toBe('diffusions/y/a.pdf');
    Storage::disk('local')->assertExists($copie->pieces->first()->chemin);
    $this->actingAs(User::factory()->doctorant()->create())->postJson(route('diffusions.dupliquer', $envoye))->assertForbidden();
});

it('prepares an e-mail to the people of a session', function (): void {
    $seance = Seance::factory()->create();
    $passage = Passage::factory()->create(['seance_id' => $seance->id]);
    $autre = Passage::factory()->create(['seance_id' => $seance->id, 'ordre' => 2]);
    $jury = MembreEquipe::factory()->create();
    $passage->intervenants()->attach($jury->id, ['role' => 'jury']);
    $admin = superAdmin();

    $this->actingAs($admin)->getJson(route('diffusions.personnes', ['seance' => $seance->id]))->assertOk()->assertJsonCount(3, 'data');
    $this->actingAs($admin)->getJson(route('diffusions.personnes', ['seance' => $seance->id, 'qui' => 'doctorants']))->assertOk()->assertJsonCount(2, 'data');
    $this->actingAs($admin)->getJson(route('diffusions.personnes', ['seance' => $seance->id, 'qui' => 'intervenants']))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.cle', "membre:{$jury->id}");
    $this->actingAs($admin)->getJson(route('diffusions.personnes', ['seance' => $seance->id, 'passages' => (string) $autre->id]))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.cle', "doctorant:{$autre->doctorant_id}");
});

it('turns a pasted list of addresses into chosen people, recognising those already known', function (): void {
    $doctorant = Doctorant::factory()->create(['nom' => 'RABE', 'user_id' => User::factory()->doctorant()->state(['email' => 'rabe@exemple.mg'])]);
    $membre = MembreEquipe::factory()->create(['nom' => 'RAKOTO Jean', 'email' => 'Rakoto@Univ.mg']);
    $texte = "Rabe <RABE@exemple.mg>; rakoto@univ.mg\n\"Soa\" soa@gmail.com, soa@gmail.com\tlova@exemple\n inconnu@yahoo.fr.";

    $reponse = $this->actingAs(superAdmin())->postJson(route('diffusions.personnes.coller'), ['texte' => $texte, 'canal' => 'email'])->assertOk();

    expect($reponse->json('data.*.cle'))->toBe(["doctorant:{$doctorant->id}", "membre:{$membre->id}", 'adresse:soa@gmail.com', 'adresse:inconnu@yahoo.fr'])
        ->and($reponse->json('refusees'))->toBe(['lova@exemple'])
        ->and($reponse->json('doublons'))->toBe(1);
});

it('also takes mobile numbers from a pasted list when an SMS is sent', function (): void {
    $reponse = $this->actingAs(superAdmin())->postJson(route('diffusions.personnes.coller'), ['texte' => "034 12 345 67\n+261 32 11 222 33, soa@gmail.com", 'canal' => 'les_deux'])->assertOk();

    expect($reponse->json('data.*.cle'))->toBe(['adresse:soa@gmail.com', 'numero:+261341234567', 'numero:+261321122233']);

    $this->postJson(route('diffusions.personnes.coller'), ['texte' => '034 12 345 67', 'canal' => 'email'])->assertOk()->assertJsonCount(0, 'data');
});

it('refuses an empty paste and keeps the pasting to the school', function (): void {
    $this->actingAs(superAdmin())->postJson(route('diffusions.personnes.coller'), ['texte' => '', 'canal' => 'email'])->assertUnprocessable();
    $this->actingAs(User::factory()->doctorant()->create())->postJson(route('diffusions.personnes.coller'), ['texte' => 'a@b.mg', 'canal' => 'email'])->assertForbidden();
});
