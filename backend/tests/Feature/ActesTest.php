<?php

use App\Enums\NiveauDoctorat;
use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\ModeleActe;
use App\Models\User;
use App\Support\GabaritActe;
use App\Support\GenerateurPdfActes;
use Database\Seeders\ModelesActesSeeder;

beforeEach(function (): void {
    $this->seed(ModelesActesSeeder::class);
    $this->annee = anneeCourante();
    $this->attestation = ModeleActe::query()->where('code', 'attestation-inscription')->sole();
    $this->admission = ModeleActe::query()->where('code', 'admission-doctorat')->sole();
});

function doctorantInscrit(AnneeUniversitaire $annee, array $valeurs = []): Doctorant
{
    $doctorant = Doctorant::factory()->create(['nom' => 'Rabe', 'prenoms' => 'Fanja', 'genre' => 'F', 'date_naissance' => '1991-09-23', 'directeur_these' => 'Pr RAKOTO Jean', ...$valeurs]);
    Inscription::factory()->for($doctorant)->for($annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create();

    return $doctorant;
}

it('delivers a numbered registration certificate with the student details', function (): void {
    $doctorant = doctorantInscrit($this->annee);

    $this->actingAs(superAdmin())->postJson(route('actes.store'), [
        'modele_acte_id' => $this->attestation->id,
        'doctorant' => $doctorant->uuid,
        'annee_universitaire_id' => $this->annee->id,
    ])->assertCreated()
        ->assertJsonPath('data.numero', 'EDGVM/'.now()->year.'/000001')
        ->assertJsonPath('data.titre', "ATTESTATION D'INSCRIPTION")
        ->assertJsonPath('data.doctorant.nom_complet', 'RABE Fanja');

    $acte = Acte::query()->sole();
    expect($acte->contenu)
        ->toContain('<strong>Mme RABE Fanja</strong>, née le 23/09/1991 est régulièrement inscrite en thèse, niveau D2')
        ->toContain('2026-2027')
        ->toContain('Pr RAKOTO Jean')
        ->and($acte->signataire['nom'])->toBe('ASSOUMACOU Elia Béatrice');
});

it('writes the thesis director on an act as in the team members directory', function (): void {
    MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'ROUKIA']);
    $doctorant = doctorantInscrit($this->annee, ['directeur_these' => 'Professeur ROUKIA Djoudi']);

    $this->actingAs(superAdmin())->postJson(route('actes.store'), [
        'modele_acte_id' => $this->attestation->id,
        'doctorant' => $doctorant->uuid,
        'annee_universitaire_id' => $this->annee->id,
    ])->assertCreated();

    expect(Acte::query()->sole()->contenu)->toContain('Pr ROUKIA')->not->toContain('Djoudi');
});

it('leaves out the co-director line of an act when the thesis has none', function (?string $coDirecteur, bool $imprime): void {
    $doctorant = doctorantInscrit($this->annee, ['co_directeur' => $coDirecteur]);

    $this->actingAs(superAdmin())->postJson(route('actes.store'), [
        'modele_acte_id' => $this->attestation->id,
        'doctorant' => $doctorant->uuid,
        'annee_universitaire_id' => $this->annee->id,
    ])->assertCreated();

    $contenu = Acte::query()->sole()->contenu;
    expect(str_contains($contenu, 'Co-Directeur'))->toBe($imprime)
        ->and($contenu)->toContain('Directeur de thèse : <strong>Pr RAKOTO Jean</strong>');
})->with([
    'sans co-directeur' => [null, false],
    'avec co-directeur' => ['Dr RABE Hery', true],
]);

it('numbers acts one after the other within the year', function (): void {
    $admin = superAdmin();
    foreach ([doctorantInscrit($this->annee), doctorantInscrit($this->annee)] as $doctorant) {
        $this->actingAs($admin)->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $this->annee->id])->assertCreated();
    }

    expect(Acte::query()->orderBy('id')->pluck('numero')->all())->toBe(['EDGVM/'.now()->year.'/000001', 'EDGVM/'.now()->year.'/000002']);
});

