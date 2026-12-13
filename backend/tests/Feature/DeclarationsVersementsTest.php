<?php

use App\Enums\StatutDeclaration;
use App\Models\AnneeUniversitaire;
use App\Models\DeclarationVersement;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\FraisDoctorant;
use App\Models\Paiement;
use App\Models\Reglage;
use App\Models\TypeFrais;
use App\Models\User;
use App\Notifications\DeclarationVersementEnvoyee;
use App\Notifications\DeclarationVersementRefusee;
use App\Notifications\NouveauFrais;
use App\Notifications\NouvelleDeclarationVersement;
use App\Notifications\PaiementRecu;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    anneeCourante();
    $this->admin = superAdmin();
    $this->doctorant = Doctorant::factory()->create();
    $this->droits = FraisDoctorant::factory()->for($this->doctorant)->echu(15)->create(['libelle' => "Droits d'inscription", 'montant' => 1_000_000]);
    $this->teeShirt = FraisDoctorant::factory()->for($this->doctorant)->create(['libelle' => 'Tee-shirt', 'montant' => 30_000]);
});

/**
 * @param  array<string, mixed>  $valeurs
 * @return array<string, mixed>
 */
function versement(array $valeurs = []): array
{
    return [
        'frais' => [test()->droits->id], 'montant' => 1_000_000, 'date_versement' => today()->subDay()->toDateString(), 'mode' => 'virement',
        'numero_recu' => '781245', 'reference' => '8452103', 'nom_payeur' => 'RAKOTO',
        'justificatif' => UploadedFile::fake()->image('recu.jpg', 800, 600), ...$valeurs,
    ];
}

/** @param  array<string, mixed>  $valeurs */
function declarer(array $valeurs = [], ?Doctorant $doctorant = null): TestResponse
{
    return test()->actingAs(($doctorant ?? test()->doctorant)->user)->postJson(route('declarations-versements.store'), versement($valeurs));
}

it('lets a doctoral student send a bank receipt, pending until the school checks it', function (): void {
    declarer()->assertCreated()
        ->assertJsonPath('data.statut', 'en_attente')
        ->assertJsonPath('data.statut_libelle', 'En cours de vérification')
        ->assertJsonPath('data.objet', "Droits d'inscription")
        ->assertJsonPath('data.numero_recu', '781245')
        ->assertJsonMissingPath('data.doctorant');

    $declaration = DeclarationVersement::query()->sole();
    Storage::disk('local')->assertExists($declaration->justificatif_chemin);
    Notification::assertSentTo($this->admin, NouvelleDeclarationVersement::class);

    /* Rien n'est payé tant que l'École n'a pas vérifié */
    expect(Paiement::query()->count())->toBe(0);
    $this->getJson(route('doctorants.finances', $this->doctorant))
        ->assertJsonPath('data.situation.paye', 0)
        ->assertJsonPath('data.declarations.0.statut', 'en_attente');
    $this->getJson(route('mon-espace'))->assertJsonPath('data.versements_en_cours', 1);
});

it('accepts another reason and a mobile money payment without a receipt number', function (): void {
    declarer(['frais' => null, 'autre_motif' => 'Frais de soutenance', 'mode' => 'mobile_money', 'numero_recu' => null, 'montant' => 50_000])
        ->assertCreated()->assertJsonPath('data.objet', 'Frais de soutenance');
});

it('needs neither the receipt number nor the payer, both readable on the attached receipt', function (): void {
    declarer(['numero_recu' => null, 'nom_payeur' => null])->assertCreated()
        ->assertJsonPath('data.numero_recu', null)->assertJsonPath('data.nom_payeur', null)->assertJsonPath('data.reference_paiement', '8452103');

    Notification::assertSentTo($this->doctorant->user, DeclarationVersementEnvoyee::class,
        fn ($n) => ! str_contains((string) $n->toMail($this->doctorant->user)->render(), 'Payeur'));
    $this->actingAs($this->admin)->getJson(route('declarations-versements.index', ['recherche' => '8452103']))->assertOk()->assertJsonCount(1, 'data');
});

