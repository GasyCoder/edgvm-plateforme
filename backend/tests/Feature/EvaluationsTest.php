<?php

use App\Actions\AdmettreCandidat;
use App\Enums\AvisEvaluation;
use App\Enums\NiveauDoctorat;
use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\FraisDoctorant;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\ModeleActe;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use App\Models\Reglage;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\DecisionCandidature;
use App\Notifications\ResultatEvaluation;
use App\Notifications\ResultatEvaluationDirecteur;
use App\Support\DirecteurThese;
use App\Support\EnvoiResultats;
use App\Support\FichesResultat;
use App\Support\GenerateurPdfActes;
use App\Support\LettresAdmission;
use App\Support\ListeCandidats;
use Database\Seeders\ModelesActesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
        ->assertJsonPath('compteurs', ['a_notifier' => 1, 'notifies' => 2, 'suites' => 1, 'candidatures' => 0, 'soutenances' => 0])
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
    'professeur émérite' => ['Professeur Émérite RASOANANDRASANA Emilienne', 'emilienne@exemple.mg'],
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

it('refuses to send any result while the school has locked the sending during the evaluations', function (): void {
    Notification::fake();
    $pv = pvEvalue($this->equipe, 'RABE');

    $this->actingAs($this->admin)->putJson(route('evaluations.envoi'), ['bloque' => true])
        ->assertOk()->assertJsonPath('data.bloque', true)->assertJsonPath('data.par', $this->admin->name);
    $this->getJson(route('evaluations.index'))->assertOk()->assertJsonPath('envoi.bloque', true);

    $this->postJson(route('evaluations.notifier'), ['ids' => [$pv->id]])->assertStatus(423)->assertJsonPath('message', EnvoiResultats::MESSAGE);
    Notification::assertNothingSent();
    expect($pv->fresh()->resultat_notifie_le)->toBeNull()
        ->and(Acte::query()->count())->toBe(0);

    $this->putJson(route('evaluations.envoi'), ['bloque' => false])->assertOk()->assertJsonPath('data.bloque', false)->assertJsonPath('data.le', null);
    $this->postJson(route('evaluations.notifier'), ['ids' => [$pv->id]])->assertOk();
    Notification::assertSentTo($pv->doctorant->user, ResultatEvaluation::class);
});

it('sends a trial of the result to the school only, even while the sending is locked, and records nothing', function (): void {
    Notification::fake();
    $pv = pvEvalue($this->equipe, 'RABE');
    EnvoiResultats::regler(true, $this->admin);
    $avant = $pv->fresh()->getAttributes();

    $this->actingAs($this->admin)->postJson(route('evaluations.essai'), ['id' => $pv->id, 'adresse' => ' Scolarite@Exemple.mg ', 'message' => 'Passez à la scolarité.'])
        ->assertOk()->assertJsonPath('message', "Essai envoyé à scolarite@exemple.mg seulement, pas à {$pv->doctorant->nomComplet()}.");

    Notification::assertNotSentTo($pv->doctorant->user, ResultatEvaluation::class);
    Notification::assertCount(1);
    Notification::assertSentOnDemand(ResultatEvaluation::class, function (ResultatEvaluation $n, array $canaux, $destinataire): bool {
        $courriel = $n->toMail($destinataire);
        expect($courriel->subject)->toStartWith('Essai : Notification')
            ->and((string) $courriel->introLines[0])->toContain('Ceci est un essai')
            ->and($courriel->rawAttachments)->toHaveCount(1)
            ->and($courriel->rawAttachments[0]['name'])->toBe('fiche-evaluation-essai.pdf')
            ->and($courriel->rawAttachments[0]['data'])->toStartWith('%PDF');

        return $destinataire->routes['mail'] === 'scolarite@exemple.mg' && $canaux === ['mail'] && $n->messageScolarite === 'Passez à la scolarité.';
    });
    expect($pv->fresh()->getAttributes())->toBe($avant)
        ->and(Acte::query()->count())->toBe(0)
        ->and($pv->doctorant->user->notifications()->count())->toBe(0);

    /* L'essai ne change rien au vrai envoi : premier numéro de l'année, résultat envoyé au doctorant */
    EnvoiResultats::regler(false, $this->admin);
    $this->postJson(route('evaluations.notifier'), ['ids' => [$pv->id]])->assertOk();
    Notification::assertSentTo($pv->doctorant->user, ResultatEvaluation::class, fn (ResultatEvaluation $n): bool => ! $n->essai);
    expect(Acte::query()->sole()->numero)->toEndWith('/000001');
});

it('refuses a trial sent to the student, to a wrong address, or asked by someone else than the school', function (): void {
    Notification::fake();
    $pv = pvEvalue($this->equipe, 'RABE');
    $membre = User::factory()->membreEad($this->equipe)->create();

    $this->actingAs($this->admin);
    $this->postJson(route('evaluations.essai'), ['id' => $pv->id, 'adresse' => mb_strtoupper($pv->doctorant->user->email)])
        ->assertUnprocessable()->assertJsonValidationErrors(['adresse' => "C'est l'adresse du doctorant"]);
    $this->postJson(route('evaluations.essai'), ['id' => $pv->id, 'adresse' => 'pas une adresse'])->assertUnprocessable()->assertJsonValidationErrors('adresse');
    $this->postJson(route('evaluations.essai'), ['id' => 999999, 'adresse' => 'scolarite@exemple.mg'])->assertUnprocessable()->assertJsonValidationErrors('id');
    foreach ([$membre, $pv->doctorant->user] as $utilisateur) {
        $this->actingAs($utilisateur)->postJson(route('evaluations.essai'), ['id' => $pv->id, 'adresse' => 'scolarite@exemple.mg'])->assertForbidden();
    }
    Notification::assertNothingSent();
});

it('lets only the school lock or unlock the sending of the results', function (): void {
    $membre = User::factory()->membreEad($this->equipe)->create();
    $doctorant = pvEvalue($this->equipe, 'RABE')->doctorant->user;

    foreach ([$membre, $doctorant] as $utilisateur) {
        $this->actingAs($utilisateur)->putJson(route('evaluations.envoi'), ['bloque' => true])->assertForbidden();
    }
    $this->actingAs($this->admin)->putJson(route('evaluations.envoi'), [])->assertUnprocessable()->assertJsonValidationErrors('bloque');
    expect(EnvoiResultats::estBloque())->toBeFalse();
});

