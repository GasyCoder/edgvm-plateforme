<?php

use App\Enums\AvisEvaluation;
use App\Enums\NiveauDoctorat;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\FraisDoctorant;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\ProcesVerbal;
use App\Models\User;
use App\Notifications\ResultatEvaluation;
use App\Notifications\ResultatEvaluationDirecteur;
use App\Support\DirecteurThese;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->travelTo('2026-12-15 10:00');
    $this->annee = anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
});

/** PV hors séance d'un doctorant inscrit cette année au niveau donné. */
function pvEvalue(EquipeAccueil $equipe, string $nom, string $niveau = 'D2', array $pv = []): ProcesVerbal
{
    $doctorant = Doctorant::factory()->dansEquipe($equipe)->create(['nom' => $nom, 'directeur_these' => 'Professeur Tit RASOANANDRASANA Emilienne']);
    Inscription::factory()->for($doctorant)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau(NiveauDoctorat::from($niveau))->create();

    return ProcesVerbal::factory()->create(['passage_id' => null, 'doctorant_id' => $doctorant->id, 'niveau' => $niveau, ...$pv]);
}

it('lists the reports to notify, the notified ones and the follow-ups, with their counts', function (): void {
    $aNotifier = pvEvalue($this->equipe, 'RABE', 'D1', ['admis' => true, 'evalue_le' => '2026-12-10']);
    pvEvalue($this->equipe, 'ZAFY', 'D3', ['avis_comite' => AvisEvaluation::ValideSousReserve, 'resultat_notifie_le' => now(), 'evalue_le' => '2026-12-09']);
    pvEvalue($this->equipe, 'KOTO', 'D2', ['resultat_notifie_le' => now()]);

    $this->actingAs($this->admin)->getJson(route('evaluations.index'))
        ->assertOk()
        ->assertJsonPath('compteurs', ['a_notifier' => 1, 'notifies' => 2, 'suites' => 1])
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $aNotifier->id)
        ->assertJsonPath('data.0.doctorant.nom_complet', $aNotifier->doctorant->nomComplet())
        ->assertJsonPath('data.0.doctorant.equipe', 'EAD 1')
        ->assertJsonPath('data.0.niveau', 'D1')
        ->assertJsonPath('data.0.admis', true)
        ->assertJsonPath('data.0.avis_comite_libelle', 'Validé')
        ->assertJsonPath('data.0.directeur', 'Professeur Tit RASOANANDRASANA Emilienne')
        ->assertJsonPath('data.0.notifie_le', null);

    $this->actingAs($this->admin)->getJson(route('evaluations.index', ['onglet' => 'notifies']))
        ->assertJsonCount(2, 'data')->assertJsonPath('data.0.doctorant.nom_complet', fn (string $nom) => str_starts_with($nom, 'KOTO'));
    $this->actingAs($this->admin)->getJson(route('evaluations.index', ['onglet' => 'suites']))
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.rappels.0.type', 'corrections');
});

it('puts a report back to notify when its result changes after sending', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE', 'D2', ['resultat_notifie_le' => now()]);

    $pv->update(['remarques_ecole' => 'Note interne']);
    expect($pv->fresh()->resultat_a_renvoyer)->toBeFalse();

    $pv->update(['avis_comite' => AvisEvaluation::NonValide]);
    expect($pv->fresh()->resultat_a_renvoyer)->toBeTrue();

    $this->actingAs($this->admin)->getJson(route('evaluations.index'))
        ->assertJsonPath('compteurs.a_notifier', 1)->assertJsonPath('data.0.a_renvoyer', true);
});

it('filters the evaluations by name, level, committee opinion and admission', function (): void {
    pvEvalue($this->equipe, 'RABE', 'D1', ['admis' => true]);
    pvEvalue($this->equipe, 'ZAFY', 'D2', ['admis' => false, 'avis_comite' => AvisEvaluation::NonValide]);
    pvEvalue($this->equipe, 'KOTO', 'D3', ['admis' => null]);
    $liste = fn (array $filtres) => $this->actingAs($this->admin)->getJson(route('evaluations.index', $filtres))->json('data.*.doctorant.nom_complet');

    expect($liste(['recherche' => 'zaf']))->toHaveCount(1)
        ->and($liste(['niveau' => 'D3']))->toHaveCount(1)
        ->and($liste(['avis' => 'non_valide']))->toHaveCount(1)
        ->and($liste(['admis' => 'oui']))->toHaveCount(1)
        ->and($liste(['admis' => 'non']))->toHaveCount(1)
        ->and($liste(['admis' => 'aucun']))->toHaveCount(1);
});

it('shows the enrolment created for the next year when the student is admitted', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE', 'D1', ['admis' => true]);
    $suivante = AnneeUniversitaire::factory()->rentree(2027)->create();
    Inscription::factory()->for($pv->doctorant)->for($suivante, 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create(['statut' => 'en_attente']);

    $this->actingAs($this->admin)->getJson(route('evaluations.index'))
        ->assertJsonPath('data.0.inscription_suivante', ['annee' => '2027-2028', 'niveau' => 'D2', 'statut_libelle' => 'En attente']);
});