it('refuses a certificate without a validated registration or with an undecided exemption', function (Closure $preparer, string $message): void {
    $doctorant = Doctorant::factory()->create();
    $preparer($doctorant, $this->annee);

    $this->actingAs(superAdmin())->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $this->annee->id])
        ->assertUnprocessable()
        ->assertJsonPath('message', $message);
    expect(Acte::query()->count())->toBe(0);
})->with([
    'pas inscrit' => [fn () => null, "Pas d'inscription pour 2026-2027."],
    'en attente' => [fn ($d, $a) => Inscription::factory()->for($d)->for($a, 'anneeUniversitaire')->create(['statut' => 'en_attente']), "L'inscription 2026-2027 n'est pas encore validée."],
    'dérogation sans décision' => [fn ($d, $a) => Inscription::factory()->for($d)->for($a, 'anneeUniversitaire')->derogation(null)->create(), 'Dérogation 2026-2027 sans décision enregistrée.'],
]);

it('requires the extra fields of the template', function (): void {
    $doctorant = Doctorant::factory()->create();
    $admin = superAdmin();
    $this->admission->update([
        'champs' => [['cle' => 'date_presentation', 'libelle' => 'Date de présentation', 'type' => 'date', 'obligatoire' => true]],
        'corps' => '<p>Présentation en date du {{date_presentation}}.</p>',
    ]);

    $this->actingAs($admin)->postJson(route('actes.store'), ['modele_acte_id' => $this->admission->id, 'doctorant' => $doctorant->uuid])
        ->assertUnprocessable()->assertJsonValidationErrors('champs.date_presentation');

    $this->actingAs($admin)->postJson(route('actes.store'), ['modele_acte_id' => $this->admission->id, 'doctorant' => $doctorant->uuid, 'champs' => ['date_presentation' => '2026-02-09']])
        ->assertCreated();
    expect(Acte::query()->sole()->contenu)->toContain('en date du 09 février 2026');
});

it('delivers acts in bulk and lists the students who cannot receive one', function (): void {
    $prets = [doctorantInscrit($this->annee, ['nom' => 'Andry']), doctorantInscrit($this->annee, ['nom' => 'Bema'])];
    $sansInscription = Doctorant::factory()->create(['nom' => 'Zafy']);

    $reponse = $this->actingAs(superAdmin())->postJson(route('actes.lot'), [
        'modele_acte_id' => $this->attestation->id,
        'annee_universitaire_id' => $this->annee->id,
        'doctorants' => [...collect($prets)->pluck('uuid'), $sansInscription->uuid],
    ])->assertOk()
        ->assertJsonCount(2, 'data.delivres')
        ->assertJsonPath('data.erreurs.0.message', "Pas d'inscription pour 2026-2027.")
        ->assertJsonPath('data.erreurs.0.doctorant', 'ZAFY '.$sansInscription->prenoms);

    $pdf = $this->get($reponse->json('data.url_pdf'))->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and($pdf->getContent())->toStartWith('%PDF');
});

it('lets the student download their act but not someone else\'s', function (): void {
    $doctorant = doctorantInscrit($this->annee);
    $this->actingAs(superAdmin())->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $this->annee->id]);
    $acte = Acte::query()->sole();

    $this->actingAs($doctorant->user)->get(route('actes.pdf', $acte))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($doctorant->user)->getJson(route('actes.index'))->assertJsonCount(1, 'data');
    $this->actingAs(Doctorant::factory()->create()->user)->get(route('actes.pdf', $acte))->assertForbidden();
    $this->actingAs(Doctorant::factory()->create()->user)->getJson(route('actes.index'))->assertJsonCount(0, 'data');
    $this->actingAs($doctorant->user)->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $this->annee->id])->assertForbidden();
});

it('shows team members the acts of their students', function (): void {
    $equipe = EquipeAccueil::factory()->create();
    $doctorant = doctorantInscrit($this->annee, ['equipe_accueil_id' => $equipe->id]);
    $this->actingAs(superAdmin())->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $this->annee->id]);

    $this->actingAs(User::factory()->membreEad($equipe)->create())->getJson(route('actes.index'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.peut_annuler', false);
    $this->actingAs(User::factory()->membreEad()->create())->getJson(route('actes.index'))->assertJsonCount(0, 'data');
});

