<?php

use App\Enums\NiveauDoctorat;
use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\ModeleActe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\AnnonceSoutenance;
use App\Notifications\ConvocationPassage;
use App\Notifications\RappelDepotLivre;
use App\Notifications\TransmissionLivreCommission;
use App\Support\RythmeEnvoi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->annee = anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
});

/**
 * Doctorant en D3 (ou en dérogation). Par défaut : livre déposé le 20/11, commission de lecture le 25/11 sans correction,
 * livre final déposé le 28/11, donc prêt à soutenir.
 */
function doctorantSoutenance(EquipeAccueil $equipe, string $nom, ?string $livre = '2026-11-20', bool $derogation = false, bool $final = true): Doctorant
{
    $parcours = $livre !== null && $final
        ? ['lecture_le' => '2026-11-25', 'lecture_corrections' => 'aucune', 'livre_final_depose_le' => '2026-11-28']
        : [];
    $doctorant = Doctorant::factory()->dansEquipe($equipe)->create(['nom' => $nom, 'livre_depose_le' => $livre, 'sujet_these' => 'Plantes médicinales du Boeny', ...$parcours]);
    $inscription = Inscription::factory()->for($doctorant)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire');
    ($derogation ? $inscription->derogation() : $inscription->niveau(NiveauDoctorat::D3))->create();

    return $doctorant;
}

/** Soutenance du 15/12/2026 à 09:00, avec son jury (président, rapporteur, directeur). */
function soutenanceAvecJury(Doctorant $doctorant, EquipeAccueil $equipe): Passage
{
    $seance = Seance::factory()->soutenance()->create(['date' => '2026-12-15', 'heure_debut' => '09:00', 'lieu' => 'Amphithéâtre A']);
    $passage = Passage::factory()->for($seance)->for($doctorant)->entre('2026-12-15 09:00', '2026-12-15 12:00')->create();
    $passage->intervenants()->attach([
        MembreEquipe::factory()->for($equipe)->create(['titre' => 'Pr', 'nom' => 'RAKOTO Jean'])->id => ['role' => 'president'],
        MembreEquipe::factory()->exterieur()->create(['titre' => 'Pr', 'nom' => 'RABE Hery'])->id => ['role' => 'rapporteur'],
        MembreEquipe::factory()->for($equipe)->create(['titre' => 'Dr', 'nom' => 'ZAFY Paul'])->id => ['role' => 'directeur'],
    ]);

    return $passage;
}

it('schedules only students who have deposited their final book, once', function (): void {
    $seance = Seance::factory()->soutenance()->create(['date' => '2026-12-15', 'heure_debut' => '09:00']);
    $pret = doctorantSoutenance($this->equipe, 'PRET');
    $sansFinal = doctorantSoutenance($this->equipe, 'SANSFINAL', final: false);
    $dejaSoutenu = doctorantSoutenance($this->equipe, 'SOUTENU');
    soutenanceAvecJury($dejaSoutenu, $this->equipe)->update(['mention' => 'honorable']);

    $reponse = $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$pret->uuid, $sansFinal->uuid, $dejaSoutenu->uuid]])->assertOk();

    expect($reponse->json('ajoutes'))->toBe(1)
        ->and($reponse->json('data.passages.0.doctorant.nom_complet'))->toStartWith('PRET')
        ->and($reponse->json('data.passages.0.fin'))->toBe('2026-12-15T12:00')
        ->and(collect($reponse->json('refuses'))->pluck('raison')->all())->toBe([
            'Livre final non déposé (après la commission de lecture et les corrections).',
            'Thèse déjà soutenue le 15/12/2026.',
        ]);
});