it('explains what is missing or wrong', function (array $valeurs, string $champ, string $message): void {
    declarer($valeurs)->assertUnprocessable()->assertJsonValidationErrors([$champ => $message]);
    expect(DeclarationVersement::query()->count())->toBe(0);
})->with([
    'rien de choisi' => [['frais' => []], 'frais', 'ce que vous avez payé'],
    'sans reçu joint' => [['justificatif' => null], 'justificatif', 'Joignez la photo'],
    'reçu illisible' => [fn () => ['justificatif' => UploadedFile::fake()->create('recu.exe', 10)], 'justificatif', 'JPG, PNG, WEBP'],
    'sans référence' => [['reference' => null], 'reference', 'référence du paiement'],
    'montant nul' => [['montant' => 0], 'montant', 'montant versé'],
    'montant négatif' => [['montant' => -5], 'montant', 'montant versé'],
    'plus que le reste' => [['montant' => 1_020_000], 'montant', '1 000 000 Ar'],
    'date future' => [fn () => ['date_versement' => today()->addDay()->toDateString()], 'date_versement', 'futur'],
    'espèces à la scolarité' => [['mode' => 'especes'], 'mode', 'moyen de paiement'],
]);

it('refuses fees that belong to another student, are paid or are cancelled', function (): void {
    $autre = FraisDoctorant::factory()->for(Doctorant::factory())->create();
    $this->teeShirt->update(['annule_le' => now()]);

    declarer(['frais' => [$autre->id]])->assertUnprocessable()->assertJsonValidationErrors('frais.0');
    declarer(['frais' => [$this->teeShirt->id]])->assertUnprocessable()->assertJsonValidationErrors('frais.0');
});

it('refuses the same receipt twice from the same student', function (): void {
    declarer()->assertCreated();
    declarer(['montant' => 500_000])->assertUnprocessable()->assertJsonValidationErrors(['reference' => 'déjà envoyé']);
});

it('turns a checked payment into a recorded one, with its receipt and the student informed', function (): void {
    declarer()->assertCreated();
    $declaration = DeclarationVersement::query()->sole();
    $donnees = ['montant' => 900_000, 'date_paiement' => $declaration->date_versement->toDateString(), 'mode' => 'virement', 'reference' => $declaration->referencePaiement(), 'imputations' => [['frais' => $this->droits->id, 'montant' => 900_000]]];

    $this->actingAs($this->admin)->postJson(route('declarations-versements.valider', $declaration), $donnees)
        ->assertCreated()->assertJsonPath('data.montant', 900_000)->assertJsonPath('data.reference', '8452103, reçu n° 781245');

    $paiement = Paiement::query()->sole();
    expect($declaration->refresh()->statut)->toBe(StatutDeclaration::Validee)
        ->and($declaration->paiement_id)->toBe($paiement->id)
        ->and($this->droits->refresh()->montant_paye)->toBe(900_000)
        ->and($paiement->justificatif_chemin)->not->toBe($declaration->justificatif_chemin);
    Storage::disk('local')->assertExists([$paiement->justificatif_chemin, $declaration->justificatif_chemin]);
    Notification::assertSentTo($this->doctorant->user, PaiementRecu::class);

    /* Une seule fois */
    $this->postJson(route('declarations-versements.valider', $declaration), [...$donnees, 'montant' => 100_000, 'imputations' => null])->assertUnprocessable()->assertJsonValidationErrors('declaration');
    $this->postJson(route('declarations-versements.refuser', $declaration), ['motif' => 'Trop tard'])->assertUnprocessable();
    expect(Paiement::query()->count())->toBe(1);
});

it('keeps the declaration pending when the payment cannot be recorded', function (): void {
    declarer()->assertCreated();
    $declaration = DeclarationVersement::query()->sole();

    $this->actingAs($this->admin)->postJson(route('declarations-versements.valider', $declaration), ['montant' => 5_000_000, 'date_paiement' => today()->toDateString(), 'mode' => 'virement', 'reference' => 'x'])
        ->assertUnprocessable()->assertJsonValidationErrors('montant');
    expect($declaration->refresh()->statut)->toBe(StatutDeclaration::EnAttente)->and(Paiement::query()->count())->toBe(0);
});