it('cancels an act with a reason and shows it on the public verification page', function (): void {
    $doctorant = doctorantInscrit($this->annee);
    $admin = superAdmin();
    $this->actingAs($admin)->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $this->annee->id]);
    $acte = Acte::query()->sole();

    app('auth')->forgetGuards();
    $this->get(route('actes.verifier', $acte->code_verification))->assertOk()->assertSee('Acte authentique et valide')->assertSee($acte->numero)->assertDontSee('23/09/1991');

    $this->actingAs($admin)->postJson(route('actes.annuler', $acte), ['motif' => ''])->assertUnprocessable()->assertJsonValidationErrors('motif');
    $this->actingAs($admin)->postJson(route('actes.annuler', $acte), ['motif' => 'Erreur sur le niveau'])->assertOk()->assertJsonPath('data.peut_annuler', false);

    app('auth')->forgetGuards();
    $this->get(route('actes.verifier', $acte->code_verification))->assertSee('Acte annulé le');
    $this->get(route('actes.verifier', 'code-inconnu'))->assertNotFound()->assertSee('Aucun acte ne correspond à ce code');
    $this->actingAs($doctorant->user)->get(route('actes.pdf', $acte))->assertForbidden();
});

it('lets the school edit templates, with known variables only and clean HTML', function (): void {
    $admin = superAdmin();

    $id = $this->actingAs($admin)->postJson(route('modeles-actes.store'), [
        'nom' => 'Attestation de présence',
        'titre' => 'ATTESTATION DE PRÉSENCE',
        'corps' => '<p style="text-align: justify; color: red" onclick="x()">{{civilite}} {{nom_complet}} a participé au {{seminaire}}.</p><script>alert(1)</script><img src="x">',
        'champs' => [['libelle' => 'Séminaire', 'type' => 'texte', 'obligatoire' => true]],
    ])->assertCreated()->assertJsonPath('data.champs.0.cle', 'seminaire')->json('data.id');

    expect(ModeleActe::query()->find($id)->corps)->toBe('<p style="text-align: justify">{{civilite}} {{nom_complet}} a participé au {{seminaire}}.</p>');

    $this->actingAs($admin)->putJson(route('modeles-actes.update', $id), ['nom' => 'X', 'titre' => 'X', 'corps' => '<p>{{inconnue}}</p>'])
        ->assertUnprocessable()->assertJsonValidationErrors('corps');
    $this->actingAs($admin)->putJson(route('modeles-actes.update', $id), ['nom' => 'X', 'titre' => 'X', 'corps' => '<p>x</p>', 'champs' => [['libelle' => 'Nom', 'type' => 'texte']]])
        ->assertUnprocessable()->assertJsonValidationErrors('champs.0.cle');
    $this->actingAs(User::factory()->membreEad()->create())->getJson(route('modeles-actes.index'))->assertForbidden();
});

it('previews a template as a PDF without saving anything', function (): void {
    $reponse = $this->actingAs(superAdmin())->postJson(route('modeles-actes.apercu'), [
        'nom' => 'Essai', 'titre' => 'ESSAI', 'corps' => '<p>{{nom_complet}}</p>',
    ])->assertOk();

    expect($reponse->headers->get('content-type'))->toBe('application/pdf')
        ->and($reponse->getContent())->toStartWith('%PDF')
        ->and(Acte::query()->count())->toBe(0);
});

it('deactivates rather than deletes a template already used', function (): void {
    $doctorant = doctorantInscrit($this->annee);
    $admin = superAdmin();
    $this->actingAs($admin)->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $this->annee->id]);

    $this->actingAs($admin)->deleteJson(route('modeles-actes.destroy', $this->attestation))->assertConflict();
    $this->actingAs($admin)->deleteJson(route('modeles-actes.destroy', $this->admission))->assertNoContent();
});

it('keeps the text of delivered acts when the template changes', function (): void {
    $doctorant = doctorantInscrit($this->annee);
    $admin = superAdmin();
    $this->actingAs($admin)->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $this->annee->id]);

    $this->attestation->update(['corps' => '<p>Nouveau texte</p>']);

    expect(Acte::query()->sole()->contenu)->toContain('régulièrement inscrite');
});