it('sends the e-mail of the result to another address typed by the school only, without the bell of the student', function (): void {
    Notification::fake();
    $pv = pvEvalue($this->equipe, 'RABE');
    $autre = pvEvalue($this->equipe, 'BEZARA');

    $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), [
        'ids' => [$pv->id, $autre->id], 'directeur_en_copie' => false,
        'adresses' => [$pv->id => ' Rabe.Perso@Gmail.com ', $autre->id => $autre->doctorant->user->email],
    ])->assertOk()->assertJsonPath('message', 'Résultat envoyé à 2 doctorants (à une autre adresse).')->assertJsonPath('autres_adresses', 1);

    Notification::assertNotSentTo($pv->doctorant->user, ResultatEvaluation::class);
    Notification::assertSentOnDemand(ResultatEvaluation::class, fn (ResultatEvaluation $n, array $canaux, $destinataire) => $destinataire->routes['mail'] === 'rabe.perso@gmail.com' && $canaux === ['mail'] && $n->pv->is($pv));
    Notification::assertSentOnDemandTimes(ResultatEvaluation::class, 1);
    Notification::assertSentTo($autre->doctorant->user, ResultatEvaluation::class, fn (ResultatEvaluation $n, array $canaux) => $canaux === ['database', 'mail']);
    expect($pv->fresh()->resultat_notifie_le)->not->toBeNull();

    $courriel = (new ResultatEvaluation($pv, adresse: 'rabe.perso@gmail.com'))->toMail(new AnonymousNotifiable);
    expect($courriel->subject)->toContain('Notification d')->and($courriel->rawAttachments)->toHaveCount(1);
});

it('sends the e-mail to the address of an account never activated when the school types it, and refuses a wrong address', function (): void {
    Notification::fake();
    $pv = pvEvalue($this->equipe, 'RABE');
    $pv->doctorant->user->update(['actif' => false]);
    $adresse = $pv->doctorant->user->email;

    $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), ['ids' => [$pv->id], 'adresses' => [$pv->id => 'pas une adresse']])
        ->assertUnprocessable()->assertJsonValidationErrors(["adresses.{$pv->id}" => 'Adresse e-mail non valide.']);
    Notification::assertNothingSent();

    $this->postJson(route('evaluations.notifier'), ['ids' => [$pv->id], 'adresses' => [$pv->id => $adresse]])->assertOk();
    Notification::assertSentOnDemand(ResultatEvaluation::class, fn ($n, array $canaux, $destinataire) => $destinataire->routes['mail'] === mb_strtolower($adresse));
    Notification::assertNotSentTo($pv->doctorant->user, ResultatEvaluation::class);
});

it('writes the committee opinion, the admission and the follow-ups, and attaches the report without the school remarks', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE', 'D3', [
        'avis_comite' => AvisEvaluation::ValideSousReserve, 'admis' => false, 'derogation_a_deposer' => true,
        'remarques_ecole' => 'Note interne de la scolarité', 'evalue_le' => '2026-12-10',
    ]);
    $notification = new ResultatEvaluation($pv, 'Passez à la scolarité.');
    $donnees = $notification->toArray($pv->doctorant->user);
    $courriel = $notification->toMail($pv->doctorant->user);

    expect($donnees['message'])->toContain('Validé sous réserve')->not->toContain('Décision du Conseil')->not->toContain('Non admis')->toContain('Déposer la demande de dérogation')
        ->and(collect($courriel->introLines)->map(fn ($ligne) => (string) $ligne)->implode(' '))->toContain('Passez à la scolarité.')
        ->and($courriel->subject)->toBe("Notification de l'avis du comité de suivi de thèse, EDGVM")
        ->and($courriel->rawAttachments[0]['name'])->toBe('fiche-evaluation-2026-12-10.pdf')
        ->and(FichesResultat::html(collect([$pv])))->not->toContain('Note interne de la scolarité')
        ->and((string) $courriel->render())->toContain('>Validé sous réserve</strong>')->toContain('procédure de dérogation')->toContain('Suites à donner')
        ->not->toContain('décision')->not->toContain('Non admis')
        ->toContain("Votre fiche d'évaluation est jointe à cet e-mail. Elle consigne les observations et les recommandations du comité de suivi.")->toContain('Déposer la demande de dérogation')->not->toContain('Résultat de votre évaluation');
    expect((string) (new ResultatEvaluationDirecteur($pv, 'Professeur Tit RASOANANDRASANA Emilienne'))->toMail(new AnonymousNotifiable)->render())
        ->toContain('Professeur Tit RASOANANDRASANA Emilienne,')->toContain('placée sous votre direction')->toContain('considération distinguée')
        ->not->toContain('Frais à régler')->not->toContain('Décision du Conseil')->not->toContain('Non admis');
});

it('tells an admitted student the enrolment of the next year and the fees to pay', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE', 'D1', ['admis' => true]);
    $suivante = Inscription::factory()->for($pv->doctorant)->for(AnneeUniversitaire::factory()->rentree(2027)->create(), 'anneeUniversitaire')
        ->niveau(NiveauDoctorat::D2)->create(['statut' => 'en_attente']);
    FraisDoctorant::factory()->create(['doctorant_id' => $pv->doctorant_id, 'inscription_id' => $suivante->id, 'montant' => 1_200_000]);

    $notification = new ResultatEvaluation($pv->fresh(), null);

    expect($notification->toArray($pv->doctorant->user)['message'])->toContain('Décision du Conseil : Admis en D2 pour l\'année universitaire 2027-2028')->toContain('Inscrit en D2 pour 2027-2028')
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

    $this->actingAs($this->admin)->getJson(route('evaluations.compte'))->assertOk()->assertExactJson(['data' => ['a_notifier' => 2, 'candidatures' => 0, 'soutenances' => 0]]);
    $this->actingAs($notifie->doctorant->user)->getJson(route('evaluations.compte'))->assertForbidden();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->getJson(route('evaluations.compte'))->assertForbidden();
});

/** Passage d'un candidat à une présentation de projet (tenue le 10 décembre par défaut). */
function candidature(EquipeAccueil $equipe, string $nom, ?string $decision, array $passage = [], array $seance = [], string $statut = 'candidat'): Passage
{
    $presentation = Seance::factory()->create(['type' => 'presentation_projet', 'titre' => 'Présentation de projet', 'date' => '2026-12-10', 'heure_debut' => '08:00', ...$seance]);
    $date = $presentation->date->toDateString();

    return Passage::factory()->for($presentation)
        ->for(Doctorant::factory()->dansEquipe($equipe)->create(['nom' => $nom, 'statut' => $statut, 'sujet_these' => 'Plantes du Boeny']))
        ->entre("{$date} 08:00", "{$date} 08:30")
        ->create(['decision' => $decision, ...$passage]);
}