it('gives the defense jury its own roles, and refuses them in a seminar', function (): void {
    $soutenance = Seance::factory()->soutenance()->create(['date' => '2026-12-15', 'heure_debut' => '09:00']);
    $passage = Passage::factory()->for($soutenance)->for(doctorantSoutenance($this->equipe, 'PRET'))->entre('2026-12-15 09:00', '2026-12-15 12:00')->create();
    $membre = MembreEquipe::factory()->for($this->equipe)->create(['titre' => 'Pr', 'nom' => 'RAKOTO Jean']);

    $this->actingAs($this->admin)->postJson(route('seances.affecter', $soutenance), ['passages' => [$passage->id], 'membres' => [$membre->id], 'role' => 'moderateur'])
        ->assertUnprocessable()->assertJsonValidationErrors(['role' => 'Rôle non prévu']);
    $this->actingAs($this->admin)->postJson(route('seances.affecter', $soutenance), ['passages' => [$passage->id], 'membres' => [$membre->id], 'role' => 'president'])
        ->assertOk()
        ->assertJsonPath('data.passages.0.intervenants.0.role_libelle', 'Président du jury')
        ->assertJsonPath('data.roles.0', ['valeur' => 'president', 'libelle' => 'Président du jury']);

    $seminaire = Seance::factory()->create(['date' => '2026-12-16']);
    $autre = Passage::factory()->for($seminaire)->for(doctorantSoutenance($this->equipe, 'AUTRE'))->entre('2026-12-16 08:00', '2026-12-16 08:30')->create();
    $this->actingAs($this->admin)->postJson(route('seances.affecter', $seminaire), ['passages' => [$autre->id], 'membres' => [$membre->id], 'role' => 'rapporteur'])
        ->assertUnprocessable()->assertJsonValidationErrors('role');
});

it('convenes the student to defend the thesis, with the jury and their roles', function (): void {
    Notification::fake();
    $doctorant = doctorantSoutenance($this->equipe, 'PRET');
    $passage = soutenanceAvecJury($doctorant, $this->equipe);

    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $passage->seance))->assertOk();

    Notification::assertSentTo($doctorant->user, ConvocationPassage::class, function (ConvocationPassage $notification) use ($doctorant): bool {
        $tableau = $notification->toArray($doctorant->user);
        $courriel = $notification->toMail($doctorant->user)->render();

        return str_contains($tableau['message'], 'Jury : Pr RAKOTO Jean (Président du jury), Pr RABE Hery (Rapporteur), Dr ZAFY Paul (Directeur de thèse).')
            && str_contains((string) $courriel, 'pour soutenir votre thèse');
    });
});

it('announces a defense to every active student, by e-mail too, and makes it public', function (): void {
    Notification::fake();
    $doctorant = doctorantSoutenance($this->equipe, 'PRET');
    $passage = soutenanceAvecJury($doctorant, $this->equipe);
    $lecteur = doctorantSoutenance($this->equipe, 'LECTEUR');
    $suspendu = Doctorant::factory()->create(['statut' => 'suspendu']);
    $inactif = Doctorant::factory()->for(User::factory()->doctorant()->inactif())->create();

    $this->actingAs($this->admin)->postJson(route('seances.annoncer', $passage->seance))
        ->assertOk()->assertJsonPath('destinataires', 2)
        ->assertJsonPath('data.annoncee_le', fn (?string $date) => $date !== null);

    Notification::assertSentTo($lecteur->user, AnnonceSoutenance::class, function (AnnonceSoutenance $notification, array $canaux) use ($lecteur): bool {
        $tableau = $notification->toArray($lecteur->user);

        return $canaux === ['database', 'mail']
            && str_starts_with($tableau['titre'], 'Soutenance de thèse de PRET')
            && str_contains($tableau['message'], '15 décembre 2026, Amphithéâtre A : 09:00 PRET');
    });
    Notification::assertSentTo($doctorant->user, AnnonceSoutenance::class);
    Notification::assertNothingSentTo($suspendu->user);
    Notification::assertNothingSentTo($inactif->user);

    $this->actingAs($lecteur->user)->getJson(route('seances.show', $passage->seance))
        ->assertOk()
        ->assertJsonPath('data.passages.0.doctorant.nom_complet', fn (string $nom) => str_starts_with($nom, 'PRET'))
        ->assertJsonPath('data.passages.0.doctorant.matricule', null);
});