it('leaves the signatory name to the stamp unless asked to print it', function (): void {
    $doctorant = doctorantInscrit($this->annee);
    $admin = superAdmin();
    $delivrer = fn () => $this->actingAs($admin)->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $this->annee->id]);

    $delivrer();
    $html = GenerateurPdfActes::html(Acte::query()->get());
    expect($html)->toContain('Le Directeur,')->toContain('Fait à&nbsp;')->toContain('Mahajanga, le ')->not->toContain('ASSOUMACOU')->not->toContain('Professeure Titulaire');

    $this->actingAs($admin)->post(route('reglages-actes.update'), [
        'afficher_nom_signataire' => true, 'signataire_nom' => 'ASSOUMACOU Elia Béatrice', 'signataire_fonction' => 'Le Directeur,', 'signataire_titre' => 'Professeure Titulaire', 'ville' => 'Mahajanga',
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.afficher_nom_signataire', true);
    Acte::query()->delete();
    $delivrer();

    expect(GenerateurPdfActes::html(Acte::query()->get()))->toContain('ASSOUMACOU Elia Béatrice')->toContain('Professeure Titulaire');
});

it('warns before delivering the same act twice for the same year, and delivers it once confirmed', function (): void {
    $doctorant = doctorantInscrit($this->annee);
    $admin = superAdmin();
    $corps = ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $this->annee->id];

    $this->actingAs($admin)->postJson(route('actes.store'), $corps)->assertCreated();
    $this->actingAs($admin)->postJson(route('actes.store'), $corps)
        ->assertStatus(409)
        ->assertJsonPath('code', 'deja_delivre')
        ->assertJsonPath('deja.0.numero', 'EDGVM/'.now()->year.'/000001')
        ->assertJsonPath('deja.0.annee', $this->annee->libelle)
        ->assertJsonPath('message', fn (string $message) => str_contains($message, 'RABE Fanja a déjà reçu cet acte pour '.$this->annee->libelle));
    expect(Acte::query()->count())->toBe(1);

    $this->actingAs($admin)->postJson(route('actes.store'), [...$corps, 'doublons' => 'confirmer'])->assertCreated()->assertJsonPath('data.numero', 'EDGVM/'.now()->year.'/000002');
    $this->actingAs($admin)->postJson(route('actes.store'), [...$corps, 'doublons' => 'ignorer'])->assertJsonValidationErrors('doublons');
});

it('does not count a cancelled act, nor one of another year, as already delivered', function (): void {
    $doctorant = doctorantInscrit($this->annee);
    $ancienne = AnneeUniversitaire::factory()->rentree(2025)->create();
    Inscription::factory()->for($doctorant)->for($ancienne, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();
    $admin = superAdmin();

    $id = $this->actingAs($admin)->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $ancienne->id])->assertCreated()->json('data.id');
    $this->actingAs($admin)->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $this->annee->id])->assertCreated();

    $this->actingAs($admin)->postJson(route('actes.annuler', $id), ['motif' => 'Erreur de saisie'])->assertOk();
    $this->actingAs($admin)->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $doctorant->uuid, 'annee_universitaire_id' => $ancienne->id])->assertCreated();
});

it('lists the students who already have the act before a bulk delivery, then delivers or skips them', function (): void {
    $deja = doctorantInscrit($this->annee, ['nom' => 'Deja']);
    $nouveau = doctorantInscrit($this->annee, ['nom' => 'Nouveau']);
    $admin = superAdmin();
    $this->actingAs($admin)->postJson(route('actes.store'), ['modele_acte_id' => $this->attestation->id, 'doctorant' => $deja->uuid, 'annee_universitaire_id' => $this->annee->id])->assertCreated();
    $corps = ['modele_acte_id' => $this->attestation->id, 'doctorants' => [$deja->uuid, $nouveau->uuid], 'annee_universitaire_id' => $this->annee->id];

    $this->actingAs($admin)->postJson(route('actes.lot'), $corps)
        ->assertStatus(409)->assertJsonCount(1, 'deja')->assertJsonPath('deja.0.doctorant', 'DEJA Fanja');
    expect(Acte::query()->count())->toBe(1);

    $this->actingAs($admin)->postJson(route('actes.lot'), [...$corps, 'doublons' => 'ignorer'])
        ->assertOk()->assertJsonCount(1, 'data.delivres')->assertJsonPath('data.erreurs.0.doctorant', 'DEJA Fanja')
        ->assertJsonPath('data.erreurs.0.message', fn (string $m) => str_contains($m, 'Déjà délivré'));
    $this->actingAs($admin)->postJson(route('actes.lot'), [...$corps, 'doublons' => 'confirmer'])->assertOk()->assertJsonCount(2, 'data.delivres');
});