it('lists the candidacies to follow up and the followed ones, with their state', function (): void {
    $aSaisir = candidature($this->equipe, 'ANDRY', null);
    $aAdmettre = candidature($this->equipe, 'BAKO', 'admis', ['decision_observation' => 'Bon projet.']);
    $aInformer = candidature($this->equipe, 'CELA', 'ajourne');
    candidature($this->equipe, 'DERA', 'non_admis', ['decision_notifiee_le' => now()]);
    candidature($this->equipe, 'ENA', 'admis', statut: 'actif');
    candidature($this->equipe, 'FUTUR', null, seance: ['date' => '2026-12-20']);
    candidature($this->equipe, 'ANNULE', null, seance: ['statut' => 'annulee']);
    pvEvalue($this->equipe, 'RABE', 'D2');
    $aAdmettre->intervenants()->attach(MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RABE Hery'])->id, ['role' => 'jury']);

    $this->actingAs($this->admin)->getJson(route('evaluations.candidatures'))
        ->assertOk()
        ->assertJsonPath('compteurs', ['a_evaluer' => 1, 'a_traiter' => 2, 'envoyees' => 2])
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $aSaisir->id)
        ->assertJsonPath('data.0.etat', 'decision_a_saisir')
        ->assertJsonPath('data.0.renvoi', null);

    $this->actingAs($this->admin)->getJson(route('evaluations.candidatures', ['suivi' => 'a_traiter']))
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.*.etat', ['a_admettre', 'a_informer'])
        ->assertJsonPath('data.0.doctorant.id', $aAdmettre->doctorant->uuid)
        ->assertJsonPath('data.0.doctorant.nom_complet', $aAdmettre->doctorant->nomComplet())
        ->assertJsonPath('data.0.doctorant.equipe', 'EAD 1')
        ->assertJsonPath('data.0.doctorant.sujet_these', 'PLANTES DU BOENY')
        ->assertJsonPath('data.0.seance.id', $aAdmettre->seance->id)
        ->assertJsonPath('data.0.seance.date', '2026-12-10')
        ->assertJsonPath('data.0.decision', 'admis')
        ->assertJsonPath('data.0.decision_libelle', 'Admis')
        ->assertJsonPath('data.0.observation', 'Bon projet.')
        ->assertJsonPath('data.0.jury', ['Pr RABE Hery'])
        ->assertJsonPath('data.1.id', $aInformer->id);

    $this->actingAs($this->admin)->getJson(route('evaluations.candidatures', ['suivi' => 'envoyees']))
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.*.etat', ['informe', 'admis'])
        ->assertJsonPath('data.*.renvoi', ['decision', null]);
    $this->actingAs($this->admin)->getJson(route('evaluations.candidatures', ['suivi' => 'a_traiter', 'recherche' => 'bako']))
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $aAdmettre->id)
        ->assertJsonPath('compteurs', ['a_evaluer' => 0, 'a_traiter' => 1, 'envoyees' => 0]);

    $this->actingAs($this->admin)->getJson(route('evaluations.index'))->assertJsonPath('compteurs.candidatures', 3);
    $this->actingAs($this->admin)->getJson(route('evaluations.compte'))->assertExactJson(['data' => ['a_notifier' => 1, 'candidatures' => 3, 'soutenances' => 0]]);
});

it('informs one adjourned candidate of the decision, once', function (): void {
    Notification::fake();
    $passage = candidature($this->equipe, 'CELA', 'ajourne', ['decision_observation' => 'Préciser la méthodologie.']);

    $this->actingAs($this->admin)->postJson(route('passages.informer', $passage))
        ->assertOk()
        ->assertJsonPath('message', fn (string $m) => str_contains($m, 'informé'))
        ->assertJsonPath('data.etat', 'informe');

    Notification::assertSentTo($passage->doctorant->user, DecisionCandidature::class);
    expect($passage->fresh()->decision_notifiee_le)->not->toBeNull();
    $this->actingAs($this->admin)->postJson(route('passages.informer', $passage))->assertUnprocessable()->assertJsonPath('message', 'Ce candidat a déjà été informé.');
});

it('refuses to inform an admitted candidate, one without decision, or a passage outside a presentation', function (): void {
    Notification::fake();
    $admis = candidature($this->equipe, 'BAKO', 'admis');
    $sansDecision = candidature($this->equipe, 'ANDRY', null);
    $seminaire = Passage::factory()->for(Seance::factory()->create(['date' => '2026-12-10']))->create();

    $this->actingAs($this->admin)->postJson(route('passages.informer', $admis))->assertUnprocessable()->assertJsonPath('message', 'Un candidat admis ne s\'informe pas : admettez-le.');
    $this->actingAs($this->admin)->postJson(route('passages.informer', $sansDecision))->assertUnprocessable()->assertJsonPath('message', 'Saisissez d\'abord la décision du jury.');
    $this->actingAs($this->admin)->postJson(route('passages.informer', $seminaire))->assertUnprocessable();
    Notification::assertNothingSent();
});

it('keeps the candidacies away from the other roles', function (): void {
    $passage = candidature($this->equipe, 'CELA', 'ajourne');
    $membre = User::factory()->membreEad($this->equipe)->create();
    $doctorant = Doctorant::factory()->dansEquipe($this->equipe)->create()->user;

    foreach ([$membre, $doctorant, $passage->doctorant->user] as $utilisateur) {
        $this->actingAs($utilisateur)->getJson(route('evaluations.candidatures'))->assertForbidden();
        $this->actingAs($utilisateur)->postJson(route('passages.informer', $passage))->assertForbidden();
    }
    expect($passage->fresh()->decision_notifiee_le)->toBeNull();
});

/** Noms des pièces jointes sans leur numéro : « fiche-evaluation », « lettre-admission »... */
function piecesJointes(MailMessage $courriel): array
{
    return collect($courriel->rawAttachments)->pluck('name')->map(fn (string $nom) => Str::before($nom, '-EDGVM'))->sort()->values()->all();
}

it('sends the student and the director only the signed evaluation sheet, without an admission letter even when admitted to the next level', function (): void {
    Notification::fake();
    $this->seed(ModelesActesSeeder::class);
    MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RASOANANDRASANA Emilienne', 'email' => 'emilienne@exemple.mg']);
    $pv = pvEvalue($this->equipe, 'RABE', 'D1', [
        'admis' => true, 'avis_comite' => AvisEvaluation::Valide, 'credits_accordes' => 120,
        'remarques_generales' => 'Bon travail de terrain.', 'remarques_ecole' => 'Note interne de la scolarité', 'evalue_le' => '2026-12-10',
    ]);
    Inscription::factory()->for($pv->doctorant)->for(AnneeUniversitaire::factory()->rentree(2027)->create(), 'anneeUniversitaire')
        ->niveau(NiveauDoctorat::D2)->create(['statut' => 'en_attente']);

    $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), ['ids' => [$pv->id], 'directeur_en_copie' => true])->assertOk();

    $actes = Acte::query()->with('modele')->where('doctorant_id', $pv->doctorant_id)->get()->keyBy(fn (Acte $acte) => $acte->modele->code);
    expect($actes->keys()->all())->toBe(['fiche-evaluation-doctorant'])
        ->and($actes->every(fn (Acte $acte) => $acte->modele->inclure_signature && $acte->delivre_par === $this->admin->id))->toBeTrue()
        ->and($actes['fiche-evaluation-doctorant']->contenu)->toContain('RABE')->toContain('Avis du comité de suivi : <strong>Validé</strong>')
        ->toContain("Décision du Conseil de l'École Doctorale : <strong>Admis en D2 pour l'année universitaire 2027-2028</strong>")
        ->toContain('Bon travail de terrain')->toContain('10 décembre 2026')->not->toContain('Note interne de la scolarité');

    Notification::assertSentTo($pv->doctorant->user, ResultatEvaluation::class,
        fn (ResultatEvaluation $n) => piecesJointes($n->toMail($pv->doctorant->user)) === ['fiche-evaluation']);
    expect(ResultatEvaluation::piecesJointes($actes['fiche-evaluation-doctorant'], 'Votre'))->toBe("Votre fiche d'évaluation, signée, est jointe à cet e-mail.");
    Notification::assertSentOnDemand(ResultatEvaluationDirecteur::class,
        fn (ResultatEvaluationDirecteur $n) => piecesJointes($n->toMail(new AnonymousNotifiable)) === ['fiche-evaluation']);
});