it('keeps an unannounced defense private and refuses to announce other sessions', function (): void {
    $passage = soutenanceAvecJury(doctorantSoutenance($this->equipe, 'PRET'), $this->equipe);
    $lecteur = doctorantSoutenance($this->equipe, 'LECTEUR');

    $this->actingAs($lecteur->user)->getJson(route('seances.show', $passage->seance))->assertForbidden();
    $this->actingAs($lecteur->user)->postJson(route('seances.annoncer', $passage->seance))->assertForbidden();
    $this->actingAs($this->admin)->postJson(route('seances.annoncer', Seance::factory()->create()))->assertUnprocessable();
    $this->actingAs($this->admin)->postJson(route('seances.annoncer', Seance::factory()->soutenance()->create()))
        ->assertUnprocessable()->assertJsonPath('message', 'Programmez d\'abord le doctorant qui soutient.');
});

it('records the defense result: mention and observation', function (): void {
    $passage = soutenanceAvecJury(doctorantSoutenance($this->equipe, 'PRET'), $this->equipe);

    $this->actingAs($this->admin)->putJson(route('passages.resultat', $passage), ['mention' => 'excellent'])
        ->assertUnprocessable()->assertJsonValidationErrors('mention');
    $this->actingAs($this->admin)->putJson(route('passages.resultat', $passage), ['mention' => 'tres_honorable', 'observation' => 'Travail remarquable.'])
        ->assertOk()
        ->assertJsonPath('data.passages.0.mention_libelle', 'Très honorable');

    $this->actingAs($this->admin)->getJson(route('doctorants.show', $passage->doctorant))
        ->assertJsonPath('data.these.livre_final_depose_le', '2026-11-28')
        ->assertJsonPath('data.these.soutenance.mention', 'tres_honorable')
        ->assertJsonPath('data.these.soutenance.jury', 'Pr RAKOTO Jean (Président du jury), Pr RABE Hery (Rapporteur), Dr ZAFY Paul (Directeur de thèse)');

    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->putJson(route('passages.resultat', $passage), ['mention' => 'honorable'])->assertForbidden();
});

it('delivers the correction certificate after the reading committee, before any defense', function (): void {
    $doctorant = doctorantSoutenance($this->equipe, 'PRET', final: false);
    $modele = ModeleActe::query()->where('code', 'attestation-correction')->sole();
    $delivrer = fn () => $this->actingAs($this->admin)->postJson(route('actes.store'), ['modele_acte_id' => $modele->id, 'doctorant' => $doctorant->uuid]);

    $delivrer()->assertUnprocessable()->assertJsonPath('message', 'Commission de lecture pas encore passée : enregistrez-la sur la fiche du doctorant.');

    $doctorant->update(['lecture_le' => '2026-11-25', 'lecture_corrections' => 'majeures']);
    $delivrer()->assertUnprocessable()->assertJsonPath('message', 'Corrections demandées par la commission de lecture pas encore validées.');

    $doctorant->update(['corrections_validees_le' => '2026-11-30']);
    $delivrer()->assertCreated()->assertJsonPath('data.titre', 'ATTESTATION DE CORRECTION');

    expect(Acte::query()->sole()->contenu)
        ->toContain('à la commission de lecture le 25 novembre 2026')
        ->toContain('(Corrections majeures)')
        ->toContain('validées le 30 novembre 2026')
        ->toContain('déposer la version finale de son livre de thèse');
});

it('delivers the defense certificate with the jury and the mention, only after the defense', function (): void {
    $doctorant = doctorantSoutenance($this->equipe, 'PRET');
    $passage = soutenanceAvecJury($doctorant, $this->equipe);
    $modele = ModeleActe::query()->where('code', 'attestation-soutenance')->sole();
    $delivrer = fn () => $this->actingAs($this->admin)->postJson(route('actes.store'), ['modele_acte_id' => $modele->id, 'doctorant' => $doctorant->uuid]);

    $delivrer()->assertUnprocessable()->assertJsonPath('message', 'Thèse pas encore soutenue : saisissez d\'abord le résultat de la soutenance.');

    $passage->update(['mention' => 'tres_honorable_felicitations']);
    $delivrer()->assertCreated();

    expect(Acte::query()->sole()->contenu)
        ->toContain('Jury : Pr RAKOTO Jean (Président du jury), Pr RABE Hery (Rapporteur), Dr ZAFY Paul (Directeur de thèse).')
        ->toContain('mention <strong>Très honorable avec les félicitations du jury</strong>');
});