it('offers the candidacy evaluation sheet for delivery again, as it is now issued at admission', function (): void {
    $fiche = ModeleActe::query()->where('code', 'fiche-evaluation-candidature')->sole();

    expect($fiche->actif)->toBeTrue();
    $this->actingAs(superAdmin())->getJson(route('modeles-actes.disponibles'))
        ->assertOk()->assertJsonFragment(['code' => 'fiche-evaluation-candidature']);
});

it('delivers in bulk a model that needs no registration, without lazy loading', function (): void {
    $fiche = ModeleActe::query()->where('code', 'fiche-evaluation-candidature')->sole();
    $fiche->update(['actif' => true]);
    $doctorants = [doctorantInscrit($this->annee, ['nom' => 'Andry']), doctorantInscrit($this->annee, ['nom' => 'Bema'])];

    $this->actingAs(superAdmin())->postJson(route('actes.lot'), [
        'modele_acte_id' => $fiche->id,
        'doctorants' => collect($doctorants)->pluck('uuid')->all(),
        'champs' => [
            'date_audition' => '2026-11-20',
            'heure_audition' => '09:00',
            'examinateur_1' => 'Pr RAKOTO Jean',
            'decision_examinateurs' => 'Favorable',
            'decision_conseil' => 'Admission',
            'modalite_audition' => 'PRESENTIEL',
        ],
    ])->assertOk()->assertJsonCount(2, 'data.delivres')->assertJsonPath('data.erreurs', []);
});

it('fills the examiners of the evaluation sheet from the team members, or freely', function (): void {
    $fiche = ModeleActe::query()->where('code', 'fiche-evaluation-candidature')->sole();
    $fiche->update(['actif' => true]);
    $doctorant = doctorantInscrit($this->annee);

    expect(collect($fiche->champs)->where('type', 'membre')->pluck('cle')->all())->toBe(['examinateur_1', 'examinateur_2', 'examinateur_3', 'examinateur_4', 'examinateur_5']);

    $this->actingAs(superAdmin())->postJson(route('actes.store'), ['modele_acte_id' => $fiche->id, 'doctorant' => $doctorant->uuid, 'champs' => [
        'date_audition' => '2026-11-20',
        'heure_audition' => '09:00',
        'examinateur_1' => 'Pr RAKOTO Jean',
        'examinateur_2' => 'Dr Personne Hors Liste',
        'decision_examinateurs' => 'Favorable',
        'decision_conseil' => 'Admission',
        'modalite_audition' => 'PRESENTIEL',
    ]])->assertCreated();

    expect(Acte::query()->sole()->contenu)->toContain('Examinateur 1 : Pr RAKOTO Jean')->toContain('Examinateur 2 : Dr Personne Hors Liste');

    $this->actingAs(superAdmin())->postJson(route('modeles-actes.store'), [
        'nom' => 'Procès-verbal', 'titre' => 'PROCÈS-VERBAL', 'corps' => '<p>Président : {{president}}</p>',
        'champs' => [['libelle' => 'Président', 'type' => 'membre', 'obligatoire' => true]],
    ])->assertCreated()->assertJsonPath('data.champs.0.type', 'membre');
});

it('lays out an evaluation sheet as a table of fields, without the empty ones, and leaves a letter as it is', function (): void {
    $acte = fn (array $valeurs): Acte => new Acte(['numero' => 'EDGVM/2026/000001', 'code_verification' => 'abc', 'signataire' => [], 'delivre_le' => now(), ...$valeurs]);
    $fiche = $acte([
        'titre' => "FICHE D'EVALUATION DU DOCTORANT",
        'contenu' => '<p style="text-align: center">(Cette fiche sera jointe au dossier du Doctorant)</p>'
            .'<p>Doctorant : <strong>RABE Hery</strong></p><p>Examinateurs : </p><p>Crédits accordés : 120 sur 150</p>'
            .'<p><strong>Examinateurs :</strong></p><p>Examinateur 1 : Pr RASOA</p><p>Examinateur 2 : </p>'
            .'<p>Décision : <strong>Admis en D3</strong></p><p>L\'audition s\'est déroulée en PRESENTIEL</p>',
    ]);
    $lettre = $acte(['titre' => 'ADMISSION EN DOCTORAT', 'contenu' => '<p>Doctorant : RABE Hery, à la suite de votre présentation.</p>']);

    $html = GenerateurPdfActes::html(collect([$fiche]));
    expect($html)->toContain('<table class="champs">')
        ->toContain('<th>Doctorant</th><td><strong>RABE Hery</strong></td>')
        ->toContain('<th>Crédits accordés</th><td>120 sur 150</td>')
        ->toContain('<tr class="section"><th colspan="2">Examinateurs</th></tr>')
        ->toContain('<th>Examinateur 1</th><td>Pr RASOA</td>')
        ->toContain('(Cette fiche sera jointe au dossier du Doctorant)')
        ->toContain('déroulée en PRESENTIEL')
        ->not->toContain('Examinateur 2')
        ->not->toContain('Examinateurs : </p>');
    expect(GenerateurPdfActes::html(collect([$lettre])))->not->toContain('class="champs"')->toContain('<p>Doctorant : RABE Hery, à la suite de votre présentation.</p>');
});