it('sends only the evaluation sheet to a student who is not admitted', function (): void {
    Notification::fake();
    $this->seed(ModelesActesSeeder::class);
    $pv = pvEvalue($this->equipe, 'RABE', 'D2', ['admis' => false, 'avis_comite' => AvisEvaluation::NonValide]);

    $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), ['ids' => [$pv->id], 'directeur_en_copie' => false])->assertOk();

    expect(Acte::query()->where('doctorant_id', $pv->doctorant_id)->count())->toBe(1);
    Notification::assertSentTo($pv->doctorant->user, ResultatEvaluation::class,
        fn (ResultatEvaluation $n) => piecesJointes($n->toMail($pv->doctorant->user)) === ['fiche-evaluation']);
});

it('writes the admission to the next level in the words of the school, with the deadline of the registrations', function (): void {
    Notification::fake();
    $this->seed(ModelesActesSeeder::class);
    Reglage::definir('inscription.date_limite', '2027-01-15');
    $pv = pvEvalue($this->equipe, 'RABE', 'D1', ['admis' => true, 'avis_comite' => AvisEvaluation::Valide]);
    $pv->doctorant->update(['genre' => 'F']);
    Inscription::factory()->for($pv->doctorant)->for(AnneeUniversitaire::factory()->rentree(2027)->create(), 'anneeUniversitaire')
        ->niveau(NiveauDoctorat::D2)->create(['statut' => 'en_attente']);

    $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), ['ids' => [$pv->id], 'directeur_en_copie' => false])->assertOk();

    Notification::assertSentTo($pv->doctorant->user, ResultatEvaluation::class, function (ResultatEvaluation $n) use ($pv): bool {
        $courriel = $n->toMail($pv->doctorant->user);
        $lignes = collect($courriel->introLines)->map(fn ($ligne): string => strip_tags((string) $ligne))->all();

        return str_starts_with($courriel->subject, "Notification d'admission en deuxième année de doctorat (D2), ")
            && $courriel->greeting === 'Madame '.$pv->doctorant->nomComplet().','
            && $lignes[0] === 'Nous avons le plaisir de vous informer que votre admission en deuxième année de doctorat (D2) au sein de l&#039;École Doctorale Génie du Vivant et Modélisation (EDGVM) est validée.'
            && $lignes[1] === "Les démarches de réinscription administrative sont d'ores et déjà ouvertes. Nous vous invitons à finaliser votre dossier de réinscription auprès de la scolarité avant la date limite fixée au 15 janvier 2027."
            && $lignes[2] === 'Veuillez consulter sur notre plateforme, dans le menu « Documents », toutes les pièces à fournir pour votre réinscription.'
            && str_contains($lignes[3], 'D2 pour 2027-2028')
            && $lignes[4] === "Restant à votre disposition pour tout renseignement complémentaire, nous vous prions d'agréer, Madame, l'expression de nos salutations distinguées."
            && piecesJointes($courriel) === ['fiche-evaluation'];
    });

    Reglage::definir('inscription.date_limite', null);
    $pv->doctorant->update(['genre' => null]);
    $courriel = (new ResultatEvaluation($pv->fresh()))->toMail($pv->doctorant->user);
    expect($courriel->greeting)->toBe('Madame, Monsieur '.$pv->doctorant->nomComplet().',')
        ->and((string) $courriel->introLines[1])->toEndWith('auprès de la scolarité.');
});

it('notifies the decision of the council in the words of the school to a student who is not admitted to the next level', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE', 'D2', ['admis' => false, 'ajourne' => true, 'avis_comite' => AvisEvaluation::NonValide]);
    $pv->doctorant->update(['genre' => 'F']);
    $courriel = (new ResultatEvaluation($pv->fresh(), 'Nouvelle présentation en mars.'))->toMail($pv->doctorant->user);

    expect($courriel->subject)->toBe("Notification de la décision du Conseil de l'École Doctorale, EDGVM")
        ->and($courriel->greeting)->toBe('Madame '.$pv->doctorant->nomComplet().',')
        ->and(collect($courriel->introLines)->implode(' '))->not->toContain('pièces à fournir')
        ->and((string) $courriel->introLines[0])->toContain('la décision rendue par le Conseil de l')->toContain('<strong>Ajournée</strong>')
        ->and((string) $courriel->render())->toContain('Nouvelle présentation en mars.')->toContain('salutations distinguées')->not->toContain('Résultat de votre évaluation')->not->toContain('dérogation')
        ->and($courriel->rawAttachments[0]['name'])->toStartWith('fiche-evaluation-');

    $pv->update(['ajourne' => false, 'admis' => null]);
    expect((string) (new ResultatEvaluation($pv->fresh()))->toMail($pv->doctorant->user)->introLines[0])
        ->toContain('l&#039;avis émis par le comité de suivi de thèse')->toContain('<strong>Non validé</strong>');
});

it('resends the same acts, and replaces them when the evaluation changed', function (): void {
    Notification::fake();
    $this->seed(ModelesActesSeeder::class);
    $pv = pvEvalue($this->equipe, 'RABE', 'D2', ['admis' => false, 'remarques_generales' => 'À compléter.']);
    $envoyer = fn () => $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), ['ids' => [$pv->id], 'directeur_en_copie' => false])->assertOk();

    $envoyer();
    $envoyer();
    expect(Acte::query()->where('doctorant_id', $pv->doctorant_id)->count())->toBe(1);

    $pv->update(['remarques_generales' => 'Chapitre 3 à reprendre.']);
    $envoyer();

    $actes = Acte::query()->where('doctorant_id', $pv->doctorant_id)->orderBy('id')->get();
    expect($actes)->toHaveCount(2)
        ->and($actes[0]->annule_le)->not->toBeNull()
        ->and($actes[1]->annule_le)->toBeNull()
        ->and($actes[1]->contenu)->toContain('Chapitre 3 à reprendre');
});

it('replaces a sheet whose template changed since it was delivered', function (): void {
    Notification::fake();
    $this->seed(ModelesActesSeeder::class);
    $pv = pvEvalue($this->equipe, 'RABE', 'D2', ['admis' => false]);
    $envoyer = fn () => $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), ['ids' => [$pv->id], 'directeur_en_copie' => false])->assertOk();

    $envoyer();
    ModeleActe::query()->where('code', 'fiche-evaluation-doctorant')->sole()->update(['corps' => '<p>Doctorant : <strong>{{nom_complet}}</strong></p><p>Fiche revue</p>']);
    $envoyer();

    $actes = Acte::query()->where('doctorant_id', $pv->doctorant_id)->orderBy('id')->get();
    expect($actes)->toHaveCount(2)
        ->and($actes[0]->annule_le)->not->toBeNull()
        ->and($actes[1]->contenu)->toContain('Fiche revue');
});