it('refuses with a reason, then lets the student correct and send again with the same receipt', function (): void {
    declarer()->assertCreated();
    $refusee = DeclarationVersement::query()->sole();

    $this->actingAs($this->admin)->postJson(route('declarations-versements.refuser', $refusee), [])->assertUnprocessable()->assertJsonValidationErrors('motif');
    $this->postJson(route('declarations-versements.refuser', $refusee), ['motif' => 'La référence est illisible.'])->assertOk()->assertJsonPath('data.statut', 'refusee');
    Notification::assertSentTo($this->doctorant->user, DeclarationVersementRefusee::class,
        fn ($n, array $canaux) => in_array('mail', $canaux, true) && str_contains((string) $n->toMail($this->doctorant->user)->render(), 'illisible'));

    declarer(['reference' => '8452104', 'justificatif' => null, 'remplace' => $refusee->id])->assertCreated();
    $nouvelle = DeclarationVersement::query()->enAttente()->sole();
    Storage::disk('local')->assertExists($nouvelle->justificatif_chemin);
    expect($refusee->refresh()->statut)->toBe(StatutDeclaration::Annulee)
        ->and($nouvelle->justificatif_chemin)->not->toBe($refusee->justificatif_chemin);
});

it('never lets a student correct the refused payment of another one', function (): void {
    declarer()->assertCreated();
    $refusee = DeclarationVersement::query()->sole();
    $refusee->update(['statut' => StatutDeclaration::Refusee]);
    $autre = Doctorant::factory()->create();
    $frais = FraisDoctorant::factory()->for($autre)->create(['montant' => 1_000_000]);

    declarer(['frais' => [$frais->id], 'justificatif' => null, 'remplace' => $refusee->id], $autre)->assertUnprocessable()->assertJsonValidationErrors('remplace');
});

it('lets the student cancel only while pending', function (): void {
    declarer()->assertCreated();
    $declaration = DeclarationVersement::query()->sole();

    $this->postJson(route('declarations-versements.annuler', $declaration))->assertOk()->assertJsonPath('data.statut', 'annulee');
    $this->postJson(route('declarations-versements.annuler', $declaration))->assertUnprocessable();
    declarer()->assertCreated();
});

it('keeps each payment private to its student and the school', function (): void {
    declarer()->assertCreated();
    $declaration = DeclarationVersement::query()->sole();
    $equipe = EquipeAccueil::factory()->create();
    $this->doctorant->update(['equipe_accueil_id' => $equipe->id]);

    $this->get(route('declarations-versements.justificatif', $declaration))->assertOk();
    $this->getJson(route('declarations-versements.index'))->assertForbidden();
    $this->getJson(route('declarations-versements.compte'))->assertForbidden();
    $this->postJson(route('declarations-versements.valider', $declaration), [])->assertForbidden();
    $this->postJson(route('declarations-versements.refuser', $declaration), ['motif' => 'Non'])->assertForbidden();

    foreach ([Doctorant::factory()->create()->user, User::factory()->membreEad($equipe)->create()] as $intrus) {
        $this->actingAs($intrus)->get(route('declarations-versements.justificatif', $declaration))->assertForbidden();
        $this->postJson(route('declarations-versements.annuler', $declaration))->assertForbidden();
        $this->getJson(route('declarations-versements.index'))->assertForbidden();
    }
    $this->actingAs(User::factory()->membreEad($equipe)->create())->postJson(route('declarations-versements.store'), versement())->assertForbidden();
    $this->actingAs($this->admin)->postJson(route('declarations-versements.store'), versement())->assertForbidden();
    $this->get(route('declarations-versements.justificatif', $declaration))->assertOk();
});

it('lists what the school has to check and warns about a receipt already used', function (): void {
    declarer()->assertCreated();
    $autre = Doctorant::factory()->create();
    $frais = FraisDoctorant::factory()->for($autre)->create(['montant' => 1_000_000]);
    declarer(['frais' => [$frais->id]], $autre)->assertCreated();
    declarer(['frais' => [$this->teeShirt->id], 'montant' => 30_000, 'numero_recu' => '11', 'reference' => '12'])->assertCreated();
    Paiement::factory()->for($autre)->create(['reference' => '12']);
    [$premiere, $seconde, $troisieme] = DeclarationVersement::query()->orderBy('id')->get()->all();

    $reponse = $this->actingAs($this->admin)->getJson(route('declarations-versements.index'))->assertOk()
        ->assertJsonPath('compteurs', ['a_verifier' => 3, 'valides' => 0, 'refuses' => 0])
        ->assertJsonPath('data.0.id', $premiere->id)
        ->assertJsonPath('data.0.doctorant.matricule', $this->doctorant->matricule);
    expect($reponse->json('doublons')[$premiere->id])->toContain($autre->nomComplet())
        ->and($reponse->json('doublons')[$seconde->id])->toContain($this->doctorant->nomComplet())
        ->and($reponse->json('doublons')[$troisieme->id])->toContain('paiement');

    $this->getJson(route('declarations-versements.compte'))->assertJsonPath('data.a_verifier', 3);
    $this->getJson(route('declarations-versements.index', ['recherche' => $autre->matricule]))->assertJsonCount(1, 'data');
    $this->getJson(route('tableau-de-bord'))->assertJsonPath('data.versements_a_verifier', 3);
});