it('records the thesis path step by step: book, reading committee, corrections, final book', function (): void {
    $doctorant = doctorantSoutenance($this->equipe, 'PRET', livre: null);
    $enregistrer = fn (array $donnees) => $this->actingAs($this->admin)->putJson(route('doctorants.these', $doctorant), $donnees);

    $enregistrer(['livre_depose_le' => now()->addDay()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('livre_depose_le');
    $enregistrer(['lecture_le' => '2026-11-25', 'lecture_corrections' => 'mineures'])
        ->assertUnprocessable()->assertJsonValidationErrors(['lecture_le' => 'dépôt du livre']);

    $enregistrer(['livre_depose_le' => '2026-11-20'])->assertOk()->assertJsonPath('data.livre_depose_le', '2026-11-20');
    $enregistrer(['lecture_le' => '2026-11-18', 'lecture_corrections' => 'mineures'])
        ->assertUnprocessable()->assertJsonValidationErrors(['lecture_le' => 'précéder le dépôt']);
    $enregistrer(['lecture_le' => '2026-11-25'])->assertUnprocessable()->assertJsonValidationErrors('lecture_corrections');
    $enregistrer(['lecture_le' => '2026-11-25', 'lecture_corrections' => 'mineures', 'lecture_observation' => 'Revoir le chapitre 3.'])
        ->assertOk()->assertJsonPath('data.lecture_corrections_libelle', 'Corrections mineures')->assertJsonPath('data.corrections_terminees', false);

    $enregistrer(['livre_final_depose_le' => '2026-11-30'])
        ->assertUnprocessable()->assertJsonValidationErrors(['livre_final_depose_le' => 'validation des corrections']);
    $enregistrer(['corrections_validees_le' => '2026-11-24'])
        ->assertUnprocessable()->assertJsonValidationErrors(['corrections_validees_le' => 'précéder la commission']);
    $enregistrer(['corrections_validees_le' => '2026-11-28', 'livre_final_depose_le' => '2026-11-27'])
        ->assertUnprocessable()->assertJsonValidationErrors('livre_final_depose_le');
    $enregistrer(['corrections_validees_le' => '2026-11-28', 'livre_final_depose_le' => '2026-11-30'])
        ->assertOk()->assertJsonPath('data.corrections_terminees', true)->assertJsonPath('data.livre_final_depose_le', '2026-11-30');

    $enregistrer(['lecture_corrections' => 'aucune'])
        ->assertUnprocessable()->assertJsonValidationErrors(['corrections_validees_le' => 'rien à valider']);

    expect($doctorant->fresh())
        ->lecture_observation->toBe('Revoir le chapitre 3.')
        ->corrections_validees_le->toDateString()->toBe('2026-11-28');

    $this->actingAs($doctorant->user)->putJson(route('doctorants.these', $doctorant), ['livre_depose_le' => null])->assertForbidden();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->putJson(route('doctorants.these', $doctorant), ['livre_depose_le' => null])->assertForbidden();
});

it('reminds students in derogation without a deposited book, once a week at most', function (): void {
    $concerne = doctorantSoutenance($this->equipe, 'CONCERNE', livre: null, derogation: true);
    $depose = doctorantSoutenance($this->equipe, 'DEPOSE', derogation: true);
    $normal = doctorantSoutenance($this->equipe, 'NORMAL', livre: null);

    $this->artisan('theses:rappels-livre')->assertSuccessful();
    $this->artisan('theses:rappels-livre')->assertSuccessful();

    $rappels = fn (Doctorant $doctorant) => $doctorant->user->notifications()->where('type', RappelDepotLivre::class)->count();
    expect($rappels($concerne))->toBe(1)
        ->and($rappels($depose))->toBe(0)
        ->and($rappels($normal))->toBe(0);

    $this->travel(8)->days();
    $this->artisan('theses:rappels-livre')->assertSuccessful();
    expect($rappels($concerne))->toBe(2);
});

it('lets the school send the book reminder by hand, not twice in a week', function (): void {
    $concerne = doctorantSoutenance($this->equipe, 'CONCERNE', livre: null, derogation: true);

    $this->actingAs($this->admin)->postJson(route('doctorants.rappel-livre', $concerne))->assertOk();
    $this->actingAs($this->admin)->postJson(route('doctorants.rappel-livre', $concerne))
        ->assertUnprocessable()->assertJsonPath('message', 'Un rappel est déjà parti il y a moins de 7 jours.');
    expect($concerne->user->notifications()->where('type', RappelDepotLivre::class)->count())->toBe(1);

    $this->actingAs($this->admin)->postJson(route('doctorants.rappel-livre', doctorantSoutenance($this->equipe, 'DEPOSE')))
        ->assertUnprocessable()->assertJsonPath('message', 'Le livre est déjà déposé.');
    $this->actingAs($concerne->user)->postJson(route('doctorants.rappel-livre', $concerne))->assertForbidden();
});

it('lets the school compose the reading committee, with a person typed in freely', function (): void {
    $doctorant = doctorantSoutenance($this->equipe, 'PRET', livre: null);
    $connu = MembreEquipe::factory()->for($this->equipe)->create(['titre' => 'Pr', 'nom' => 'RAKOTO Jean', 'email' => 'rakoto@exemple.mg']);
    $existant = MembreEquipe::factory()->exterieur()->create(['titre' => 'Dr', 'nom' => 'RABE Hery', 'email' => 'rabe@exemple.mg']);

    $this->actingAs($this->admin)->putJson(route('doctorants.commission', $doctorant), ['membres' => [$connu->id], 'nouveau' => ['titre' => 'Dr', 'nom' => 'Autre nom', 'email' => 'RABE@exemple.mg ']])
        ->assertOk()
        ->assertJsonPath('data.commission.0.nom_avec_titre', 'Dr RABE Hery')
        ->assertJsonPath('data.commission.1.nom_avec_titre', 'Pr RAKOTO Jean')
        ->assertJsonPath('data.commission.1.informe_le', null);
    $this->actingAs($this->admin)->putJson(route('doctorants.commission', $doctorant), ['membres' => [$connu->id], 'nouveau' => ['titre' => 'Pr', 'nom' => 'ZAFY Paul', 'email' => 'zafy@exemple.mg']])
        ->assertOk()->assertJsonCount(2, 'data.commission');

    expect(MembreEquipe::query()->where('email', 'zafy@exemple.mg')->value('fonction')->value)->toBe('membre')
        ->and($doctorant->commissionLecture()->pluck('nom')->all())->toBe(['RAKOTO Jean', 'ZAFY Paul']);

    $this->actingAs($this->admin)->putJson(route('doctorants.commission', $doctorant), ['membres' => [999], 'nouveau' => ['titre' => 'Dr', 'nom' => '', 'email' => 'pas-une-adresse']])
        ->assertUnprocessable()->assertJsonValidationErrors(['membres.0', 'nouveau.nom', 'nouveau.email']);
    $this->actingAs($this->admin)->deleteJson(route('membres-equipe.destroy', $connu))->assertConflict();
    $this->actingAs($doctorant->user)->putJson(route('doctorants.commission', $doctorant), ['membres' => []])->assertForbidden();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->putJson(route('doctorants.commission', $doctorant), ['membres' => []])->assertForbidden();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->getJson(route('doctorants.show', $doctorant))->assertJsonPath('data.these.commission', null);
});

it('sends the deposited book to the reading committee members who were not informed yet', function (): void {
    Notification::fake();
    $doctorant = doctorantSoutenance($this->equipe, 'PRET', livre: null);
    $sansCompte = MembreEquipe::factory()->exterieur()->create(['titre' => 'Dr', 'nom' => 'RABE Hery', 'email' => 'rabe@exemple.mg']);
    $compte = User::factory()->membreEad($this->equipe)->create(['email' => 'rakoto@exemple.mg']);
    $avecCompte = MembreEquipe::factory()->for($this->equipe)->create(['titre' => 'Pr', 'nom' => 'RAKOTO Jean', 'email' => 'rakoto@exemple.mg']);
    $sansAdresse = MembreEquipe::factory()->for($this->equipe)->create(['titre' => 'Dr', 'nom' => 'ZAFY Paul', 'email' => null]);
    $informer = fn (array $donnees = []) => $this->actingAs($this->admin)->postJson(route('doctorants.commission.informer', $doctorant), $donnees);

    $informer()->assertUnprocessable()->assertJsonPath('message', 'Enregistrez d\'abord le dépôt du livre.');
    $doctorant->update(['livre_depose_le' => '2026-11-20']);
    $informer()->assertUnprocessable()->assertJsonPath('message', 'Choisissez d\'abord les membres de la commission.');

    $doctorant->commissionLecture()->sync([$sansCompte->id, $avecCompte->id, $sansAdresse->id]);
    $informer(['message' => 'La commission se réunira le 10 décembre.'])
        ->assertOk()
        ->assertJsonPath('informes', 2)
        ->assertJsonPath('sans_email', ['Dr ZAFY Paul'])
        ->assertJsonPath('data.commission.0.informe_le', fn (?string $date) => $date !== null);

    Notification::assertSentOnDemand(TransmissionLivreCommission::class, function (TransmissionLivreCommission $notification, array $canaux, object $notifiable): bool {
        $courriel = (string) $notification->toMail($notifiable)->render();

        return $notifiable->routes['mail'] === 'rabe@exemple.mg'
            && str_contains($courriel, 'PLANTES MÉDICINALES DU BOENY')
            && str_contains($courriel, 'La commission se réunira le 10 décembre.');
    });
    Notification::assertSentTo($compte, TransmissionLivreCommission::class, fn (TransmissionLivreCommission $notification, array $canaux) => $canaux === ['database', 'mail']
        && str_contains($notification->toArray($compte)['message'], 'déposé à la scolarité le 20 novembre 2026'));

    $informer()->assertUnprocessable()->assertJsonPath('message', 'Aucune adresse e-mail pour : Dr ZAFY Paul.');
    $informer(['tous' => true])->assertOk()->assertJsonPath('informes', 2);
    Notification::assertSentToTimes($compte, TransmissionLivreCommission::class, 2);

    $this->actingAs($doctorant->user)->postJson(route('doctorants.commission.informer', $doctorant))->assertForbidden();
});

it('opens the thesis path only from D3, on the server too', function (): void {
    $d2 = Doctorant::factory()->dansEquipe($this->equipe)->create();
    Inscription::factory()->for($d2)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create();
    $membre = MembreEquipe::factory()->for($this->equipe)->create();

    $this->actingAs($this->admin)->putJson(route('doctorants.these', $d2), ['livre_depose_le' => '2026-11-20'])
        ->assertUnprocessable()->assertJsonValidationErrors(['parcours' => 'à partir du D3']);
    $this->actingAs($this->admin)->putJson(route('doctorants.commission', $d2), ['membres' => [$membre->id]])
        ->assertUnprocessable()->assertJsonValidationErrors(['parcours' => 'à partir du D3']);
    expect($d2->fresh()->livre_depose_le)->toBeNull()
        ->and($d2->commissionLecture()->count())->toBe(0);

    $annulee = Doctorant::factory()->dansEquipe($this->equipe)->create();
    Inscription::factory()->for($annulee)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::D3)->create(['statut' => 'annulee']);
    $this->actingAs($this->admin)->putJson(route('doctorants.these', $annulee), ['livre_depose_le' => '2026-11-20'])
        ->assertUnprocessable()->assertJsonValidationErrors('parcours');
});

it('keeps a thesis path already started editable, whatever the level', function (): void {
    $d2 = Doctorant::factory()->dansEquipe($this->equipe)->create(['livre_depose_le' => '2026-11-20']);
    Inscription::factory()->for($d2)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create();

    $this->actingAs($this->admin)->putJson(route('doctorants.these', $d2), ['lecture_le' => '2026-11-25', 'lecture_corrections' => 'aucune'])
        ->assertOk();
});

it('joins the notice to the announcement when it is complete, and says so', function (): void {
    Notification::fake();
    $passage = soutenanceAvecJury(doctorantSoutenance($this->equipe, 'PRET'), $this->equipe);
    $lecteur = doctorantSoutenance($this->equipe, 'LECTEUR');

    $this->actingAs($this->admin)->postJson(route('seances.annoncer', $passage->seance))->assertOk()->assertJsonPath('avis_joint', true);

    Notification::assertSentTo($lecteur->user, AnnonceSoutenance::class, function (AnnonceSoutenance $notification) use ($lecteur): bool {
        /* Comme dans la file d'attente : la notification est enregistrée, puis relue par le processus d'envoi */
        $courriel = unserialize(serialize($notification))->toMail($lecteur->user);

        return count($courriel->rawAttachments) === 1
            && str_starts_with($courriel->rawAttachments[0]['name'], 'avis-soutenance-pret')
            && str_starts_with($courriel->rawAttachments[0]['data'], '%PDF')
            && str_contains((string) $courriel->render(), 'avis de soutenance est joint');
    });
});

it('still announces a defense whose notice is incomplete, without the file', function (): void {
    Notification::fake();
    $passage = soutenanceAvecJury(doctorantSoutenance($this->equipe, 'PRET'), $this->equipe);
    $passage->intervenants()->detach();

    $this->actingAs($this->admin)->postJson(route('seances.annoncer', $passage->seance))->assertOk()->assertJsonPath('avis_joint', false);

    Notification::assertSentTo($passage->doctorant->user, AnnonceSoutenance::class, fn (AnnonceSoutenance $n) => $n->toMail($passage->doctorant->user)->rawAttachments === []);
});

it('spaces out the announcement e-mails', function (): void {
    Notification::fake();
    $passage = soutenanceAvecJury(doctorantSoutenance($this->equipe, 'PRET'), $this->equipe);
    doctorantSoutenance($this->equipe, 'LECTEUR');
    $attentes = [];

    $this->actingAs($this->admin)->postJson(route('seances.annoncer', $passage->seance))->assertOk();

    foreach (User::query()->where('role', 'doctorant')->get() as $compte) {
        Notification::assertSentTo($compte, AnnonceSoutenance::class, function (AnnonceSoutenance $n) use (&$attentes): bool {
            $attentes[] = $n->delay['mail'];

            return true;
        });
    }
    expect(collect($attentes)->sort()->values()->all())->toBe([0, RythmeEnvoi::INTERVALLE_SECONDES]);
});

/** Soutenance déjà tenue, prête à être évaluée. */
function soutenanceTenue(Doctorant $doctorant, EquipeAccueil $equipe): Passage
{
    $passage = soutenanceAvecJury($doctorant, $equipe);
    $passage->seance->update(['date' => today()->subDay()]);

    return $passage->fresh();
}

it('lists the defenses to evaluate, then the evaluated ones, in the evaluations', function (): void {
    $aSaisir = soutenanceTenue(doctorantSoutenance($this->equipe, 'TENUE'), $this->equipe);
    soutenanceTenue(doctorantSoutenance($this->equipe, 'EVALUEE'), $this->equipe)->update(['mention' => 'tres_honorable', 'decision_observation' => 'Bravo.']);
    soutenanceAvecJury(doctorantSoutenance($this->equipe, 'FUTURE'), $this->equipe)->seance->update(['date' => today()->addWeek()]);
    soutenanceTenue(doctorantSoutenance($this->equipe, 'ANNULEE'), $this->equipe)->seance->update(['statut' => 'annulee']);

    $this->actingAs($this->admin)->getJson(route('evaluations.soutenances'))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $aSaisir->id)->assertJsonPath('data.0.titre', 'PLANTES MÉDICINALES DU BOENY')
        ->assertJsonPath('compteurs', ['a_evaluer' => 1, 'evaluees' => 1]);
    $this->getJson(route('evaluations.soutenances', ['suivi' => 'evaluees']))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.mention_libelle', 'Très honorable')->assertJsonPath('data.0.observation', 'Bravo.');
    $this->getJson(route('evaluations.soutenances', ['recherche' => 'personne']))->assertOk()->assertJsonCount(0, 'data');
    $this->getJson(route('evaluations.compte'))->assertJsonPath('data.soutenances', 1);
    $this->getJson(route('evaluations.index'))->assertJsonPath('compteurs.soutenances', 1);

    foreach ([$aSaisir->doctorant->user, User::factory()->membreEad($this->equipe)->create()] as $compte) {
        $this->actingAs($compte)->getJson(route('evaluations.soutenances'))->assertForbidden();
    }
});