it('prints the signer title in bold above the signature', function (): void {
    $acte = new Acte(['numero' => 'EDGVM/2026/000001', 'code_verification' => 'abc', 'titre' => 'ATTESTATION', 'contenu' => '<p>Texte</p>', 'signataire' => ['fonction' => 'Le Directeur,'], 'delivre_le' => now()]);

    expect(GenerateurPdfActes::html(collect([$acte])))
        ->toContain('<div class="fonction-signataire">Le Directeur,</div>')
        ->toMatch('/\.fonction-signataire \{[^}]*font-weight: bold/');
});

it('always says the evaluation sheets are joined to the file, and puts it back once without touching an edited text', function (): void {
    $mention = '<p style="text-align: center">(Cette fiche sera jointe au dossier du Doctorant)</p>';
    $this->seed(ModelesActesSeeder::class);
    $corps = fn (string $code): string => ModeleActe::query()->where('code', $code)->value('corps');

    expect($corps('fiche-evaluation-doctorant'))->toStartWith($mention)
        ->and($corps('fiche-evaluation-candidature'))->toStartWith($mention)
        ->toContain("<p>Heure d'audition : {{heure_audition}}</p>\n<p>L'audition s'est déroulée en {{modalite_audition}}</p>")->toContain('<strong>Examinateurs :</strong>');

    ModeleActe::query()->where('code', 'fiche-evaluation-doctorant')->update(['corps' => '<p>Texte revu par l\'École</p>']);
    $migration = require collect(glob(database_path('migrations/*remettre_mention_dossier_fiches_evaluation.php')))->sole();
    $migration->up();
    $migration->up();

    expect($corps('fiche-evaluation-doctorant'))->toBe($mention."\n<p>Texte revu par l'École</p>")
        ->and(substr_count($corps('fiche-evaluation-candidature'), 'jointe au dossier'))->toBe(1)
        ->and($corps('attestation-inscription'))->not->toContain('jointe au dossier');
});

it('keeps a loaded evaluation sheet on one page with its signature', function (string $code): void {
    $modele = ModelesActesSeeder::modeles()[$code];
    $valeurs = array_fill_keys([...array_keys(GabaritActe::VARIABLES), ...array_column($modele['champs'], 'cle')], 'Pr RAKOTO Jean Baptiste');
    $valeurs['sujet_these'] = mb_strtoupper(str_repeat('Valorisation des plantes médicinales ', 8));
    $valeurs['remarques_comite'] = $valeurs['decision_examinateurs'] = str_repeat('Chapitre trois à reprendre avec la bibliographie. ', 8);
    $acte = new Acte(['numero' => 'EDGVM/2026/000001', 'code_verification' => 'abc', 'titre' => $modele['titre'], 'contenu' => GabaritActe::remplir($modele['corps'], $valeurs), 'signataire' => [], 'delivre_le' => now()]);

    expect(preg_match_all('#/Type\s*/Page\b(?!s)#', GenerateurPdfActes::generer(collect([$acte]))))->toBe(1);
})->with(['fiche-evaluation-doctorant', 'fiche-evaluation-candidature']);