/**
 * Versement pour un motif qui n'est pas dans les frais du doctorant.
 *
 * @param  array<int, array<string, mixed>>  $nouveaux
 */
function validerAvecFrais(int $montant, array $nouveaux, ?User $par = null): TestResponse
{
    declarer(['frais' => null, 'autre_motif' => 'Cotisation', 'montant' => $montant])->assertCreated();

    return test()->actingAs($par ?? test()->admin)->postJson(route('declarations-versements.valider', DeclarationVersement::query()->sole()), [
        'montant' => $montant, 'date_paiement' => today()->toDateString(), 'mode' => 'virement', 'reference' => '8452103', 'nouveaux_frais' => $nouveaux,
    ]);
}

it('adds a fee the student paid before it was in the file, at its tariff, then records the payment', function (): void {
    $cotisation = TypeFrais::factory()->create(['libelle' => 'Cotisation', 'montant' => 100_000, 'tranches' => 2]);

    validerAvecFrais(80_000, [['type_frais_id' => $cotisation->id, 'montant' => 80_000]])->assertCreated()->assertJsonPath('data.montant', 80_000);

    $frais = $this->doctorant->frais()->where('type_frais_id', $cotisation->id)->orderBy('tranche')->get();
    expect($frais->pluck('montant')->all())->toBe([50_000, 50_000])
        ->and($frais->pluck('montant_paye')->all())->toBe([50_000, 30_000])
        ->and(DeclarationVersement::query()->sole()->statut)->toBe(StatutDeclaration::Validee);
    Notification::assertSentTo($this->doctorant->user, PaiementRecu::class);
    Notification::assertNotSentTo($this->doctorant->user, NouveauFrais::class);
});

it('records a payment for a fee without tariff, with the fees already due', function (): void {
    declarer(['frais' => [$this->teeShirt->id], 'autre_motif' => 'Frais de soutenance', 'montant' => 80_000])->assertCreated();

    $this->actingAs($this->admin)->postJson(route('declarations-versements.valider', DeclarationVersement::query()->sole()), [
        'montant' => 80_000, 'date_paiement' => today()->toDateString(), 'mode' => 'virement', 'reference' => 'x',
        'imputations' => [['frais' => $this->teeShirt->id, 'montant' => 30_000]], 'nouveaux_frais' => [['libelle' => 'Frais de soutenance', 'montant' => 50_000]],
    ])->assertCreated();

    expect($this->teeShirt->refresh()->reste())->toBe(0)
        ->and($this->doctorant->frais()->where('libelle', 'Frais de soutenance')->sole()->only(['montant', 'montant_paye']))->toBe(['montant' => 50_000, 'montant_paye' => 50_000]);
});

it('leaves everything unchanged when the added fee is refused', function (Closure $cas, string $champ): void {
    [$montant, $nouveaux] = $cas();
    $avant = FraisDoctorant::query()->count();

    validerAvecFrais($montant, $nouveaux)->assertUnprocessable()->assertJsonValidationErrors($champ);

    expect(FraisDoctorant::query()->count())->toBe($avant)->and(Paiement::query()->count())->toBe(0)
        ->and(DeclarationVersement::query()->sole()->statut)->toBe(StatutDeclaration::EnAttente);
})->with([
    'plus que le tarif' => [fn () => [60_000, [['type_frais_id' => TypeFrais::factory()->create(['montant' => 50_000])->id, 'montant' => 60_000]]], 'nouveaux_frais'],
    'déjà dans le dossier' => [function () {
        $type = TypeFrais::factory()->create(['montant' => 50_000]);
        FraisDoctorant::factory()->for(test()->doctorant)->create(['type_frais_id' => $type->id, 'annee_universitaire_id' => AnneeUniversitaire::courante()->id]);

        return [50_000, [['type_frais_id' => $type->id, 'montant' => 50_000]]];
    }, 'nouveaux_frais'],
    'tarif désactivé' => [fn () => [50_000, [['type_frais_id' => TypeFrais::factory()->create(['montant' => 50_000, 'actif' => false])->id, 'montant' => 50_000]]], 'nouveaux_frais.0.type_frais_id'],
    'sans nom' => [fn () => [50_000, [['montant' => 50_000]]], 'nouveaux_frais.0.libelle'],
    'sans montant' => [fn () => [50_000, [['libelle' => 'Essai', 'montant' => 0]]], 'nouveaux_frais.0.montant'],
    'total différent' => [fn () => [70_000, [['libelle' => 'Essai', 'montant' => 50_000]]], 'imputations'],
]);