it('keeps the signed report of the jury with the result, for the school only', function (): void {
    Storage::fake('local');
    $passage = soutenanceTenue(doctorantSoutenance($this->equipe, 'TENUE'), $this->equipe);
    $deposer = fn (UploadedFile $f) => $this->post(route('passages.pv-soutenance.deposer', $passage), ['fichier' => $f], ['Accept' => 'application/json']);

    $this->actingAs($this->admin);
    $deposer(UploadedFile::fake()->create('pv.exe', 10))->assertUnprocessable()->assertJsonValidationErrors('fichier');
    $deposer(UploadedFile::fake()->create('pv jury.pdf', 100, 'application/pdf'))->assertOk()->assertJsonPath('data.pv.nom', 'pv jury.pdf');
    $premier = $passage->fresh()->pv_soutenance_chemin;
    Storage::disk('local')->assertExists($premier);
    $this->get(route('passages.pv-soutenance', $passage))->assertOk();

    $deposer(UploadedFile::fake()->create('pv2.pdf', 100, 'application/pdf'))->assertOk();
    Storage::disk('local')->assertMissing($premier);

    foreach ([$passage->doctorant->user, User::factory()->membreEad($this->equipe)->create()] as $compte) {
        $this->actingAs($compte)->getJson(route('passages.pv-soutenance', $passage))->assertForbidden();
        $this->actingAs($compte)->postJson(route('passages.pv-soutenance.deposer', $passage))->assertForbidden();
        $this->actingAs($compte)->deleteJson(route('passages.pv-soutenance.retirer', $passage))->assertForbidden();
    }

    $second = $passage->fresh()->pv_soutenance_chemin;
    $this->actingAs($this->admin)->deleteJson(route('passages.pv-soutenance.retirer', $passage))->assertOk()->assertJsonPath('data.pv', null);
    Storage::disk('local')->assertMissing($second);
    $this->getJson(route('passages.pv-soutenance', $passage))->assertNotFound();
});