it('drops the empty bullets of an evaluation sheet, and the list or the heading left empty', function (): void {
    $corps = '<p>Nom du directeur : {{directeur_these}}</p><ul><li><p>Nom du co-encadrant : <strong>{{co_encadrant}}</strong></p></li></ul>'
        ."<p><strong>Examinateurs :</strong></p>\n<ul>\n<li>Examinateur 1 : {{examinateur_1}}</li>\n<li>Examinateur 2 : {{examinateur_2}}</li>\n</ul>\n"
        .'<p>Remarques et recommandations : <strong>{{remarques_comite}}</strong></p><p>Décision : {{decision_comite}}</p>';
    $remplir = fn (array $valeurs): string => GabaritActe::remplir($corps, ['directeur_these' => 'Pr RAKOTO', 'decision_comite' => '', ...$valeurs]);

    expect($remplir(['examinateur_1' => 'Pr RABE Jean']))->toContain('<li>Examinateur 1 : Pr RABE Jean</li>')->not->toContain('Examinateur 2')
        ->not->toContain('co-encadrant')->not->toContain('Remarques')->not->toContain('Décision')
        ->and($remplir([]))->not->toContain('Examinateurs')->not->toContain('<ul>')->toContain('Nom du directeur : Pr RAKOTO');
});

it('puts the evaluation sheets in the layout of the school, without touching a text the school edited', function (): void {
    $this->seed(ModelesActesSeeder::class);
    $modele = fn (string $code): ModeleActe => ModeleActe::query()->where('code', $code)->sole();
    $migration = require collect(glob(database_path('migrations/*aligner_fiches_evaluation_sur_modele_ecole.php')))->sole();
    $troisLignes = require collect(glob(database_path('migrations/*audition_sur_trois_lignes_fiches_evaluation.php')))->sole();
    $document = require collect(glob(database_path('migrations/*ajouter_document_these_aux_fiches_evaluation.php')))->sole();
    $document->down();
    $troisLignes->down();
    $migration->down();
    ModeleActe::query()->where('code', 'fiche-evaluation-candidature')->update(['corps' => '<p>Texte revu par l\'École</p>']);

    expect($modele('fiche-evaluation-doctorant')->corps)->toContain('<p>Séance : {{seance_evaluation}}</p>');

    $migration->up();
    $troisLignes->up();
    (require collect(glob(database_path('migrations/*ajouter_ajourne_aux_avis_fiche_evaluation.php')))->sole())->up();
    expect($modele('fiche-evaluation-doctorant')->corps)->not->toContain('{{evaluation_document}}');
    $document->up();
    $document->up();

    expect($modele('fiche-evaluation-doctorant')->corps)->toBe(ModelesActesSeeder::modeles()['fiche-evaluation-doctorant']['corps'])
        ->and($modele('fiche-evaluation-doctorant')->champs)->toBe(ModelesActesSeeder::modeles()['fiche-evaluation-doctorant']['champs'])
        ->and(array_column($modele('fiche-evaluation-doctorant')->champs, 'cle'))->toContain('date_audition', 'examinateur_5')->not->toContain('seance_evaluation')
        ->and($modele('fiche-evaluation-candidature')->corps)->toBe('<p>Texte revu par l\'École</p>');
});

it('writes the date, the time and the mode of the hearing on three lines, without touching an edited line', function (): void {
    $this->seed(ModelesActesSeeder::class);
    $modele = fn (string $code): ModeleActe => ModeleActe::query()->where('code', $code)->sole();
    $migration = require collect(glob(database_path('migrations/*audition_sur_trois_lignes_fiches_evaluation.php')))->sole();
    $seeder = ModelesActesSeeder::modeles();
    $migration->down();
    $migration->down();

    expect($modele('fiche-evaluation-doctorant')->corps)->toContain("<p>Date d'audition : {{audition}}</p>")
        ->and(array_column($modele('fiche-evaluation-doctorant')->champs, 'cle'))->toContain('audition')->not->toContain('heure_audition');
    ModeleActe::query()->where('code', 'fiche-evaluation-candidature')->update(['corps' => '<p>Texte revu par l\'École</p>']);

    $migration->up();
    $migration->up();

    expect($modele('fiche-evaluation-doctorant')->corps)->toBe($seeder['fiche-evaluation-doctorant']['corps'])
        ->and($modele('fiche-evaluation-doctorant')->champs)->toBe($seeder['fiche-evaluation-doctorant']['champs'])
        ->and($modele('fiche-evaluation-candidature')->corps)->toBe('<p>Texte revu par l\'École</p>');

    $valeurs = ['date_audition' => '16 décembre 2026', 'heure_audition' => '17h00', 'modalite_audition' => 'PRESENTIEL'];
    expect(GabaritActe::remplir($seeder['fiche-evaluation-doctorant']['corps'], $valeurs))
        ->toContain("<p>Date d'audition : 16 décembre 2026</p>\n<p>Heure d'audition : 17h00</p>\n<p>L'audition s'est déroulée en PRESENTIEL</p>")
        ->and(GabaritActe::remplir($seeder['fiche-evaluation-doctorant']['corps'], ['date_audition' => '16 décembre 2026']))
        ->toContain("<p>Date d'audition : 16 décembre 2026</p>")->not->toContain("Heure d'audition")->not->toContain("L'audition");
});