it('lets only the administration add a fee while validating', function (): void {
    validerAvecFrais(50_000, [['libelle' => 'Essai', 'montant' => 50_000]], $this->doctorant->user)->assertForbidden();
    expect($this->doctorant->frais()->count())->toBe(2);
});

it('e-mails the school once for each receipt sent, and answers go to the student', function (): void {
    superAdmin();
    declarer(['message' => 'Payé à Mahajanga'])->assertCreated();

    Notification::assertSentOnDemandTimes(NouvelleDeclarationVersement::class, 1);
    Notification::assertSentOnDemand(NouvelleDeclarationVersement::class, function ($n, array $canaux, $destinataire): bool {
        $courriel = $n->toMail($destinataire);
        $html = html_entity_decode((string) $courriel->render(), ENT_QUOTES);

        expect($destinataire->routes['mail'])->toBe('contact@edgvm.mahajanga-univ.mg')->and($canaux)->toBe(['mail'])
            ->and($courriel->subject)->toContain('Versement à vérifier')->and($courriel->actionUrl)->toEndWith('/paiements?onglet=a_verifier')
            ->and($courriel->replyTo[0][0])->toBe($this->doctorant->user->email)
            ->and($html)->toContain($this->doctorant->matricule)->toContain('781245')->toContain('8452103')->toContain('Payé à Mahajanga')->not->toContain('Attention');

        return true;
    });
    Notification::assertSentTo($this->admin, NouvelleDeclarationVersement::class, fn ($n, array $canaux) => $canaux === ['database']);
});

it('e-mails the administration itself when the school has no contact address', function (): void {
    Reglage::definir('ecole.contact_email', '');
    declarer()->assertCreated();

    Notification::assertSentOnDemandTimes(NouvelleDeclarationVersement::class, 0);
    Notification::assertSentTo($this->admin, NouvelleDeclarationVersement::class, fn ($n, array $canaux) => $canaux === ['database', 'mail']);
});

it('tells the student by e-mail that the receipt is validated', function (): void {
    validerAvecFrais(50_000, [['libelle' => 'Cotisation', 'montant' => 50_000]])->assertCreated();

    Notification::assertSentTo($this->doctorant->user, PaiementRecu::class, function ($n, array $canaux): bool {
        $courriel = $n->toMail($this->doctorant->user);

        return in_array('mail', $canaux, true) && str_starts_with($courriel->subject, 'Versement validé')
            && str_contains(html_entity_decode((string) $courriel->render(), ENT_QUOTES), 'vérifié et validé');
    });
});

it('confirms to the student by e-mail that the receipt arrived, and only then', function (): void {
    declarer(['montant' => 0])->assertUnprocessable();
    Notification::assertNothingSent();

    declarer()->assertCreated();
    Notification::assertSentToTimes($this->doctorant->user, DeclarationVersementEnvoyee::class, 1);
    Notification::assertSentTo($this->doctorant->user, DeclarationVersementEnvoyee::class, function ($n, array $canaux): bool {
        $courriel = $n->toMail($this->doctorant->user);
        $html = html_entity_decode((string) $courriel->render(), ENT_QUOTES);

        return $canaux === ['mail'] && str_starts_with($courriel->subject, 'Reçu bien envoyé') && str_contains($html, 'en cours de vérification') && str_contains($html, '781245');
    });
    Notification::assertNotSentTo($this->admin, DeclarationVersementEnvoyee::class);
});