it('does not remove a defense whose result is recorded', function (): void {
    $passage = soutenanceTenue(doctorantSoutenance($this->equipe, 'TENUE'), $this->equipe);
    $passage->update(['mention' => 'honorable']);

    $this->actingAs($this->admin)->deleteJson(route('passages.destroy', $passage))->assertConflict();
    expect($passage->fresh())->not->toBeNull();
});

it('gives the signed notice in the platform to everyone once the defense is announced', function (): void {
    Notification::fake();
    $passage = soutenanceAvecJury(doctorantSoutenance($this->equipe, 'PRET'), $this->equipe);
    $lecteur = doctorantSoutenance($this->equipe, 'LECTEUR');
    $membre = User::factory()->membreEad(EquipeAccueil::factory()->create())->create();
    $adresse = route('soutenances.avis-public', $passage);

    $this->actingAs($lecteur->user)->getJson($adresse)->assertForbidden();
    $this->actingAs($passage->doctorant->user)->getJson($adresse)->assertNotFound();

    $this->actingAs($this->admin)->postJson(route('seances.annoncer', $passage->seance))->assertOk();
    foreach ([$lecteur->user, $membre] as $compte) {
        $url = $this->actingAs($compte)->getJson(route('seances.show', $passage->seance))->assertOk()->json('data.passages.0.avis_url');
        expect($url)->toBe("/telechargements/soutenances/{$passage->id}/avis.pdf");
        $pdf = $this->get($url)->assertOk();
        expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')->and($pdf->getContent())->toStartWith('%PDF');
    }

    $passage->intervenants()->detach();
    $this->actingAs($lecteur->user)->getJson(route('seances.show', $passage->seance))->assertJsonPath('data.passages.0.avis_url', null);
    $this->getJson($adresse)->assertNotFound();
});

it('tries the announcement e-mail again later when it fails', function (): void {
    $annonce = new AnnonceSoutenance(Seance::factory()->soutenance()->create());

    expect($annonce->tries)->toBe(3)->and($annonce->backoff)->toBe([120, 600]);
});