it('turns the untouched admission certificate into the admission letter of the school, and back', function (): void {
    $modele = fn (): ModeleActe => ModeleActe::query()->where('code', 'admission-doctorat')->sole();
    $migration = require collect(glob(database_path('migrations/*lettre_admission_candidats_modele_ecole.php')))->sole();

    expect($modele()->corps)->toBe(ModelesActesSeeder::LETTRE_ADMISSION);
    $migration->down();
    expect($modele())->titre->toBe('ADMISSION EN DOCTORAT')->and(array_column($modele()->champs, 'cle'))->toBe(['date_presentation']);

    $migration->up();
    expect($modele())->titre->toBe("LETTRE D'ADMISSION EN PREMIÈRE ANNÉE DE DOCTORAT")->champs->toBe([])
        ->and($modele()->corps)->toBe(ModelesActesSeeder::LETTRE_ADMISSION);

    $modele()->update(['corps' => '<p>Lettre revue par l\'École</p>']);
    $migration->down();
    expect($modele()->corps)->toBe('<p>Lettre revue par l\'École</p>');
});

it('addresses the admission letter to Monsieur or Madame', function (string $genre, string $appel): void {
    $doctorant = Doctorant::factory()->create(['genre' => $genre]);

    expect(GabaritActe::valeurs($doctorant, null, $this->annee, $this->admission, [], 'EDGVM/2026/000001', now(), 'Mahajanga')['madame_monsieur'])->toBe($appel);
})->with([['F', 'Madame'], ['M', 'Monsieur']]);

it('keeps the admission letter on one page with its signature, even for a long name', function (): void {
    $doctorant = Doctorant::factory()->create(['nom' => 'ANDRIAMANDIMBIMANANA', 'prenoms' => 'Tsisarotiny Velonjara Klaindenis Andrianirina', 'genre' => 'M']);
    $valeurs = GabaritActe::valeurs($doctorant, null, $this->annee, $this->admission, [], 'EDGVM/2026/000001', now(), 'Mahajanga');
    $acte = new Acte(['numero' => 'EDGVM/2026/000001', 'code_verification' => 'abc', 'titre' => $this->admission->titre, 'contenu' => GabaritActe::remplir($this->admission->corps, $valeurs), 'signataire' => [], 'delivre_le' => now()]);

    expect(preg_match_all('#/Type\s*/Page\b(?!s)#', GenerateurPdfActes::generer(collect([$acte]))))->toBe(1)
        ->and($acte->contenu)->toContain('<br>À<br>Monsieur ANDRIAMANDIMBIMANANA')->toContain('<p>Monsieur,</p>');
});

it('adds « Ajourné(e) » to the opinions of the committee of the evaluation form, once', function (): void {
    $this->seed(ModelesActesSeeder::class);
    $options = fn (): array => collect(ModeleActe::query()->where('code', 'fiche-evaluation-doctorant')->sole()->champs)->firstWhere('cle', 'avis_comite')['options'];
    $migration = require collect(glob(database_path('migrations/*ajouter_ajourne_aux_avis_fiche_evaluation.php')))->sole();

    $migration->down();
    expect($options())->toBe(['Validé', 'Validé sous réserve', 'Non validé']);

    $migration->up();
    $migration->up();
    expect($options())->toBe(['Validé', 'Validé sous réserve', 'Non validé', 'Ajourné(e)'])
        ->and(ModeleActe::query()->where('code', 'fiche-evaluation-doctorant')->sole()->champs)->toBe(ModelesActesSeeder::modeles()['fiche-evaluation-doctorant']['champs']);
});