it('exports the filled sheet of a student to Word, with the title of the school and the result of the report', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE & FILS', 'D1', [
        'admis' => true, 'articles_publies' => 0, 'formations_suivies' => 2, 'credits_accordes' => null,
        'remarques_generales' => 'Bon travail.', 'observation_comite' => 'Bon travail', 'remarques_ecole' => 'Note interne', 'evalue_le' => '2026-12-14',
    ]);
    $passage = Passage::factory()->for(Seance::factory()->create(['type' => 'etat_avancement', 'date' => '2026-12-14', 'lieu' => 'Salle 3']))
        ->for($pv->doctorant)->entre('2026-12-14 17:10', '2026-12-14 17:20')->create();
    $passage->intervenants()->attach(MembreEquipe::factory()->create(['titre' => 'Dr', 'nom' => 'ANDRIA Hery']), ['role' => 'moderateur', 'ordre' => 2]);
    $passage->intervenants()->attach(MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'TSIMANGA Paul']), ['role' => 'moderateur', 'ordre' => 1]);
    $pv->update(['passage_id' => $passage->id]);
    Inscription::factory()->for($pv->doctorant)->for(AnneeUniversitaire::factory()->rentree(2027)->create(), 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create();

    $reponse = $this->actingAs($this->admin)->get(route('evaluations.export-doctorants', ['format' => 'docx', 'ids' => [$pv->id]]))->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    expect($reponse->headers->get('Content-Disposition'))->toContain('fiche-evaluation-rabe')->toContain('.docx')
        ->and($reponse->headers->get('Cache-Control'))->toContain('no-store');

    $word = $reponse->streamedContent();
    expect(texteWord($word, 'word/header1.xml'))->toContain("REPOBLIKAN'I MADAGASIKARA")
        ->and(texteWord($word))->toContain("FICHE D'ÉVALUATION DU RAPPORT DE L'ÉTAT D'AVANCEMENT")->toContain('RABE & FILS')
        ->toContain("Date d'audition : 14 décembre 2026Heure d'audition : 17h10L'audition s'est déroulée en PRESENTIEL")
        ->toContain('Examinateur 1 : Pr TSIMANGA Paul')->toContain('Examinateur 2 : Dr ANDRIA Hery')
        ->toContain('Avis du comité de suivi : Validé')->toContain('Remarques et recommandations : Bon travail')
        ->toContain("Décision du Conseil de l'École Doctorale : Admis en D2 pour l'année universitaire 2027-2028")
        ->not->toContain('Bon travail. Bon travail')->not->toContain('co-directeur')->not->toContain('Note interne')
        ->and(texteWord($word))->toContain("D'AVANCEMENT(Cette fiche sera jointe au dossier du Doctorant)Doctorant(e) : ")
        ->and(substr_count(texteWord($word, 'word/document.xml', brut: true), '<w:numId w:val="1"/>'))->toBe(3)
        ->and(texteWord($word, 'word/numbering.xml', brut: true))->toContain('<w:numFmt w:val="bullet"/>');
});

it('prints the opinion on the thesis document and the trainings on the sheet, never the remarks reserved to the school', function (array $champs, ?string $attendu): void {
    Notification::fake();
    $this->seed(ModelesActesSeeder::class);
    $pv = pvEvalue($this->equipe, 'ANDRY', 'D3', ['remarques_ecole' => 'Partie chimique en décembre', ...$champs]);
    $ligne = 'Évaluation du document de la thèse : ';

    $word = texteWord($this->actingAs($this->admin)->get(route('evaluations.export-doctorants', ['format' => 'docx', 'ids' => [$pv->id]]))->assertOk()->streamedContent());
    $this->postJson(route('evaluations.notifier'), ['ids' => [$pv->id]])->assertOk();
    $acte = strip_tags(Acte::query()->where('doctorant_id', $pv->doctorant_id)->sole()->contenu);

    foreach ([$word, $acte] as $fiche) {
        expect($fiche)->toContain($attendu === null ? "Évaluation du rapport d'avancement" : $ligne.$attendu)->not->toContain('Partie chimique en décembre');
        expect(str_contains($fiche, $ligne))->toBe($attendu !== null);
    }
})->with([
    'opinion and trainings' => [['avis_document' => AvisEvaluation::Valide, 'formations_suivies' => 2], 'Validé. 2 formations suivies'],
    'no training' => [['avis_document' => AvisEvaluation::NonValide, 'formations_suivies' => 0], 'Non validé. Aucune formation suivie'],
    'opinion only' => [['avis_document' => AvisEvaluation::ValideSousReserve, 'formations_suivies' => null], 'Validé sous réserve'],
    'nothing filled in' => [['avis_document' => null, 'formations_suivies' => null], null],
    'thesis project of a D1' => [['version' => 'projet_these', 'avis_document' => AvisEvaluation::Valide, 'formations_suivies' => 2], null],
]);

it('never prints the decision of the council on the sheet of a student with an exemption, granted or requested', function (string $niveau, array $champs, bool $imprimee): void {
    Notification::fake();
    $this->seed(ModelesActesSeeder::class);
    $pv = pvEvalue($this->equipe, 'ANDRY', $niveau, ['admis' => false, 'remarques_generales' => 'Bon travail.', 'observation_comite' => null, ...$champs]);
    $ligne = "Décision du Conseil de l'École Doctorale";

    $word = texteWord($this->actingAs($this->admin)->get(route('evaluations.export-doctorants', ['format' => 'docx', 'ids' => [$pv->id]]))->assertOk()->streamedContent());
    $this->postJson(route('evaluations.notifier'), ['ids' => [$pv->id]])->assertOk();
    $acte = Acte::query()->where('doctorant_id', $pv->doctorant_id)->sole();

    expect(str_contains($word, $ligne))->toBe($imprimee)
        ->and(str_contains($acte->contenu, $ligne))->toBe($imprimee)
        ->and($acte->contenu)->toContain('Avis du comité de suivi')
        ->and($pv->fresh()->decisionConseil())->not->toBeNull();
})->with([
    'already in exemption' => ['D3', ['est_derogation' => true], false],
    'request ticked' => ['D3', ['derogation_a_deposer' => true], false],
    'exemption decided by the council' => ['D3', ['admis' => null, 'decision_texte' => 'Dérogation acceptée'], false],
    'request written in the remarks' => ['D3', ['remarques_generales' => "Derogation à demander,\nChangement de thème"], false],
    'request written in the observation' => ['D3', ['observation_comite' => 'Demande de dérogation'], false],
    'no exemption needed' => ['D3', ['remarques_generales' => 'Pas de dérogation.'], true],
    'D2 without exemption' => ['D2', [], true],
]);

it('leaves the decision to fill in when the committee did not answer, and says when a student is not admitted', function (): void {
    $sansReponse = pvEvalue($this->equipe, 'ANDRY', 'D3', ['admis' => null, 'avis_comite' => AvisEvaluation::Valide]);
    $refuse = pvEvalue($this->equipe, 'BAKO', 'D2', ['admis' => false, 'avis_comite' => AvisEvaluation::NonValide]);

    $word = texteWord($this->actingAs($this->admin)->get(route('evaluations.export-doctorants', ['format' => 'docx', 'ids' => [$sansReponse->id, $refuse->id]]))->assertOk()->streamedContent());

    expect($word)->toContain('École Doctorale : ....')->toContain('École Doctorale : Non admis')
        ->and(substr_count($word, "FICHE D'ÉVALUATION DU RAPPORT"))->toBe(2)
        ->and($word)->not->toContain("Heure d'audition")->not->toContain('Examinateur 1');
});