it('keeps the evaluations page for the school', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE');

    $this->actingAs($pv->doctorant->user)->getJson(route('evaluations.index'))->assertForbidden();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->getJson(route('evaluations.index'))->assertForbidden();
});

it('finds the thesis director among the team members whatever the titles written on the file', function (string $directeur, ?string $email): void {
    MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RASOANANDRASANA Emilienne', 'email' => 'emilienne@exemple.mg']);

    expect(DirecteurThese::trouver($directeur)?->email)->toBe($email);
})->with([
    'titres longs' => ['Professeur Tit RASOANANDRASANA Emilienne', 'emilienne@exemple.mg'],
    'abrégé et accents' => ['Pr. Rasoanandrasana Émilienne', 'emilienne@exemple.mg'],
    'docteur HDR' => ['Docteur HDR RASOANANDRASANA Emilienne', 'emilienne@exemple.mg'],
    'autre personne' => ['Professeur RAKOTO Jean', null],
    'vide' => ['', null],
]);

it('splits a director written on the file into a title and a name', function (): void {
    expect(DirecteurThese::decouper('Professeur Titulaire RASOANARIVO Rivoharinala'))->toBe(['titre' => 'Professeur Titulaire', 'nom' => 'RASOANARIVO Rivoharinala'])
        ->and(DirecteurThese::decouper('RAKOTO Jean'))->toBe(['titre' => null, 'nom' => 'RAKOTO Jean']);
});

it('lists the recipients of the chosen reports, with the director e-mail when known', function (): void {
    MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RASOANANDRASANA Emilienne', 'email' => 'emilienne@exemple.mg']);
    $connu = pvEvalue($this->equipe, 'RABE');
    $inconnu = pvEvalue($this->equipe, 'ZAFY');
    $inconnu->doctorant->update(['directeur_these' => 'Docteur INCONNU Paul']);

    $this->actingAs($this->admin)->getJson(route('evaluations.destinataires', ['ids' => [$connu->id, $inconnu->id]]))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $connu->id)
        ->assertJsonPath('data.0.email', $connu->doctorant->user->email)
        ->assertJsonPath('data.0.directeur', 'Professeur Tit RASOANANDRASANA Emilienne')
        ->assertJsonPath('data.0.directeur_email', 'emilienne@exemple.mg')
        ->assertJsonPath('data.1.directeur_email', null);

    $this->actingAs($connu->doctorant->user)->getJson(route('evaluations.destinataires', ['ids' => [$connu->id]]))->assertForbidden();
    $this->actingAs($this->admin)->getJson(route('evaluations.destinataires', ['ids' => [999]]))->assertUnprocessable();
});

it('sends the result to the student, in the bell and by e-mail, and marks the report as notified', function (): void {
    Notification::fake();
    $pv = pvEvalue($this->equipe, 'RABE');

    $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), ['ids' => [$pv->id], 'directeur_en_copie' => false, 'message' => 'Félicitations.'])
        ->assertOk()->assertJsonPath('message', 'Résultat envoyé à 1 doctorant.');

    Notification::assertSentTo($pv->doctorant->user, ResultatEvaluation::class, fn (ResultatEvaluation $n, array $canaux) => $canaux === ['database', 'mail']);
    Notification::assertSentOnDemandTimes(ResultatEvaluationDirecteur::class, 0);
    expect($pv->fresh())
        ->resultat_notifie_le->not->toBeNull()
        ->resultat_notifie_par->toBe($this->admin->id)
        ->directeur_en_copie->toBeFalse()
        ->resultat_a_renvoyer->toBeFalse();
});

it('writes the committee opinion, the admission and the follow-ups, and attaches the report without the school remarks', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE', 'D3', [
        'avis_comite' => AvisEvaluation::ValideSousReserve, 'admis' => false, 'derogation_a_deposer' => true,
        'remarques_ecole' => 'Note interne de la scolarité', 'evalue_le' => '2026-12-10',
    ]);
    $notification = new ResultatEvaluation($pv, 'Passez à la scolarité.');
    $donnees = $notification->toArray($pv->doctorant->user);
    $courriel = $notification->toMail($pv->doctorant->user);

    expect($donnees['message'])->toContain('Validé sous réserve')->toContain('Admis : non')->toContain('Déposer la demande de dérogation')
        ->and(collect($courriel->introLines)->map(fn ($ligne) => (string) $ligne)->implode(' '))->toContain('Passez à la scolarité.')
        ->and($courriel->rawAttachments[0]['name'])->toBe('pv-evaluation-2026-12-10.pdf')
        ->and($notification->htmlPv())->not->toContain('Note interne de la scolarité')
        ->and((string) $courriel->render())->toContain('Validé sous réserve')->toContain('Déposer la demande de dérogation');
    expect((string) (new ResultatEvaluationDirecteur($pv, 'Professeur Tit RASOANANDRASANA Emilienne'))->toMail(new AnonymousNotifiable)->render())
        ->toContain('Bonjour Professeur Tit RASOANANDRASANA Emilienne')->toContain('dont vous dirigez la thèse')->not->toContain('Frais à régler');
});