it('exports the whole filtered tab of students, to PDF or Word', function (): void {
    pvEvalue($this->equipe, 'ANDRY', 'D1');
    pvEvalue($this->equipe, 'BAKO', 'D2');
    pvEvalue($this->equipe, 'CELA', 'D1', ['resultat_notifie_le' => now()]);
    $url = fn (string $format, array $filtres = []): string => route('evaluations.export-doctorants', ['format' => $format, 'tous' => 1, ...$filtres]);

    $tous = texteWord($this->actingAs($this->admin)->get($url('docx'))->assertOk()->streamedContent());
    expect($tous)->toContain('ANDRY')->toContain('BAKO')->not->toContain('CELA');

    expect(texteWord($this->get($url('docx', ['niveau' => 'D1']))->streamedContent()))->toContain('ANDRY')->not->toContain('BAKO')
        ->and(texteWord($this->get($url('docx', ['onglet' => 'notifies']))->streamedContent()))->toContain('CELA')->not->toContain('ANDRY');

    $pdf = $this->get($url('pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->getContent())->toStartWith('%PDF')->and($pdf->headers->get('Content-Disposition'))->toContain('fiches-evaluation-doctorants-2026-12-15.pdf');

    $this->getJson($url('pdf', ['recherche' => 'personne']))->assertNotFound();
});

it('exports the sheets of the decided candidates only, with the title and the decision of their application', function (): void {
    $admis = candidature($this->equipe, 'BAKO', 'admis', ['avis_projet' => 'valide', 'decision_observation' => 'Bon projet de thèse, ambitieux.']);
    $ajourne = candidature($this->equipe, 'CELA', 'ajourne', ['decision_observation' => 'Méthode à préciser.']);
    $refuse = candidature($this->equipe, 'DERA', 'non_admis');
    $aSaisir = candidature($this->equipe, 'ANDRY', null);

    $ids = [$admis->id, $ajourne->id, $refuse->id, $aSaisir->id];
    $word = texteWord($this->actingAs($this->admin)->get(route('evaluations.export-candidats', ['format' => 'docx', 'ids' => $ids]))->assertOk()->streamedContent());

    expect($word)->toContain("FICHE D'EVALUATION POUR CANDIDATURE EN DOCTORAT")->toContain('DOCTORAT(Cette fiche sera jointe au dossier du Doctorant)Candidat(e) : BAKO')->toContain('PLANTES DU BOENY')
        ->toContain('Décision des examinateurs : Projet de recherche validé, Bon projet de thèse, ambitieux')->toContain('École Doctorale : Admission')
        ->toContain('Décision des examinateurs : Méthode à préciser')->toContain('École Doctorale : Ajournement')->toContain('École Doctorale : Refus')
        ->not->toContain('ANDRY');

    $this->get(route('evaluations.export-candidats', ['format' => 'pdf', 'tous' => 1, 'suivi' => 'a_traiter']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->getJson(route('evaluations.export-candidats', ['format' => 'pdf', 'tous' => 1]))->assertNotFound();
});

it('keeps the export of the sheets for the school, and refuses an empty choice or another format', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE');
    $candidat = candidature($this->equipe, 'BAKO', 'admis');

    foreach ([$pv->doctorant->user, User::factory()->membreEad($this->equipe)->create()] as $compte) {
        $this->actingAs($compte)->get(route('evaluations.export-doctorants', ['format' => 'docx', 'ids' => [$pv->id]]))->assertForbidden();
        $this->actingAs($compte)->get(route('evaluations.export-candidats', ['format' => 'pdf', 'ids' => [$candidat->id]]))->assertForbidden();
    }

    $this->actingAs($this->admin)->getJson(route('evaluations.export-doctorants', ['format' => 'docx']))->assertUnprocessable()->assertJsonValidationErrors('ids');
    $this->get('/telechargements/evaluations/doctorants.csv?tous=1')->assertNotFound();
});

it('exports the admission letter of the admitted candidates only, in Word without signature, with a verification code', function (): void {
    $this->seed(ModelesActesSeeder::class);
    $admis = candidature($this->equipe, 'BAKO', 'admis');
    $ajourne = candidature($this->equipe, 'CELA', 'ajourne');

    $reponse = $this->actingAs($this->admin)->get(route('evaluations.export-lettres-admission', ['format' => 'docx', 'ids' => [$admis->id, $ajourne->id]]))->assertOk();
    $word = texteWord($reponse->streamedContent());

    expect($reponse->headers->get('Content-Disposition'))->toContain('lettre-admission-bako')
        ->and($word)->toContain('Objet : Admission en 1ère année de Doctorat')->toContain('BAKO')->toContain("au titre de l'année universitaire {$this->annee->libelle}")
        ->toContain('Le Directeur')->not->toContain('CELA')->not->toContain('LETTRE D\'ADMISSION')
        ->and(substr_count(texteWord($reponse->streamedContent(), 'word/document.xml', brut: true), '<w:numId w:val="1"/>'))->toBe(8)
        ->and(texteWord($reponse->streamedContent(), 'word/footer1.xml'))->toContain('Lettre vérifiable en scannant le code.')
        ->and(texteWord($reponse->streamedContent(), 'word/document.xml', brut: true))->toContain('<w:b/><w:sz w:val="23"/></w:rPr><w:t xml:space="preserve">NB'."\u{00A0}".':</w:t>')
        ->and(texteWord($reponse->streamedContent(), 'word/document.xml', brut: true))->toContain('<w:u w:val="single"/>');
});

it('gives back the delivered letter of an admitted candidate, and an unsigned letter without number before the admission', function (): void {
    Notification::fake();
    $this->seed(ModelesActesSeeder::class);
    $admis = candidature($this->equipe, 'BAKO', 'admis');
    $aAdmettre = candidature($this->equipe, 'CELA', 'admis');
    $admis->doctorant->update(['decision_candidature' => 'admis']);
    app(AdmettreCandidat::class)($admis->doctorant, $this->admin, $admis);
    $acte = Acte::query()->where('doctorant_id', $admis->doctorant_id)->whereHas('modele', fn ($q) => $q->where('code', 'admission-doctorat'))->sole();

    $lettres = LettresAdmission::actes(Passage::query()->with('doctorant')->whereKey([$admis->id, $aAdmettre->id])->orderBy('id')->get());

    expect($lettres)->toHaveCount(2)
        ->and($lettres[0]->is($acte))->toBeTrue()
        ->and($lettres[1]->exists)->toBeFalse()
        ->and($lettres[1]->signataire['signature'])->toBeNull()
        ->and($lettres[1]->contenu)->toContain('CELA')
        ->and(GenerateurPdfActes::html($lettres))->toContain('N° '.$acte->numero)->and(substr_count(GenerateurPdfActes::html($lettres), '<strong>N° '))->toBe(1);

    $pdf = $this->actingAs($this->admin)->get(route('evaluations.export-lettres-admission', ['format' => 'pdf', 'tous' => 1, 'suivi' => 'envoyees']))->assertOk();
    expect($pdf->getContent())->toStartWith('%PDF')->and($pdf->headers->get('Content-Disposition'))->toContain('filename="lettre-admission-bako');
    $this->get(route('evaluations.export-lettres-admission', ['format' => 'pdf', 'tous' => 1, 'suivi' => 'a_traiter']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('verifies the code of an admission letter exported before the admission, without storing anything', function (): void {
    Notification::fake();
    $this->seed(ModelesActesSeeder::class);
    $passage = candidature($this->equipe, 'BAKO', 'admis');
    $lettre = LettresAdmission::actes(Passage::query()->with('doctorant')->whereKey($passage->id)->get())->sole();
    $adresse = $lettre->urlVerification();

    expect($adresse)->toStartWith(rtrim((string) config('app.url'), '/').'/verifier/admission/')
        ->and(GenerateurPdfActes::html(collect([$lettre])))->toContain('Lettre vérifiable en scannant le code.')->not->toContain('<strong>N° ')
        ->and(Acte::query()->count())->toBe(0);

    $chemin = parse_url($adresse, PHP_URL_PATH);
    $this->get($chemin)->assertOk()->assertSee('Admission prononcée par le jury')->assertSee($passage->doctorant->nomComplet())->assertDontSee('Lettre officielle');

    $passage->doctorant->update(['decision_candidature' => 'admis']);
    app(AdmettreCandidat::class)($passage->doctorant, $this->admin, $passage);
    $this->get($chemin)->assertOk()->assertSee('Lettre officielle')->assertSee(Acte::query()->value('numero'));

    $passage->update(['decision' => 'ajourne']);
    $this->get($chemin)->assertOk()->assertSee('Décision du jury modifiée depuis cette lettre');

    $this->get(substr($chemin, 0, -1).(str_ends_with($chemin, '0') ? '1' : '0'))->assertNotFound()->assertSee("Aucune lettre d'admission", false);
});

it('puts « NB : » in bold in the starting admission letter, and leaves a letter rewritten by the school', function (): void {
    $this->seed(ModelesActesSeeder::class);
    $modele = ModeleActe::query()->where('code', 'admission-doctorat')->sole();
    $migration = require database_path('migrations/2026_12_17_101744_mettre_nb_en_gras_dans_la_lettre_admission.php');

    expect($modele->corps)->toContain('<strong>NB&nbsp;:</strong> Tout dossier');

    $migration->down();
    expect($modele->fresh()->corps)->toContain('>NB&nbsp;: Tout dossier')->not->toContain('<strong>NB');
    $migration->up();
    $migration->up();
    expect(substr_count($modele->fresh()->corps, '<strong>NB&nbsp;:</strong>'))->toBe(1);

    $modele->update(['corps' => '<p>Texte de l\'École</p>']);
    $migration->up();
    expect($modele->fresh()->corps)->toBe('<p>Texte de l\'École</p>');
});

it('keeps the admission letters for the school, and says when no candidate is admitted or the model is disabled', function (): void {
    $this->seed(ModelesActesSeeder::class);
    $admis = candidature($this->equipe, 'BAKO', 'admis');
    $ajourne = candidature($this->equipe, 'CELA', 'ajourne');
    $url = fn (array $ids): string => route('evaluations.export-lettres-admission', ['format' => 'pdf', 'ids' => $ids]);

    foreach ([$admis->doctorant->user, User::factory()->membreEad($this->equipe)->create()] as $compte) {
        $this->actingAs($compte)->get($url([$admis->id]))->assertForbidden();
    }

    $this->actingAs($this->admin)->getJson($url([$ajourne->id]))->assertNotFound();
    $this->getJson(route('evaluations.export-lettres-admission', ['format' => 'docx']))->assertUnprocessable()->assertJsonValidationErrors('ids');

    ModeleActe::query()->where('code', 'admission-doctorat')->update(['actif' => false]);
    $this->getJson($url([$admis->id]))->assertUnprocessable();
});

it('prints on every exported sheet a verification code, the accreditation order and the website', function (): void {
    $premier = pvEvalue($this->equipe, 'ANDRY');
    $second = pvEvalue($this->equipe, 'BAKO');
    $word = $this->actingAs($this->admin)->get(route('evaluations.export-doctorants', ['format' => 'docx', 'ids' => [$premier->id, $second->id]]))->assertOk()->streamedContent();

    foreach (['word/footer1.xml', 'word/footer2.xml'] as $pied) {
        expect(texteWord($word, $pied))->toContain("Arrêté d'habilitation N° 12259-2022")->toContain('edgvm.mahajanga-univ.mg');
    }
    expect(FichesResultat::html(collect([$premier, $second])))->toContain(e("Arrêté d'habilitation N° 12259-2022"))->toContain('href="https://edgvm.mahajanga-univ.mg"')
        ->and(substr_count(FichesResultat::html(collect([$premier, $second])), 'alt="QR code"'))->toBe(2)
        ->and(adresseFiche($premier))->not->toBe(adresseFiche($second));
});

it('keeps a sheet with four examiners on one page, signature included', function (int $titre, int $remarques, ?string $coDirecteur): void {
    $this->equipe->update(['nom' => "Sciences des Sociétés et Sciences de l'Homme"]);
    $pv = pvEvalue($this->equipe, 'RABE', 'D2', [
        'admis' => false, 'articles_publies' => 0, 'formations_suivies' => 2, 'credits_accordes' => null, 'observation_comite' => null, 'remarques_rapport' => null,
        'remarques_generales' => $remarques > 0 ? mb_substr(str_repeat('Les objectifs doivent être mieux précisés. ', 12), 0, $remarques) : null,
    ]);
    $pv->doctorant->update(['prenoms' => 'Jean', 'co_directeur' => $coDirecteur, 'co_encadrant' => null, 'sujet_these' => mb_substr(str_repeat('Étude des propriétés pharmacologiques de plantes médicinales de la région Boeny. ', 5), 0, $titre)]);
    $passage = Passage::factory()->for(Seance::factory())->create(['doctorant_id' => $pv->doctorant_id, 'sujet' => null]);
    foreach (['ANDRY', 'BAKO', 'HERY', 'SOLO'] as $nom) {
        $passage->intervenants()->attach(MembreEquipe::factory()->create(['nom' => "{$nom} Jean", 'titre' => 'Professeur Titulaire', 'equipe_accueil_id' => $this->equipe->id]), ['role' => 'moderateur']);
    }
    $pv->update(['passage_id' => $passage->id]);

    expect(preg_match_all('#/Type\s*/Page\b(?!s)#', FichesResultat::pdf(collect([$pv->fresh()]))))->toBe(1);
})->with([
    'short title' => [50, 0, 'Pr MANASINA Ruffin'],
    'medium title' => [100, 0, 'Pr MANASINA Ruffin'],
    'medium title and remarks' => [105, 60, null],
    'long title' => [151, 0, null],
    'very long title and remarks' => [300, 250, 'Pr MANASINA Ruffin'],
    'longest title and remarks' => [400, 500, 'Pr MANASINA Ruffin'],
]);

/** Adresse du QR code d'une fiche exportée aujourd'hui. */
function adresseFiche(ProcesVerbal|Passage $source): string
{
    return FichesResultat::adresses(collect([$source]))[0];
}

it('verifies an exported sheet without a login, says when the evaluation changed, and never shows the result', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE', 'D2', ['admis' => false, 'avis_comite' => AvisEvaluation::NonValide, 'remarques_generales' => 'Chapitre 3 à reprendre', 'evalue_le' => '2026-12-14']);
    $adresse = adresseFiche($pv->fresh());

    $this->get($adresse)->assertOk()->assertSee('à jour')->assertSee('RABE')->assertSee('14 décembre 2026')->assertSee('15 décembre 2026')
        ->assertDontSee('Non admis')->assertDontSee('Non validé')->assertDontSee('Chapitre 3')->assertDontSee($pv->doctorant->matricule);

    $pv->update(['admis' => true]);
    $this->get($adresse)->assertOk()->assertSee('modifiée depuis')->assertDontSee('Fiche établie');

    $this->get(adresseFiche(candidature($this->equipe, 'BAKO', 'ajourne')->fresh()))->assertOk()->assertSee('BAKO')->assertSee('candidature')->assertDontSee('Ajourn');
});

it('rejects a forged code and a sheet whose evaluation was deleted', function (): void {
    $pv = pvEvalue($this->equipe, 'RABE');
    $adresse = adresseFiche($pv->fresh());

    $this->get(preg_replace('#/d\d+-#', '/d'.($pv->id + 1).'-', $adresse))->assertNotFound()->assertDontSee('RABE');
    $this->get(route('evaluations.verifier', 'n-importe-quoi'))->assertNotFound();

    $pv->delete();
    $this->get($adresse)->assertNotFound()->assertDontSee('RABE');
});

it('prints the list of the candidates in alphabetical order, without file reference, university or diploma', function (): void {
    $zoe = candidature($this->equipe, 'ZOE', 'admis');
    $zoe->doctorant->update(['prenoms' => 'Lina', 'diplome' => 'Master II en Biologie', 'universite_diplome' => 'Université de Mahajanga']);
    $andry = candidature($this->equipe, 'ANDRY', null);
    $andry->doctorant->update(['prenoms' => 'Hery', 'reference_dossier' => 'd 001 / 26', 'observation' => "N° de dossier : D001/26\nDiplôme : Master II (RH) Université de Toliara\nAutre téléphone : 0320000000"]);
    $bako = candidature($this->equipe, 'BAKO', 'ajourne');
    candidature($this->equipe, 'RABE', 'admis', ['decision_notifiee_le' => now()], statut: 'actif');

    $liste = ListeCandidats::pour(Passage::query()->whereKey([$zoe->id, $andry->id, $bako->id])->with('doctorant')->get());
    expect($liste->titre())->toBe('Liste des candidats au doctorat')
        ->and($liste->lignes()->all())->toBe([
            ['numero' => 1, 'nom' => 'ANDRY Hery'],
            ['numero' => 2, 'nom' => $bako->doctorant->nomComplet()],
            ['numero' => 3, 'nom' => 'ZOE Lina'],
        ])
        ->and($liste->html())->toContain('LISTE DES CANDIDATS AU DOCTORAT')->not->toContain('Université ou diplôme')->not->toContain('Master II')
        ->toContain('Arrêté la présente liste au nombre de trois (3) candidats.')->not->toContain('Réf. dossier')->not->toContain('D001/26')
        ->not->toContain('Ajourn')->not->toContain($zoe->doctorant->matricule)
        ->and(ListeCandidats::pour(Passage::query()->whereKey([$zoe->id])->with('doctorant')->get()))
        ->titre()->toBe("Liste des candidats autorisés à s'inscrire en première année de thèse (D1)")
        ->html()->toContain('au nombre de un (1) candidat.');

    $this->actingAs($this->admin)->get(route('evaluations.export-liste-candidats', ['ids' => [$zoe->id, $andry->id]]))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('evaluations.export-liste-candidats', ['tous' => 1, 'suivi' => 'a_traiter']))->assertOk();
});

it('signs the list of the admitted candidates only, and keeps forty names on one page', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('reglages/signature.png', UploadedFile::fake()->image('signature.png', 600, 400)->getContent());
    Reglage::query()->updateOrCreate(['cle' => 'actes.signature'], ['valeur' => 'reglages/signature.png']);
    $admis = candidature($this->equipe, 'ZOE', 'admis');
    $ajourne = candidature($this->equipe, 'BAKO', 'ajourne');
    $liste = fn (array $ids): ListeCandidats => ListeCandidats::pour(Passage::query()->whereKey($ids)->with('doctorant')->get());

    expect($liste([$admis->id])->html())->toContain('class="image"')
        ->and($liste([$admis->id, $ajourne->id])->html())->not->toContain('class="image"')->toContain('class="place"');

    $quarante = collect(range(1, 40))->map(function (int $rang): Passage {
        $doctorant = (new Doctorant)->forceFill(['id' => $rang, 'nom' => 'RAKOTONDRAMANANTSOA', 'prenoms' => "Jean Baptiste {$rang}"]);

        return (new Passage)->forceFill(['decision' => 'admis'])->setRelation('doctorant', $doctorant);
    });
    expect(preg_match_all('#/Type /Page\b#', ListeCandidats::pour($quarante)->pdf()))->toBe(1);
});

it('builds one list of the admitted candidates of the year, the same for each of them', function (): void {
    $annee = AnneeUniversitaire::courante();
    $zoe = candidature($this->equipe, 'ZOE', 'admis', seance: ['annee_universitaire_id' => $annee->id]);
    $rabe = candidature($this->equipe, 'RABE', 'admis', seance: ['annee_universitaire_id' => $annee->id], statut: 'actif');
    $bako = candidature($this->equipe, 'BAKO', 'ajourne', seance: ['annee_universitaire_id' => $annee->id]);
    $ancien = candidature($this->equipe, 'ANCIEN', 'admis', seance: ['annee_universitaire_id' => AnneeUniversitaire::factory()->create()->id]);
    $noms = fn (Passage $passage): ?array => ListeCandidats::admisDeLAnnee($passage->doctorant)?->lignes()->pluck('nom')->all();

    expect($noms($zoe))->toBe([$rabe->doctorant->nomComplet(), $zoe->doctorant->nomComplet()])
        ->and($noms($rabe))->toBe($noms($zoe))
        ->and($noms($bako))->toBeNull()
        ->and($noms($ancien))->toBeNull();
});

it('keeps the list of the candidates for the school, and refuses an empty choice', function (): void {
    $passage = candidature($this->equipe, 'ZOE', 'admis');
    $membre = User::factory()->membreEad($this->equipe)->create();

    $this->actingAs($membre)->get(route('evaluations.export-liste-candidats', ['ids' => [$passage->id]]))->assertForbidden();
    $this->actingAs($this->admin)->getJson(route('evaluations.export-liste-candidats'))->assertUnprocessable()->assertJsonValidationErrors('ids');
    $this->getJson(route('evaluations.export-liste-candidats', ['ids' => [999999]]))->assertNotFound();
});