it('tells an admitted student the enrolment of the next year and the fees to pay', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE', 'D1', ['admis' => true]);
    $suivante = Inscription::factory()->for($pv->doctorant)->for(AnneeUniversitaire::factory()->rentree(2027)->create(), 'anneeUniversitaire')
        ->niveau(NiveauDoctorat::D2)->create(['statut' => 'en_attente']);
    FraisDoctorant::factory()->create(['doctorant_id' => $pv->doctorant_id, 'inscription_id' => $suivante->id, 'montant' => 1_200_000]);

    $notification = new ResultatEvaluation($pv->fresh(), null);

    expect($notification->toArray($pv->doctorant->user)['message'])->toContain('Admis : oui')->toContain('Inscrit en D2 pour 2027-2028')
        ->and(collect($notification->toMail($pv->doctorant->user)->introLines)->map(fn ($ligne) => (string) $ligne)->implode(' '))->toContain("1\u{00A0}200\u{00A0}000");
});

it('sends a copy to the director found among the team members', function (): void {
    Notification::fake();
    MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RASOANANDRASANA Emilienne', 'email' => 'emilienne@exemple.mg']);
    $pv = pvEvalue($this->equipe, 'RABE');

    $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), ['ids' => [$pv->id], 'directeur_en_copie' => true])
        ->assertOk()->assertJsonPath('message', 'Résultat envoyé à 1 doctorant, avec 1 directeur en copie.');

    Notification::assertSentOnDemand(ResultatEvaluationDirecteur::class, fn ($n, array $canaux, $destinataire) => $destinataire->routes['mail'] === 'emilienne@exemple.mg');
    expect($pv->fresh()->directeur_en_copie)->toBeTrue();
});

it('adds a director typed in the dialog to the team members, then sends the copy', function (): void {
    Notification::fake();
    $pv = pvEvalue($this->equipe, 'RABE');
    $pv->doctorant->update(['directeur_these' => 'Docteur INCONNU Paul']);

    $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), [
        'ids' => [$pv->id], 'directeur_en_copie' => true, 'emails_directeurs' => ['Docteur INCONNU Paul' => 'paul@exemple.mg'],
    ])->assertOk();

    expect(MembreEquipe::query()->where('email', 'paul@exemple.mg')->sole())->titre->toBe('Docteur')->nom->toBe('INCONNU Paul')->equipe_accueil_id->toBe($this->equipe->id);
    Notification::assertSentOnDemand(ResultatEvaluationDirecteur::class, fn ($n, array $canaux, $destinataire) => $destinataire->routes['mail'] === 'paul@exemple.mg');
});

it('sends nothing when a director in copy has no e-mail', function (): void {
    Notification::fake();
    $pv = pvEvalue($this->equipe, 'RABE');

    $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), ['ids' => [$pv->id], 'directeur_en_copie' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['emails_directeurs' => 'Professeur Tit RASOANANDRASANA Emilienne']);

    Notification::assertNothingSent();
    expect($pv->fresh()->resultat_notifie_le)->toBeNull();
});

it('notifies a student whose account is not activated yet in the bell only', function (): void {
    Notification::fake();
    $pv = pvEvalue($this->equipe, 'RABE');
    $pv->doctorant->user->update(['actif' => false]);

    $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), ['ids' => [$pv->id], 'directeur_en_copie' => false])->assertOk();

    Notification::assertSentTo($pv->doctorant->user, ResultatEvaluation::class, fn ($n, array $canaux) => $canaux === ['database']);
    expect($pv->fresh()->resultat_notifie_le)->not->toBeNull();
});

it('keeps the sending of results for the school and checks the chosen reports', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE');

    $this->actingAs($pv->doctorant->user)->postJson(route('evaluations.notifier'), ['ids' => [$pv->id]])->assertForbidden();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->postJson(route('evaluations.notifier'), ['ids' => [$pv->id]])->assertForbidden();
    $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), ['ids' => [999], 'message' => str_repeat('a', 1001)])
        ->assertUnprocessable()->assertJsonValidationErrors(['ids.0', 'message']);
});

it('counts the reports to notify for the menu badge', function (): void {
    pvEvalue($this->equipe, 'RABE');
    pvEvalue($this->equipe, 'ZAFY', 'D2', ['resultat_notifie_le' => now(), 'resultat_a_renvoyer' => true]);
    $notifie = pvEvalue($this->equipe, 'KOTO', 'D2', ['resultat_notifie_le' => now()]);

    $this->actingAs($this->admin)->getJson(route('evaluations.compte'))->assertOk()->assertExactJson(['data' => ['a_notifier' => 2]]);
    $this->actingAs($notifie->doctorant->user)->getJson(route('evaluations.compte'))->assertForbidden();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->getJson(route('evaluations.compte'))->assertForbidden();
});
