<?php

use App\Actions\AdmettreCandidat;
use App\Enums\AvisEvaluation;
use App\Enums\ModaliteAudition;
use App\Enums\NiveauDoctorat;
use App\Models\Acte;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\ModeleActe;
use App\Models\Passage;
use App\Models\PieceJointe;
use App\Models\Reglage;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\AdmissionPrononcee;
use App\Notifications\ConvocationIntervenant;
use App\Notifications\ConvocationPassage;
use App\Notifications\DecisionCandidature;
use App\Notifications\InvitationPlateforme;
use App\Support\FichesCandidature;
use App\Support\FichesResultat;
use App\Support\GenerateurFichesEvaluation;
use App\Support\GenerateurPdfActes;
use App\Support\ProgrammeSeance;
use Database\Seeders\ModelesActesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Notification::fake();
    $this->seed(ModelesActesSeeder::class);
    $this->annee = anneeCourante();
    tarifsInscription(['D1' => 700_000, 'D2' => 700_000, 'D3' => 700_000, 'derogation' => 700_000]);
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
});

function nouveauCandidat(EquipeAccueil $equipe, string $nom = 'Rabe', string $email = 'rabe@exemple.mg'): Doctorant
{
    $id = test()->actingAs(test()->admin)->postJson(route('doctorants.store'), [
        'nom' => $nom, 'prenoms' => 'Fanja', 'email' => $email, 'equipe_accueil_id' => $equipe->id, 'sujet_these' => 'Plantes du Boeny',
        'statut' => 'candidat', 'inscription' => ['annee_universitaire_id' => test()->annee->id, 'niveau' => 'D1'],
    ])->assertCreated()->json('data.id');

    return Doctorant::query()->where('uuid', $id)->sole();
}

function presentation(array $valeurs = []): Seance
{
    return Seance::factory()->create(['type' => 'presentation_projet', 'titre' => 'Présentation de projet de thèse', 'date' => '2026-12-10', 'heure_debut' => '08:00', ...$valeurs]);
}

it('registers a candidate without registration, fees, access or real student id, apart from the students', function (): void {
    $candidat = nouveauCandidat($this->equipe);

    expect($candidat->matricule)->toBe('CAND-'.now()->year.'-0001')
        ->and($candidat->user->actif)->toBeFalse()
        ->and($candidat->inscriptions()->count())->toBe(0)
        ->and($candidat->frais()->count())->toBe(0)
        ->and($candidat->candidature_le->toDateString())->toBe(today()->toDateString());
    Notification::assertNotSentTo($candidat->user, InvitationPlateforme::class);

    $this->actingAs($this->admin)->getJson(route('doctorants.index'))->assertJsonCount(0, 'data');
    $this->actingAs($this->admin)->getJson(route('doctorants.index', ['statut' => 'candidat']))->assertJsonCount(1, 'data');
    $this->actingAs($this->admin)->getJson(route('candidats.index'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.est_candidat', true)->assertJsonPath('data.0.candidature.decision', null);
    $this->actingAs($this->admin)->getJson(route('candidats.compteurs'))->assertJsonPath('tous', 1)->assertJsonPath('en_attente', 1)->assertJsonPath('admis', 0);
});

it('keeps the file reference of a candidate, unique and searchable, for the school only', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    $autre = nouveauCandidat($this->equipe, 'Zafy', 'zafy@exemple.mg');

    $this->actingAs($this->admin)->patchJson(route('doctorants.update', $candidat), ['reference_dossier' => ' d 022 / 26 '])->assertOk();
    expect($candidat->fresh()->reference_dossier)->toBe('D022/26');

    $this->actingAs($this->admin)->patchJson(route('doctorants.update', $autre), ['reference_dossier' => 'D022/26'])
        ->assertUnprocessable()->assertJsonValidationErrors(['reference_dossier' => 'Cette référence est déjà celle d\'un autre dossier.']);
    $this->actingAs($this->admin)->patchJson(route('doctorants.update', $autre), ['reference_dossier' => str_repeat('D', 21)])->assertJsonValidationErrors('reference_dossier');

    $this->actingAs($this->admin)->getJson(route('candidats.index', ['recherche' => 'd022/26']))->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference_dossier', 'D022/26');
    $this->actingAs($this->admin)->getJson(route('doctorants.show', $candidat))->assertJsonPath('data.reference_dossier', 'D022/26');

    $candidat->update(['statut' => 'actif']);
    $candidat->user->update(['actif' => true]);
    $this->actingAs($candidat->user)->getJson(route('doctorants.show', $candidat))->assertOk()->assertJsonMissingPath('data.reference_dossier');
});

it('keeps a candidate off the public site, with the subject in capitals, until the admission', function (): void {
    $id = $this->actingAs($this->admin)->postJson(route('doctorants.store'), [
        'nom' => 'Soa', 'prenoms' => 'Lala', 'email' => 'soa@exemple.mg', 'equipe_accueil_id' => $this->equipe->id,
        'sujet_these' => 'Étude de l’érosion à Mahajanga', 'statut' => 'candidat', 'visible_annuaire' => true,
    ])->assertCreated()->json('data.id');
    $candidat = Doctorant::query()->where('uuid', $id)->sole();

    expect($candidat->visible_annuaire)->toBeFalse()->and($candidat->sujet_these)->toBe('ÉTUDE DE L’ÉROSION À MAHAJANGA');

    $candidat->update(['visible_annuaire' => true, 'sujet_these' => 'Forêts sèches']);
    expect($candidat->refresh()->visible_annuaire)->toBeFalse()->and($candidat->sujet_these)->toBe('FORÊTS SÈCHES');

    $candidat->update(['decision_candidature' => 'admis']);
    app(AdmettreCandidat::class)($candidat, $this->admin);
    expect($candidat->refresh()->visible_annuaire)->toBeTrue();

    $candidat->update(['visible_annuaire' => false, 'sujet_these' => 'Forêts sèches']);
    expect($candidat->refresh()->visible_annuaire)->toBeFalse()->and($candidat->sujet_these)->toBe('FORÊTS SÈCHES');
});

it('offers the candidates for a thesis project presentation, and keeps them out of the other sessions', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    Doctorant::factory()->dansEquipe($this->equipe)->create(['nom' => 'Ancien']);
    $projet = presentation();
    $seminaire = Seance::factory()->create(['date' => '2026-12-11']);

    $this->actingAs($this->admin)->getJson(route('seances.candidats', $projet))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $candidat->uuid)->assertJsonPath('data.0.raison', null);
    $this->actingAs($this->admin)->postJson(route('seances.passages', $projet), ['doctorants' => [$candidat->uuid]])
        ->assertJsonPath('ajoutes', 1)->assertJsonPath('refuses', []);
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seminaire), ['doctorants' => [$candidat->uuid]])
        ->assertJsonPath('ajoutes', 0)->assertJsonPath('refuses.0.raison', fn (string $r) => str_contains($r, 'présentation de projet'));
});

it('admits the candidates declared admitted: student id, D1 with fees, admission letter, access and notification', function (): void {
    Reglage::definir('inscription.date_limite', '2027-01-15');
    $admis = nouveauCandidat($this->equipe, 'Rabe', 'rabe@exemple.mg');
    $ajourne = nouveauCandidat($this->equipe, 'Zafy', 'zafy@exemple.mg');
    $seance = presentation();
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$admis->uuid, $ajourne->uuid]])->assertOk();
    [$pAdmis, $pAjourne] = [Passage::query()->where('doctorant_id', $admis->id)->sole(), Passage::query()->where('doctorant_id', $ajourne->id)->sole()];

    $this->actingAs($this->admin)->putJson(route('passages.decision', $pAdmis), ['decision' => 'admis'])->assertOk()->assertJsonPath('data.passages.0.decision_libelle', 'Admis');
    $this->actingAs($this->admin)->putJson(route('passages.decision', $pAjourne), ['decision' => 'ajourne', 'observation' => 'Préciser la méthodologie.'])->assertOk();
    $this->actingAs($this->admin)->putJson(route('passages.decision', $pAdmis), ['decision' => 'reçu'])->assertJsonValidationErrors('decision');
    $this->actingAs($this->admin)->getJson(route('candidats.compteurs'))->assertJsonPath('admis_jury', 1)->assertJsonPath('ajourne', 1);

    $this->actingAs($this->admin)->postJson(route('candidats.admettre-lot'), ['ids' => [$admis->uuid, $ajourne->uuid]])->assertOk()->assertJsonCount(1, 'admis')->assertJsonPath('admis.0.matricule', 'EDGVM-'.now()->year.'-0001');

    $admis->refresh();
    $inscription = $admis->inscriptions()->sole();
    expect($admis->statut->value)->toBe('actif')
        ->and($admis->admis_le)->not->toBeNull()
        ->and($admis->user->actif)->toBeTrue()
        ->and($inscription->niveau->value)->toBe('D1')
        ->and($inscription->annee_universitaire_id)->toBe($this->annee->id)
        ->and((int) $admis->frais()->sum('montant'))->toBe(700_000);
    $acte = Acte::query()->where('doctorant_id', $admis->id)->sole();
    expect($acte->modele->code)->toBe('admission-doctorat')->and($acte->titre)->toBe("LETTRE D'ADMISSION EN PREMIÈRE ANNÉE DE DOCTORAT")
        ->and($acte->contenu)->toContain('<br>À<br>Madame, Monsieur '.e($admis->nomComplet()).'</p>')
        ->toContain("au titre de l'année universitaire {$this->annee->libelle}")->toContain('<li>Deux (02) photos')
        ->and($acte->donnees)->toBeNull();

    Notification::assertSentTo($admis->user, InvitationPlateforme::class);
    Notification::assertSentTo($admis->user, AdmissionPrononcee::class, function (AdmissionPrononcee $n) use ($admis): bool {
        $courriel = $n->toMail($admis->user);

        return array_map(fn (array $p): string => preg_replace('/-(EDGVM|\d{4}-).*$/', '', $p['name']), $courriel->rawAttachments) === ['lettre-admission', 'liste-des-candidats-admis'] && str_contains($n->toArray($admis->user)['message'], '700')
            && str_starts_with($courriel->subject, "Notification d'admission en première année de doctorat (D1), ")
            && $courriel->greeting === 'Madame, Monsieur '.$admis->nomComplet().','
            && (string) $courriel->introLines[0] === 'Nous avons le plaisir de vous informer que votre admission en première année de doctorat (D1) au sein de l&#039;École Doctorale Génie du Vivant et Modélisation (EDGVM) <strong>est validée</strong>.'
            && $courriel->introLines[1] === "Les démarches d'inscription administrative sont d'ores et déjà ouvertes. Nous vous invitons à finaliser votre dossier d'inscription auprès de la scolarité avant la date limite fixée au 15 janvier 2027."
            && end($courriel->introLines) === "Restant à votre disposition pour tout renseignement complémentaire, nous vous prions d'agréer, Madame, Monsieur, l'expression de nos salutations distinguées.";
    });
    expect($ajourne->fresh()->statut->value)->toBe('candidat');

    $this->actingAs($this->admin)->putJson(route('passages.decision', $pAdmis), ['decision' => 'non_admis'])->assertUnprocessable();
    $this->actingAs($this->admin)->postJson(route('candidats.admettre-lot'), ['ids' => [$admis->uuid]])->assertUnprocessable();
    $this->actingAs($this->admin)->getJson(route('candidats.compteurs'))->assertJsonPath('admis', 1)->assertJsonPath('tous', 1);
});

it('informs the postponed and refused candidates by e-mail only, once', function (): void {
    $ajourne = nouveauCandidat($this->equipe, 'Zafy', 'zafy@exemple.mg');
    $refuse = nouveauCandidat($this->equipe, 'Bema', 'bema@exemple.mg');
    $seance = presentation();
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$ajourne->uuid, $refuse->uuid]]);
    $this->actingAs($this->admin)->putJson(route('passages.decision', Passage::query()->where('doctorant_id', $ajourne->id)->sole()), ['decision' => 'ajourne']);
    $this->actingAs($this->admin)->putJson(route('passages.decision', Passage::query()->where('doctorant_id', $refuse->id)->sole()), ['decision' => 'non_admis']);

    $this->actingAs($this->admin)->postJson(route('candidats.informer-lot'), ['ids' => [$ajourne->uuid, $refuse->uuid]])->assertOk();
    Notification::assertSentTo($ajourne->user, DecisionCandidature::class, fn (DecisionCandidature $n, array $canaux) => $canaux === ['mail']);
    Notification::assertSentTo($refuse->user, DecisionCandidature::class);
    $this->actingAs($this->admin)->postJson(route('candidats.informer-lot'), ['ids' => [$ajourne->uuid, $refuse->uuid]])->assertUnprocessable();

    $suivante = presentation(['date' => '2027-01-15']);
    $this->actingAs($this->admin)->postJson(route('seances.passages', $suivante), ['doctorants' => [$ajourne->uuid, $refuse->uuid]])
        ->assertJsonPath('ajoutes', 1)->assertJsonPath('refuses.0.raison', 'Candidature non retenue.');
});

it('admits from the candidate file only after the jury said so', function (): void {
    $candidat = nouveauCandidat($this->equipe);

    $this->actingAs($this->admin)->postJson(route('candidats.admettre', $candidat))->assertUnprocessable()->assertJsonPath('message', "Le jury n'a pas déclaré RABE Fanja admis.");

    $candidat->update(['decision_candidature' => 'admis']);
    $this->actingAs($this->admin)->postJson(route('candidats.admettre', $candidat))->assertOk()->assertJsonPath('message', fn (string $m) => str_contains($m, 'inscrit en D1'));
    $this->actingAs($this->admin)->postJson(route('candidats.admettre', $candidat))->assertUnprocessable();
});

it('imports a file of candidates: no level, no student id, no access, even if the file has those columns', function (): void {
    $csv = "Nom;Prénoms;E-mail;Équipe;Sujet de thèse;Niveau;Matricule\n"
        ."Rasoa;Mialy;mialy@exemple.mg;EAD 1;Plantes marines;D2;EDGVM-9999\n"
        ."Bema;Paul;paul@exemple.mg;EAD 9;Géologie;;\n";
    $fichier = fn () => UploadedFile::fake()->createWithContent('candidats.csv', $csv);

    $this->actingAs($this->admin)->post(route('doctorants.import'), ['fichier' => $fichier(), 'simulation' => true, 'candidats' => true], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.valides', 1)->assertJsonPath('data.apercu.0.niveau', null)->assertJsonPath('data.erreurs.0.ligne', 3);
    expect(Doctorant::query()->count())->toBe(0);

    $this->actingAs($this->admin)->post(route('doctorants.import'), ['fichier' => $fichier(), 'candidats' => true, 'envoyer_invitation' => true], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.crees', 1);

    $candidat = Doctorant::query()->sole();
    expect($candidat->statut->value)->toBe('candidat')
        ->and($candidat->matricule)->toStartWith('CAND-')
        ->and($candidat->inscriptions()->count())->toBe(0)
        ->and($candidat->user->actif)->toBeFalse();
    Notification::assertNotSentTo($candidat->user, InvitationPlateforme::class);

    $modele = $this->actingAs($this->admin)->get(route('candidats.modele-import'))->assertOk()->streamedContent();
    expect($modele)->toContain('Nom;Prénoms')->not->toContain('Niveau')->not->toContain('Matricule');
});

it('exports the candidates with the list filters, in Excel or CSV, for the school only', function (): void {
    $attente = nouveauCandidat($this->equipe, 'Rabe', 'rabe@exemple.mg');
    $ajourne = nouveauCandidat($this->equipe, 'Zafy', 'zafy@exemple.mg');
    $ajourne->update(['decision_candidature' => 'ajourne']);

    $csv = $this->actingAs($this->admin)->get(route('candidats.export', ['format' => 'csv']))->assertOk()->streamedContent();
    expect($csv)->toContain('Numéro;"Réf. dossier";Nom;Prénoms')->toContain('RABE')->toContain('ZAFY')->toContain('Ajourné')->toContain('En attente');

    $filtre = $this->actingAs($this->admin)->get(route('candidats.export', ['format' => 'csv', 'etat' => 'ajourne']))->streamedContent();
    expect($filtre)->toContain('ZAFY')->not->toContain('RABE');

    $this->actingAs($this->admin)->get(route('candidats.export', ['format' => 'xlsx']))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->get(route('candidats.export', ['format' => 'csv']))->assertForbidden();
});

it('refuses any act to a candidate before admission, then delivers the admission letter on admission', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    $modele = ModeleActe::query()->where('code', 'admission-doctorat')->sole();

    $this->actingAs($this->admin)->postJson(route('actes.store'), ['modele_acte_id' => $modele->id, 'doctorant' => $candidat->uuid, 'champs' => ['date_presentation' => '2026-12-10']])
        ->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'aucun acte avant la décision du jury'));
    $this->actingAs($this->admin)->postJson(route('actes.lot'), ['modele_acte_id' => $modele->id, 'doctorants' => [$candidat->uuid], 'champs' => ['date_presentation' => '2026-12-10']])
        ->assertOk()->assertJsonCount(0, 'data.delivres')->assertJsonCount(1, 'data.erreurs');

    $candidat->update(['decision_candidature' => 'admis']);
    $this->actingAs($this->admin)->postJson(route('candidats.admettre', $candidat))->assertOk();
    expect(Acte::query()->where('doctorant_id', $candidat->id)->count())->toBe(1);
});

it('delivers the candidature evaluation form with the admission letter, filled from the presentation and its jury', function (): void {
    $admis = nouveauCandidat($this->equipe);
    $seance = presentation(['lieu' => 'Salle de conférence']);
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$admis->uuid]])->assertOk();
    $passage = Passage::query()->where('doctorant_id', $admis->id)->sole();
    $passage->intervenants()->attach([
        MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'ASSOUMACOU Elia Béatrice'])->id => ['role' => 'jury'],
        MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RAKOTOARIVELO Jean Baptiste'])->id => ['role' => 'jury'],
    ]);
    $this->actingAs($this->admin)->putJson(route('passages.decision', $passage), ['decision' => 'admis', 'observation' => 'Bon projet de thèse, ambitieux'])->assertOk();

    $this->actingAs($this->admin)->postJson(route('candidats.admettre', $admis->uuid))->assertOk();

    $actes = Acte::query()->where('doctorant_id', $admis->id)->with('modele')->get()->keyBy(fn (Acte $a) => $a->modele->code);
    expect($actes->keys()->sort()->values()->all())->toBe(['admission-doctorat', 'fiche-evaluation-candidature'])
        ->and($actes['fiche-evaluation-candidature']->donnees)->toMatchArray([
            'date_audition' => '2026-12-10',
            'heure_audition' => $passage->debut->format('H:i'),
            'examinateur_1' => 'Pr ASSOUMACOU Elia Béatrice',
            'examinateur_2' => 'Pr RAKOTOARIVELO Jean Baptiste',
            'decision_examinateurs' => 'Projet de recherche validé, Bon projet de thèse, ambitieux',
            'decision_conseil' => 'Admission',
            'modalite_audition' => 'PRESENTIEL',
        ]);
    Notification::assertSentTo($admis->fresh()->user, AdmissionPrononcee::class, fn (AdmissionPrononcee $n) => str_starts_with($n->toMail($admis->fresh()->user)->subject, "Notification d'admission en première année de doctorat (D1), ")
        && collect($n->toMail($admis->fresh()->user)->rawAttachments)
            ->map(fn (array $piece): string => preg_replace('/-(EDGVM|\d{4}-).*$/', '', $piece['name']))->all() === ['lettre-admission', 'liste-des-candidats-admis']);

    $lettre = GenerateurPdfActes::html(collect([$actes['admission-doctorat']]));
    expect($lettre)->not->toContain('<h1 class="titre">')->toMatch('/class="page[^"]* lettre"/')
        ->toContain("<strong><u>Objet</u></strong>\u{00A0}: Admission en 1ère année de Doctorat");

    $fiche = $actes['fiche-evaluation-candidature'];
    $html = GenerateurPdfActes::html(collect([$fiche]));
    expect($html)->toContain(e("FICHE D'EVALUATION POUR CANDIDATURE EN DOCTORAT"))
        ->toContain('(Cette fiche sera jointe au dossier du Doctorant)')
        ->toContain('<p>Candidat(e) : <strong>'.e($admis->nomComplet()).'</strong></p>')
        ->toContain('<li>Examinateur 1 : Pr ASSOUMACOU Elia Béatrice</li>')->not->toMatch('#<li>Examinateur \d : </li>#')
        ->toContain('<p>Décision des examinateurs : <strong>Projet de recherche validé, Bon projet de thèse, ambitieux</strong></p>')
        ->toContain("<p>Décision du Conseil de l'École Doctorale : <strong>Admission</strong></p>")
        ->toContain("<p>Heure d'audition : ".$passage->debut->format('H\\hi')."</p>\n<p>L'audition s'est déroulée en PRESENTIEL</p>")->not->toContain('<table class="champs">')
        ->not->toContain('Avis du jury sur le projet :');
});

it('keeps the candidature evaluation form at the school: the student neither sees, downloads nor requests it', function (): void {
    $passage = candidatDecide($this->equipe, 'Rabe', 'admis', presentation());
    $passage->intervenants()->attach(MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RASOA Lalao'])->id, ['role' => 'jury']);
    $this->actingAs($this->admin)->postJson(route('candidats.admettre', $passage->doctorant->uuid))->assertOk();
    $actes = Acte::query()->where('doctorant_id', $passage->doctorant_id)->with('modele')->get()->keyBy(fn (Acte $a) => $a->modele->code);
    [$lettre, $fiche] = [$actes['admission-doctorat'], $actes['fiche-evaluation-candidature']];
    $doctorant = $passage->doctorant->fresh()->user;

    $this->actingAs($doctorant)->getJson(route('actes.index'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $lettre->id);
    $this->get("/telechargements/actes/{$lettre->id}.pdf")->assertOk();
    $this->get("/telechargements/actes/{$fiche->id}.pdf")->assertForbidden();
    $this->get('/telechargements/actes.pdf?ids[]='.$fiche->id)->assertNotFound();
    expect($this->getJson('/api/mon-espace')->assertOk()->json('data.actes'))->toMatchArray(['valides' => 1]);
    $this->getJson('/api/demandes-documents/catalogue')->assertOk()
        ->assertJsonFragment(['code' => 'admission-doctorat'])->assertJsonMissing(['code' => 'fiche-evaluation-candidature']);
    $this->postJson('/api/demandes-documents', ['modele_acte_id' => $fiche->modele_acte_id, 'format' => 'papier'])->assertJsonValidationErrors('modele_acte_id');

    $this->actingAs($this->admin)->getJson(route('actes.index'))->assertJsonCount(2, 'data');
    $this->get("/telechargements/actes/{$fiche->id}.pdf")->assertOk();
});

it('sends a trial of the admission e-mail to the school only, identical to the real one, and records nothing', function (): void {
    $passage = candidatDecide($this->equipe, 'Rabe', 'admis', presentation());
    $candidat = $passage->doctorant;
    $etat = fn (): array => [$candidat->fresh()->getAttributes(), $candidat->user->fresh()->getAttributes(), $passage->fresh()->getAttributes(), Acte::query()->count(), Inscription::query()->count(), $candidat->frais()->count(), $candidat->user->notifications()->count()];
    $avant = $etat();
    Notification::fake();

    $this->actingAs($this->admin)->postJson(route('candidats.essai-admission', $candidat), ['adresse' => ' Scolarite@Exemple.mg '])
        ->assertOk()->assertJsonPath('message', "Essai envoyé à scolarite@exemple.mg seulement, pas à {$candidat->nomComplet()}.");

    $essai = null;
    Notification::assertCount(1);
    Notification::assertSentOnDemand(AdmissionPrononcee::class, function (AdmissionPrononcee $n, array $canaux, $destinataire) use (&$essai): bool {
        $essai = $n->toMail($destinataire);

        return $destinataire->routes['mail'] === 'scolarite@exemple.mg' && $canaux === ['mail'];
    });
    expect($etat())->toEqual($avant)
        ->and($essai->subject)->toStartWith("Essai : Notification d'admission en première année de doctorat (D1), ")
        ->and((string) $essai->introLines[0])->toContain('Ceci est un essai')->toContain('pas encore admis')
        ->and($essai->rawAttachments)->toHaveCount(2)
        ->and($essai->rawAttachments[0]['name'])->toBe('lettre-admission-essai.pdf')
        ->and($essai->rawAttachments[0]['data'])->toStartWith('%PDF');

    /* Le vrai envoi, ensuite : même texte, même matricule, mêmes droits, premier numéro d'acte de l'année */
    $this->postJson(route('candidats.admettre', $candidat))->assertOk();
    expect(Acte::query()->where('doctorant_id', $candidat->id)->sole()->numero)->toEndWith('/000001');
    Notification::assertSentTo($candidat->user, AdmissionPrononcee::class, function (AdmissionPrononcee $n) use ($candidat, $essai): bool {
        $vrai = $n->toMail($candidat->user->fresh());
        $texte = fn (array $lignes): array => array_map(fn ($ligne): string => preg_replace('/(N° EDGVM\S+|Numérotée à l&#0?39;admission)/', 'N', (string) $ligne), $lignes);
        expect($texte(array_slice($essai->introLines, 1)))->toBe($texte($vrai->introLines))
            ->and($essai->outroLines)->toEqual($vrai->outroLines)
            ->and($essai->rawAttachments[1])->toEqual($vrai->rawAttachments[1]);

        return ! $n->essai;
    });
});

it('refuses a trial of the admission sent to the candidate, for someone not admitted, or asked by someone else', function (): void {
    $seance = presentation();
    $admis = candidatDecide($this->equipe, 'Rabe', 'admis', $seance)->doctorant;
    $ajourne = candidatDecide($this->equipe, 'Zafy', 'ajourne', $seance)->doctorant;
    Notification::fake();

    $this->actingAs($this->admin);
    $this->postJson(route('candidats.essai-admission', $admis), ['adresse' => 'RABE@exemple.mg'])->assertJsonValidationErrors(['adresse' => "C'est l'adresse du candidat"]);
    $this->postJson(route('candidats.essai-admission', $admis), ['adresse' => 'pas une adresse'])->assertJsonValidationErrors('adresse');
    $this->postJson(route('candidats.essai-admission', $ajourne), ['adresse' => 'scolarite@exemple.mg'])->assertUnprocessable()->assertJsonPath('message', fn (string $m): bool => str_contains($m, "n'a pas déclaré"));
    foreach ([User::factory()->membreEad($this->equipe)->create(), Doctorant::factory()->dansEquipe($this->equipe)->create()->user] as $utilisateur) {
        $this->actingAs($utilisateur)->postJson(route('candidats.essai-admission', $admis), ['adresse' => 'scolarite@exemple.mg'])->assertForbidden();
    }
    Notification::assertNothingSent();
});

it('spaces the e-mails of a group admission, information or resending by thirty seconds, never in a burst', function (): void {
    $seance = presentation();
    $admis = collect(['Rabe', 'Soa', 'Tiana'])->map(fn (string $nom): Doctorant => candidatDecide($this->equipe, $nom, 'admis', $seance)->doctorant);
    $ajournes = collect(['Vola', 'Zafy'])->map(fn (string $nom): Doctorant => candidatDecide($this->equipe, $nom, 'ajourne', $seance)->doctorant);
    Notification::fake();

    $this->actingAs($this->admin)->postJson(route('candidats.admettre-lot'), ['ids' => $admis->pluck('uuid')->all()])->assertOk()->assertJsonCount(3, 'admis');
    $this->postJson(route('candidats.informer-lot'), ['ids' => $ajournes->pluck('uuid')->all()])->assertOk();
    $this->postJson(route('evaluations.candidatures.renvoyer'), ['passages' => Passage::query()->whereIn('doctorant_id', $admis->pluck('id'))->pluck('id')->all()])->assertOk();

    $delais = collect();
    foreach ([...$admis, ...$ajournes] as $doctorant) {
        foreach ([AdmissionPrononcee::class, InvitationPlateforme::class, DecisionCandidature::class] as $classe) {
            $delais->push(...Notification::sent($doctorant->user, $classe)->map(fn ($n): ?int => $n->delay['mail'] ?? null));
        }
    }
    $delais = $delais->sort()->values();
    expect($delais)->toHaveCount(11)
        ->and($delais->first())->toBe(0)
        ->and($delais->sliding(2)->every(fn ($paire): bool => $paire->last() - $paire->first() >= 28))->toBeTrue();
});

it('prints blank candidacy evaluation sheets for the jury of a project presentation', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    $autre = nouveauCandidat($this->equipe, 'Zafy', 'zafy@exemple.mg');
    $seance = presentation(['lieu' => 'Salle EDGVM']);
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$candidat->uuid, $autre->uuid]])->assertOk();
    $passage = Passage::query()->where('doctorant_id', $candidat->id)->sole();
    $passage->intervenants()->attach(MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RABE Hery'])->id, ['role' => 'jury']);
    $passage->intervenants()->attach(MembreEquipe::factory()->create(['titre' => 'Dr', 'nom' => 'SOA Lala'])->id, ['role' => 'moderateur']);

    $this->actingAs($this->admin)->get(route('seances.fiches-candidature', [$seance, 'passages' => [$passage->id]]))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $html = FichesCandidature::html(collect([$passage->load(['seance', 'doctorant.equipeAccueil', 'intervenants'])]));
    expect($html)->toContain("FICHE D'ÉVALUATION")
        ->toContain('Nom du candidat : <strong>'.e($candidat->nomComplet()).'</strong>')
        ->toContain('Candidature en première année (D1)')
        ->toContain('EAD 1 : <strong>'.e($this->equipe->nom).'</strong>')
        ->toContain('Titre de la thèse : <strong>PLANTES DU BOENY</strong>')
        ->toContain('Évaluation du projet de thèse')
        ->toContain('Avis du jury sur le projet :')
        ->toContain('<th class="comite-valide">Admis</th>')
        ->toContain('<th class="non-valide">Ajourné</th>')
        ->toContain('<th class="reserve">Non admis</th>')
        ->toContain('Nom et signatures des membres du jury :')
        ->toContain('Pr RABE Hery (Jury)')
        ->toContain('Authenticité')
        ->not->toContain('Nom du doctorant')
        ->not->toContain('formation doctorale')
        ->not->toContain('/150')
        ->not->toContain('ADMIS :')
        ->not->toContain('comité de suivi');
    expect(Acte::query()->count())->toBe(0);
});

it('prints every passage of the presentation when none is chosen, and flags the session', function (): void {
    $seance = presentation();
    $candidat = nouveauCandidat($this->equipe);
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$candidat->uuid]])->assertOk();

    $this->actingAs($this->admin)->getJson(route('doctorants.show', $candidat->uuid))
        ->assertJsonPath('data.candidature.presentations.0.passage_id', Passage::query()->where('doctorant_id', $candidat->id)->value('id'));
    $this->actingAs($this->admin)->getJson(route('candidats.index'))
        ->assertJsonPath('data.0.candidature.presentations.0.passage_id', Passage::query()->where('doctorant_id', $candidat->id)->value('id'));

    $this->actingAs($this->admin)->get(route('seances.fiches-candidature', $seance))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($this->admin)->getJson(route('seances.show', $seance))->assertJsonPath('data.fiches_candidature', true);
    $this->actingAs($this->admin)->getJson(route('seances.show', Seance::factory()->create()))->assertJsonPath('data.fiches_candidature', false);
});

it('refuses candidacy sheets outside a project presentation, without passage, or to other roles', function (): void {
    $seminaire = Seance::factory()->create();
    Passage::factory()->for($seminaire)->create();
    $vide = presentation();

    $this->actingAs($this->admin)->get(route('seances.fiches-candidature', $seminaire))->assertStatus(422);
    $this->actingAs($this->admin)->get(route('seances.fiches-candidature', $vide))->assertNotFound();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->get(route('seances.fiches-candidature', $vide))->assertForbidden();
    $this->actingAs(Doctorant::factory()->create()->user)->get(route('seances.fiches-candidature', $vide))->assertForbidden();
});

it('prints the evaluation sheets of the chosen candidates, from their presentation or blank', function (): void {
    $programme = nouveauCandidat($this->equipe);
    $libre = nouveauCandidat($this->equipe, 'Zafy', 'zafy@exemple.mg');
    $seance = presentation();
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$programme->uuid]])->assertOk();
    Passage::query()->where('doctorant_id', $programme->id)->sole()->intervenants()->attach(MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RABE Hery'])->id, ['role' => 'jury']);

    $this->actingAs($this->admin)->get(route('candidats.fiches-evaluation', ['ids' => [$programme->uuid, $libre->uuid]]))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $sources = FichesCandidature::sources(Doctorant::query()->whereIn('id', [$programme->id, $libre->id])->get());
    $html = FichesCandidature::html($sources);
    expect(substr_count($html, 'Nom du candidat'))->toBe(2)
        ->and($html)->toContain('Pr RABE Hery (Jury)')->toContain(e($libre->nomComplet()));

    $this->actingAs($this->admin)->get(route('candidats.fiches-evaluation', ['ids' => ['inconnu']]))->assertNotFound();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->get(route('candidats.fiches-evaluation', ['ids' => [$libre->uuid]]))->assertForbidden();
});

it('numbers the evaluation sheets as in the programme, in the same order', function (): void {
    $premier = nouveauCandidat($this->equipe, 'Zafy', 'zafy@exemple.mg');
    $inscrit = Doctorant::factory()->create();
    $dernier = nouveauCandidat($this->equipe, 'Abel', 'abel@exemple.mg');
    $libre = nouveauCandidat($this->equipe, 'Aina', 'aina@exemple.mg');
    $seance = presentation();
    $p1 = Passage::factory()->for($seance)->for($premier)->entre($seance->date->format('Y-m-d').' 08:00', $seance->date->format('Y-m-d').' 08:10')->create();
    Passage::factory()->for($seance)->for($inscrit)->entre($seance->date->format('Y-m-d').' 08:10', $seance->date->format('Y-m-d').' 08:20')->create(['cas_special' => true]);
    $p3 = Passage::factory()->for($seance)->for($dernier)->entre($seance->date->format('Y-m-d').' 08:20', $seance->date->format('Y-m-d').' 08:30')->create();
    $membre = MembreEquipe::factory()->create();
    $p3->intervenants()->attach($membre->id, ['role' => 'moderateur']);
    $numeros = function (string $html): array {
        preg_match_all('/<span class="numero">N° (\d+)<\/span>/', $html, $trouves);

        return array_map(intval(...), $trouves[1]);
    };

    $html = FichesCandidature::html(FichesCandidature::sources(Doctorant::query()->whereIn('id', [$premier->id, $dernier->id, $libre->id])->orderBy('prenoms')->get()));
    preg_match_all('/Nom du candidat : <strong>([^<]+)/', $html, $noms);
    expect($numeros($html))->toBe([1, 3])
        ->and($noms[1])->toBe([e($premier->nomComplet()), e($dernier->nomComplet()), e($libre->nomComplet())]);

    $lignes = fn (ProgrammeSeance $programme): array => $programme->lignes()->pluck('numero', 'nom')->all();
    expect($lignes(ProgrammeSeance::complet($seance->fresh())))->toBe([$premier->nomComplet() => 1, $inscrit->nomComplet() => 2, $dernier->nomComplet() => 3])
        ->and($lignes(ProgrammeSeance::individuel($p3->fresh())))->toBe([$dernier->nomComplet() => 3])
        ->and($lignes(ProgrammeSeance::deIntervenant($seance->fresh(), $membre)))->toBe([$dernier->nomComplet() => 3]);

    /* Le programme change : la fiche imprimée ensuite suit */
    $p1->delete();
    expect($numeros(FichesCandidature::html(collect([$p3->fresh()]))))->toBe([2]);
});

it('prints the evaluation sheets of a whole project presentation from its programme, each day with its own', function (): void {
    $pages = fn ($reponse): int => preg_match_all('#/Type\s*/Page[^s]#', $reponse->assertOk()->getContent());
    [$hier, $demain] = [presentation(['date' => '2026-12-16']), presentation(['date' => '2026-12-17'])];
    $candidats = collect(['Zafy', 'Koto', 'Soa'])->map(fn (string $nom) => nouveauCandidat($this->equipe, $nom, strtolower($nom).'@exemple.mg'));
    $premier = Passage::factory()->for($hier)->for($candidats[0])->entre('2026-12-16 15:40', '2026-12-16 15:50')->create();
    $inscrit = Passage::factory()->for($demain)->entre('2026-12-17 07:00', '2026-12-17 07:10')->create(['cas_special' => true]);
    $second = Passage::factory()->for($demain)->for($candidats[1])->entre('2026-12-17 07:10', '2026-12-17 07:20')->create();
    Passage::factory()->for($demain)->for($candidats[2])->entre('2026-12-17 07:20', '2026-12-17 07:30')->create();

    $this->actingAs($this->admin);
    expect($pages($this->get(route('seances.fiches-evaluation', $hier))))->toBe(1)
        ->and($pages($this->get(route('seances.fiches-evaluation', $demain))))->toBe(3)
        ->and($pages($this->get(route('seances.fiches-evaluation', [$demain, 'passages' => [$second->id]]))))->toBe(1);
    $this->getJson(route('seances.show', $demain))->assertOk()
        ->assertJsonPath('data.passages.0.fiche_imprimable', true)->assertJsonPath('data.passages.0.fiche_evaluation', true)
        ->assertJsonPath('data.passages.1.fiche_imprimable', true)->assertJsonPath('data.passages.1.fiche_evaluation', false);

    $fiche = fn (Passage $passage): array => collect(GenerateurFichesEvaluation::fiche($passage->fresh()))->only(['numero_programme', 'horaire', 'candidature'])->all();
    expect($fiche($premier))->toBe(['numero_programme' => 1, 'horaire' => '16/12/2026 à 15:40', 'candidature' => true])
        ->and($fiche($inscrit))->toBe(['numero_programme' => 1, 'horaire' => '17/12/2026 à 07:00', 'candidature' => false])
        ->and($fiche($second))->toBe(['numero_programme' => 2, 'horaire' => '17/12/2026 à 07:10', 'candidature' => true]);

    $demain->update(['statut' => 'annulee']);
    $this->getJson(route('seances.fiches-evaluation', $demain))->assertUnprocessable();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->get(route('seances.fiches-evaluation', $hier))->assertForbidden();
    $this->actingAs(Doctorant::factory()->create()->user)->get(route('seances.fiches-evaluation', $hier))->assertForbidden();
});

it('prints the evaluation sheets of every candidate of the filtered list, not only the page shown', function (): void {
    $autre = EquipeAccueil::factory()->create();
    nouveauCandidat($this->equipe);
    nouveauCandidat($this->equipe, 'Zafy', 'zafy@exemple.mg');
    nouveauCandidat($autre, 'Koto', 'koto@exemple.mg');
    $pages = fn ($reponse): int => preg_match_all('#/Type\s*/Page[^s]#', $reponse->assertOk()->getContent());

    expect($pages($this->actingAs($this->admin)->get(route('candidats.fiches-evaluation', ['tous' => 1, 'equipe' => $this->equipe->id]))))->toBe(2)
        ->and($pages($this->actingAs($this->admin)->get(route('candidats.fiches-evaluation', ['tous' => 1]))))->toBe(3);
    $this->actingAs($this->admin)->get(route('candidats.fiches-evaluation', ['tous' => 1, 'recherche' => 'personne inconnue']))->assertNotFound();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->get(route('candidats.fiches-evaluation', ['tous' => 1]))->assertForbidden();
});

it('admits and informs the chosen candidates at once, and says why the others were left aside', function (): void {
    $admis = nouveauCandidat($this->equipe);
    $ajourne = nouveauCandidat($this->equipe, 'Zafy', 'zafy@exemple.mg');
    $attente = nouveauCandidat($this->equipe, 'Soa', 'soa@exemple.mg');
    $seance = presentation();
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$admis->uuid, $ajourne->uuid, $attente->uuid]])->assertOk();
    foreach ([[$admis, 'admis'], [$ajourne, 'ajourne']] as [$candidat, $decision]) {
        $this->actingAs($this->admin)->putJson(route('passages.decision', Passage::query()->where('doctorant_id', $candidat->id)->sole()), ['decision' => $decision])->assertOk();
    }
    $tous = [$admis->uuid, $ajourne->uuid, $attente->uuid];
    $informeLe = fn (): ?string => $this->actingAs($this->admin)->getJson(route('doctorants.show', $ajourne->uuid))->json('data.candidature.presentations.0.informe_le');
    expect($informeLe())->toBeNull();

    $this->actingAs($this->admin)->postJson(route('candidats.admettre-lot'), ['ids' => $tous])
        ->assertOk()->assertJsonCount(1, 'admis')->assertJsonCount(2, 'refus')->assertJsonPath('message', '1 candidat admis : inscrit en D1, attestation délivrée et notifié.');
    expect($admis->fresh()->estCandidat())->toBeFalse()->and($ajourne->fresh()->estCandidat())->toBeTrue();

    $this->actingAs($this->admin)->postJson(route('candidats.informer-lot'), ['ids' => $tous])
        ->assertOk()->assertJsonPath('informes', 1)->assertJsonPath('message', '1 candidat informé par e-mail.');
    Notification::assertSentTo($ajourne->user, DecisionCandidature::class);
    expect($informeLe())->not->toBeNull();
    $this->actingAs($this->admin)->postJson(route('candidats.informer-lot'), ['ids' => $tous])->assertUnprocessable()->assertJsonPath('message', 'Aucun candidat à informer dans la sélection.');

    $this->actingAs($this->admin)->postJson(route('candidats.admettre-lot'), ['ids' => []])->assertUnprocessable();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->postJson(route('candidats.admettre-lot'), ['ids' => $tous])->assertForbidden();
    $this->actingAs(User::factory()->doctorant()->create())->postJson(route('candidats.informer-lot'), ['ids' => $tous])->assertForbidden();
});

it('e-mails the convocation to a candidate, without the platform button, and to a jury member whose account is inactive', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    $seance = presentation();
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$candidat->uuid]])->assertOk();
    $jury = MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RABE Hery', 'email' => 'rabe.hery@exemple.mg']);
    $compteInactif = User::factory()->membreEad($this->equipe)->inactif()->create(['email' => 'rabe.hery@exemple.mg']);
    Passage::query()->where('doctorant_id', $candidat->id)->sole()->intervenants()->attach($jury->id, ['role' => 'jury']);

    $this->actingAs($this->admin)->postJson(route('seances.convoquer', $seance), ['intervenants' => true])->assertOk()
        ->assertJsonPath('message', 'Convocation envoyée à 1 candidat(s) et 1 modérateur(s) ou membre(s) du jury, chacun avec son programme et le programme complet en PDF.');

    Notification::assertSentTo($candidat->user, ConvocationPassage::class, function (ConvocationPassage $n, array $canaux) use ($candidat): bool {
        $courriel = $n->toMail($candidat->user);

        return in_array('mail', $canaux, true) && $courriel->actionUrl === null && count($courriel->rawAttachments) === 2;
    });
    Notification::assertSentTo($compteInactif, ConvocationIntervenant::class, fn ($n, array $canaux): bool => in_array('mail', $canaux, true));
});

it('still keeps e-mails away from a deactivated student account', function (): void {
    $doctorant = Doctorant::factory()->create();
    $doctorant->user->update(['actif' => false]);

    expect((new ConvocationPassage(Passage::factory()->create(['doctorant_id' => $doctorant->id])))->via($doctorant->user))->toBe(['database']);
});

it('clears a jury decision so it can be entered again, but not once the candidate is admitted', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    $seance = presentation();
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$candidat->uuid]])->assertOk();
    $passage = Passage::query()->where('doctorant_id', $candidat->id)->sole();
    $this->actingAs($this->admin)->putJson(route('passages.decision', $passage), ['decision' => 'ajourne', 'observation' => 'À revoir'])->assertOk();
    $this->actingAs($this->admin)->postJson(route('passages.informer', $passage))->assertOk();

    $this->actingAs($this->admin)->putJson(route('passages.decision', $passage), ['decision' => null, 'observation' => null])->assertOk();
    expect($passage->fresh())->decision->toBeNull()->decision_observation->toBeNull()->decision_notifiee_le->toBeNull()
        ->and($candidat->fresh()->decision_candidature)->toBeNull();
    $this->actingAs($this->admin)->getJson(route('evaluations.candidatures'))->assertJsonPath('data.0.etat', 'decision_a_saisir');

    $this->actingAs($this->admin)->putJson(route('passages.decision', $passage), ['decision' => 'admis'])->assertOk();
    $this->actingAs($this->admin)->postJson(route('candidats.admettre', $candidat->uuid))->assertOk();
    $this->actingAs($this->admin)->putJson(route('passages.decision', $passage), ['decision' => null])->assertUnprocessable();
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->putJson(route('passages.decision', $passage), ['decision' => null])->assertForbidden();
});

it('records the evaluation of the thesis project with the jury decision and writes it on the admission sheet', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    $seance = presentation();
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$candidat->uuid]])->assertOk();
    $passage = Passage::query()->where('doctorant_id', $candidat->id)->sole();
    $passage->intervenants()->attach(MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RASOA Lalao'])->id, ['role' => 'jury']);

    $this->actingAs($this->admin)->putJson(route('passages.decision', $passage), ['decision' => 'admis', 'avis_projet' => 'excellent'])->assertJsonValidationErrors('avis_projet');
    $this->actingAs($this->admin)->putJson(route('passages.decision', $passage), ['decision' => 'admis', 'avis_projet' => 'ajourne'])->assertJsonValidationErrors('avis_projet');
    $this->actingAs($this->admin)->putJson(route('passages.decision', $passage), [
        'decision' => 'admis',
        'avis_projet' => 'valide_sous_reserve',
        'remarques_projet' => 'Projet original, faisabilité à confirmer.',
        'observation' => 'Admis sous réserve de préciser le terrain.',
    ])->assertOk();

    expect($passage->fresh())->avis_projet->toBe(AvisEvaluation::ValideSousReserve)->remarques_projet->toBe('Projet original, faisabilité à confirmer.');
    $this->actingAs($this->admin)->getJson(route('evaluations.candidatures', ['suivi' => 'a_traiter']))
        ->assertJsonPath('data.0.avis_projet', 'valide_sous_reserve')
        ->assertJsonPath('data.0.remarques_projet', 'Projet original, faisabilité à confirmer.');
    $this->actingAs($this->admin)->getJson(route('doctorants.show', $candidat->uuid))
        ->assertJsonPath('data.candidature.presentations.0.avis_projet', 'valide_sous_reserve')
        ->assertJsonPath('data.candidature.presentations.0.remarques_projet', 'Projet original, faisabilité à confirmer.');

    $this->actingAs($this->admin)->postJson(route('candidats.admettre', $candidat->uuid))->assertOk();
    $fiche = Acte::query()->where('doctorant_id', $candidat->id)->whereHas('modele', fn ($q) => $q->where('code', 'fiche-evaluation-candidature'))->sole();
    expect($fiche->donnees['decision_examinateurs'])->toBe('Projet de recherche validé sous réserve, Projet original, faisabilité à confirmer, Admis sous réserve de préciser le terrain')
        ->and(GenerateurPdfActes::html(collect([$fiche])))->toContain('Projet de recherche validé sous réserve, Projet original');
});

it('tells an adjourned candidate the evaluation of the project and the remarks of the jury by e-mail', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    $this->actingAs($this->admin)->postJson(route('seances.passages', presentation()), ['doctorants' => [$candidat->uuid]])->assertOk();
    $passage = Passage::query()->where('doctorant_id', $candidat->id)->sole();
    $this->actingAs($this->admin)->putJson(route('passages.decision', $passage), [
        'decision' => 'ajourne',
        'avis_projet' => 'valide_sous_reserve',
        'remarques_projet' => 'Originalité réelle, faisabilité à démontrer.',
        'observation' => 'Revenir avec un terrain précis.',
    ])->assertOk();

    $html = (string) (new DecisionCandidature($passage->fresh()))->toMail($candidat->fresh()->user)->render();

    expect($html)->toContain('Évaluation du projet de thèse')
        ->toContain('Validé sous réserve')
        ->toContain('Remarques et recommandations')
        ->toContain(e('Originalité réelle, faisabilité à démontrer.'))
        ->toContain('Remarques générales du jury')
        ->toContain('Revenir avec un terrain précis.');
});

it('clears the project evaluation together with the jury decision', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    $this->actingAs($this->admin)->postJson(route('seances.passages', presentation()), ['doctorants' => [$candidat->uuid]])->assertOk();
    $passage = Passage::query()->where('doctorant_id', $candidat->id)->sole();
    $this->actingAs($this->admin)->putJson(route('passages.decision', $passage), ['decision' => 'ajourne', 'avis_projet' => 'non_valide', 'remarques_projet' => 'Hypothèses floues.'])->assertOk();

    $this->actingAs($this->admin)->putJson(route('passages.decision', $passage), ['decision' => null])->assertOk();

    expect($passage->fresh())->avis_projet->toBeNull()->remarques_projet->toBeNull();
});

it('deletes a candidate file with its account, presentations and attachments, but never an admitted student', function (): void {
    Storage::fake(PieceJointe::DISQUE);
    $candidat = nouveauCandidat($this->equipe);
    $seance = presentation();
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$candidat->uuid]])->assertOk();
    Passage::query()->where('doctorant_id', $candidat->id)->sole()->intervenants()->attach(MembreEquipe::factory()->create()->id, ['role' => 'jury']);
    $this->actingAs($this->admin)->post(route('pieces.store', $candidat->uuid), ['fichier' => UploadedFile::fake()->create('diplome.pdf', 20, 'application/pdf'), 'categorie' => 'autre'], ['Accept' => 'application/json'])->assertCreated();
    $chemin = PieceJointe::query()->where('doctorant_id', $candidat->id)->value('chemin');
    Storage::disk(PieceJointe::DISQUE)->assertExists($chemin);

    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->deleteJson(route('candidats.destroy', $candidat->uuid))->assertForbidden();
    $this->actingAs($this->admin)->deleteJson(route('candidats.destroy', $candidat->uuid))
        ->assertOk()->assertJsonPath('message', "Dossier de {$candidat->nomComplet()} supprimé.");

    expect(Doctorant::query()->whereKey($candidat->id)->exists())->toBeFalse()
        ->and(User::query()->whereKey($candidat->user_id)->exists())->toBeFalse()
        ->and(Passage::query()->where('doctorant_id', $candidat->id)->exists())->toBeFalse()
        ->and(PieceJointe::query()->where('doctorant_id', $candidat->id)->exists())->toBeFalse()
        ->and($seance->fresh())->not->toBeNull();
    Storage::disk(PieceJointe::DISQUE)->assertMissing($chemin);

    $doctorant = Doctorant::factory()->create();
    $this->actingAs($this->admin)->deleteJson(route('candidats.destroy', $doctorant->uuid))
        ->assertUnprocessable()->assertJsonPath('message', "{$doctorant->nomComplet()} n'est pas candidat : supprimez son dossier depuis la page Doctorants.");
    expect($doctorant->fresh())->not->toBeNull();
});

it('deletes the chosen candidates at once and keeps the students', function (): void {
    $a = nouveauCandidat($this->equipe);
    $b = nouveauCandidat($this->equipe, 'Zafy', 'zafy@exemple.mg');
    $doctorant = Doctorant::factory()->create();

    $this->actingAs($this->admin)->postJson(route('candidats.supprimer-lot'), ['ids' => [$a->uuid, $b->uuid, $doctorant->uuid]])
        ->assertOk()->assertJsonPath('supprimes', 2)->assertJsonPath('message', '2 dossiers de candidat supprimés.');
    expect(Doctorant::query()->whereKey([$a->id, $b->id])->count())->toBe(0)->and($doctorant->fresh())->not->toBeNull();

    $this->actingAs($this->admin)->postJson(route('candidats.supprimer-lot'), ['ids' => [$doctorant->uuid]])->assertUnprocessable();
    $this->actingAs(User::factory()->doctorant()->create())->postJson(route('candidats.supprimer-lot'), ['ids' => [$doctorant->uuid]])->assertForbidden();
});

/** Candidat programmé à une présentation de projet, avec la décision du jury saisie. */
function candidatDecide(EquipeAccueil $equipe, string $nom, ?string $decision, Seance $seance): Passage
{
    $candidat = nouveauCandidat($equipe, $nom, mb_strtolower($nom).'@exemple.mg');
    test()->actingAs(test()->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$candidat->uuid]])->assertOk();
    $passage = Passage::query()->where('doctorant_id', $candidat->id)->sole();
    if ($decision !== null) {
        test()->actingAs(test()->admin)->putJson(route('passages.decision', $passage), ['decision' => $decision, 'observation' => 'Préciser la méthodologie.'])->assertOk();
    }

    return $passage->refresh();
}

it('resends the decision to an informed candidate whenever the school wants', function (): void {
    $this->travelTo('2026-12-11 09:00');
    $passage = candidatDecide($this->equipe, 'Zafy', 'ajourne', presentation());
    $this->actingAs($this->admin)->postJson(route('passages.informer', $passage))->assertOk();
    $this->actingAs($this->admin)->getJson(route('evaluations.candidatures', ['suivi' => 'envoyees']))
        ->assertJsonPath('data.0.etat', 'informe')->assertJsonPath('data.0.renvoi', 'decision');
    $this->actingAs($this->admin)->getJson(route('doctorants.show', $passage->doctorant->uuid))
        ->assertJsonPath('data.candidature.presentations.0.renvoi', 'decision');
    $this->actingAs(User::factory()->membreEad($this->equipe)->create())->getJson(route('doctorants.show', $passage->doctorant->uuid))
        ->assertJsonPath('data.candidature.presentations.0.renvoi', null);

    $this->travelTo('2026-12-13 10:00');
    $this->actingAs($this->admin)->postJson(route('evaluations.candidatures.renvoyer'), ['passages' => [$passage->id]])
        ->assertOk()
        ->assertJsonPath('renvoyes', 1)
        ->assertJsonPath('message', 'E-mail renvoyé à 1 candidat.');

    Notification::assertSentToTimes($passage->doctorant->user, DecisionCandidature::class, 2);
    expect($passage->fresh()->decision_notifiee_le->toDateString())->toBe('2026-12-13');
});

it('resends the admission e-mail with its letter, and a new access link only when the previous one has expired', function (): void {
    $this->travelTo('2026-12-11 09:00');
    $seance = presentation();
    $passage = candidatDecide($this->equipe, 'Rabe', 'admis', $seance);
    $this->actingAs($this->admin)->postJson(route('candidats.admettre', $passage->doctorant->uuid))->assertOk();
    $doctorant = $passage->doctorant->refresh();
    $this->actingAs($this->admin)->getJson(route('evaluations.candidatures', ['suivi' => 'envoyees']))
        ->assertJsonPath('data.0.etat', 'admis')->assertJsonPath('data.0.renvoi', 'admission');
    $this->actingAs($this->admin)->getJson(route('doctorants.show', $doctorant->uuid))
        ->assertJsonPath('data.candidature.presentations.0.renvoi', 'admission');
    $renvoyer = fn () => $this->actingAs($this->admin)->postJson(route('evaluations.candidatures.renvoyer'), ['passages' => [$passage->id]])->assertOk();

    $this->travelTo('2026-12-13 10:00');
    Notification::fake();
    $renvoyer();
    Notification::assertNotSentTo($doctorant->user, InvitationPlateforme::class);
    Notification::assertSentTo($doctorant->user, AdmissionPrononcee::class, function (AdmissionPrononcee $n) use ($doctorant): bool {
        $courriel = $n->toMail($doctorant->user);

        return $n->acte?->modele->code === 'admission-doctorat'
            && count($courriel->rawAttachments) === 2
            && str_contains($n->toArray($doctorant->user)['message'], '700')
            && str_contains(implode(' ', $courriel->introLines), 'reçu par e-mail le 11 décembre 2026');
    });

    $this->travelTo('2026-12-19 10:00');
    Notification::fake();
    $renvoyer();
    Notification::assertSentTo($doctorant->user, InvitationPlateforme::class);
    Notification::assertSentTo($doctorant->user, AdmissionPrononcee::class, fn (AdmissionPrononcee $n): bool => str_contains(implode(' ', $n->toMail($doctorant->user)->introLines), 'second e-mail'));

    $doctorant->user->forceFill(['derniere_connexion_le' => now()])->save();
    Notification::fake();
    $renvoyer();
    Notification::assertNotSentTo($doctorant->user, InvitationPlateforme::class);
    Notification::assertSentTo($doctorant->user, AdmissionPrononcee::class, fn (AdmissionPrononcee $n): bool => str_contains(implode(' ', $n->toMail($doctorant->user)->introLines), 'Connectez-vous'));
});

it('replaces an out-of-date letter or sheet when resending, and keeps up-to-date ones', function (): void {
    $this->travelTo('2026-12-11 09:00');
    $passage = candidatDecide($this->equipe, 'Rabe', 'admis', presentation());
    $passage->intervenants()->attach(MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RASOA Lalao'])->id, ['role' => 'jury']);
    $this->actingAs($this->admin)->postJson(route('candidats.admettre', $passage->doctorant->uuid))->assertOk();
    $actes = fn () => Acte::query()->where('doctorant_id', $passage->doctorant_id)->orderBy('id')->get();
    $renvoyer = fn () => $this->actingAs($this->admin)->postJson(route('evaluations.candidatures.renvoyer'), ['passages' => [$passage->id]])->assertOk();
    expect($actes())->toHaveCount(2);

    $renvoyer();
    expect($actes())->toHaveCount(2)->and($actes()->whereNotNull('annule_le'))->toHaveCount(0);

    $this->travelTo('2026-12-12 09:00');
    ModeleActe::query()->where('code', 'fiche-evaluation-candidature')->sole()->update(['corps' => '<p>Candidat : <strong>{{nom_complet}}</strong></p><p>Nouvelle présentation</p>']);
    Notification::fake();
    $renvoyer();

    $tous = $actes();
    $fiches = $tous->filter(fn (Acte $a) => str_starts_with($a->titre, 'FICHE'));
    expect($tous)->toHaveCount(3)
        ->and($fiches->first()->annule_le)->not->toBeNull()
        ->and($fiches->last()->annule_le)->toBeNull()
        ->and($fiches->last()->contenu)->toContain('Nouvelle présentation')
        ->and($tous->first()->annule_le)->toBeNull();
});

it('refuses to resend what was never sent, and keeps resending to the school', function (): void {
    $this->travelTo('2026-12-11 09:00');
    $seance = presentation();
    $aEvaluer = candidatDecide($this->equipe, 'Andry', null, $seance);
    $aInformer = candidatDecide($this->equipe, 'Cela', 'ajourne', $seance);
    $aAdmettre = candidatDecide($this->equipe, 'Bako', 'admis', $seance);
    Notification::fake();

    $this->actingAs($this->admin)->postJson(route('evaluations.candidatures.renvoyer'), ['passages' => [$aEvaluer->id, $aInformer->id, $aAdmettre->id]])
        ->assertUnprocessable()
        ->assertJsonPath('renvoyes', 0)
        ->assertJsonPath('refus.*.raison', ['Évaluation à saisir.', 'Admission à prononcer d\'abord.', 'Pas encore informé : utilisez « Informer ».']);
    $this->actingAs($this->admin)->postJson(route('evaluations.candidatures.renvoyer'), ['passages' => []])->assertJsonValidationErrors('passages');
    Notification::assertNothingSent();

    $membre = User::factory()->membreEad($this->equipe)->create();
    $doctorant = Doctorant::factory()->dansEquipe($this->equipe)->create()->user;
    foreach ([$membre, $doctorant] as $utilisateur) {
        $this->actingAs($utilisateur)->postJson(route('evaluations.candidatures.renvoyer'), ['passages' => [$aInformer->id]])->assertForbidden();
    }
    /* Le compte d'un candidat est inactif : aucun accès, même avec une session ouverte. */
    $this->actingAs($aInformer->doctorant->user)->postJson(route('evaluations.candidatures.renvoyer'), ['passages' => [$aInformer->id]])->assertUnauthorized();
});

it('no longer admits or informs from a session: that is done from the candidates', function (): void {
    $seance = presentation();

    /* Plus de route : 404, ou 405 quand l'adresse tombe sur la page de l'interface (GET seulement). */
    foreach (['admettre', 'informer'] as $action) {
        expect($this->actingAs($this->admin)->postJson("/api/seances/{$seance->id}/{$action}")->status())->toBeIn([404, 405]);
    }
});

it('takes the moderators as examiners on the evaluation sheet when the jury is empty', function (): void {
    $this->travelTo('2026-12-11 09:00');
    $passage = candidatDecide($this->equipe, 'Rabe', 'admis', presentation());
    $passage->intervenants()->attach(MembreEquipe::factory()->create(['titre' => 'Professeur Titulaire', 'nom' => 'RANDRIANARIVELO Hery'])->id, ['role' => 'moderateur']);

    $this->actingAs($this->admin)->postJson(route('candidats.admettre', $passage->doctorant->uuid))->assertOk();

    $fiche = Acte::query()->where('doctorant_id', $passage->doctorant_id)->whereHas('modele', fn ($q) => $q->where('code', 'fiche-evaluation-candidature'))->sole();
    expect($fiche->donnees['examinateur_1'])->toBe('Professeur Titulaire RANDRIANARIVELO Hery');
});

it('delivers the missing evaluation sheet when the admission e-mail is resent', function (): void {
    $this->travelTo('2026-12-11 09:00');
    $passage = candidatDecide($this->equipe, 'Rabe', 'admis', presentation());
    $this->actingAs($this->admin)->postJson(route('candidats.admettre', $passage->doctorant->uuid))->assertOk();
    $fiches = fn (): int => Acte::query()->where('doctorant_id', $passage->doctorant_id)->whereHas('modele', fn ($q) => $q->where('code', 'fiche-evaluation-candidature'))->count();
    expect($fiches())->toBe(0);

    $passage->intervenants()->attach(MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RASOA Lalao'])->id, ['role' => 'jury']);
    Notification::fake();
    $this->actingAs($this->admin)->postJson(route('evaluations.candidatures.renvoyer'), ['passages' => [$passage->id]])->assertOk();
    $this->actingAs($this->admin)->postJson(route('evaluations.candidatures.renvoyer'), ['passages' => [$passage->id]])->assertOk();

    expect($fiches())->toBe(1);
    $doctorant = $passage->doctorant->refresh();
    Notification::assertSentTo($doctorant->user, AdmissionPrononcee::class, fn (AdmissionPrononcee $n): bool => collect($n->toMail($doctorant->user)->rawAttachments)->every(fn (array $p): bool => ! str_contains($p['name'], 'fiche')));
});

/** Un doctorant D2 ajouté à une présentation de projet de thèse, après un candidat. */
function casSpecial(Seance $seance, ?Doctorant $candidat = null): Passage
{
    $doctorant = Doctorant::factory()->dansEquipe(test()->equipe)->create(['nom' => 'Zafy', 'prenoms' => 'Hery', 'sujet_these' => 'Forêts sèches']);
    Inscription::factory()->for($doctorant)->for(test()->annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create();
    test()->actingAs(test()->admin)->postJson(route('seances.passages', $seance), ['doctorants' => array_filter([$candidat?->uuid, $doctorant->uuid])])->assertOk()->assertJsonPath('refuses', []);

    return Passage::query()->where('doctorant_id', $doctorant->id)->sole();
}

it('also takes a registered student in a project presentation, marked as a special case with their level', function (): void {
    $seance = presentation();
    $candidat = nouveauCandidat($this->equipe);
    $suspendu = Doctorant::factory()->create(['statut' => 'suspendu']);
    $passage = casSpecial($seance, $candidat);

    expect($passage->cas_special)->toBeTrue()
        ->and(Passage::query()->where('doctorant_id', $candidat->id)->sole()->cas_special)->toBeFalse();
    $this->getJson(route('seances.show', $seance))->assertOk()
        ->assertJsonPath('data.passages.0.cas_special', false)->assertJsonPath('data.passages.0.doctorant.niveau', 'Candidat')->assertJsonPath('data.passages.0.fiche_evaluation', false)
        ->assertJsonPath('data.passages.1.cas_special', true)->assertJsonPath('data.passages.1.doctorant.niveau', 'D2')->assertJsonPath('data.passages.1.fiche_evaluation', true);

    $this->getJson(route('seances.candidats', $seance))->assertJsonPath('data.*.id', [$candidat->uuid]);
    $this->getJson(route('seances.candidats', [$seance, 'cas_special' => 1]))->assertJsonPath('data.*.id', [$passage->doctorant->uuid]);
    $this->getJson(route('seances.candidats', [$seance, 'cas_special' => 1, 'niveau' => 'D3']))->assertJsonCount(0, 'data');
    $this->postJson(route('seances.passages', $seance), ['doctorants' => [$suspendu->uuid]])->assertJsonPath('ajoutes', 0)->assertJsonPath('refuses.0.raison', 'Dossier suspendu.');
});

it('prints the special case on the programme like anyone else, without any mention next to the name', function (): void {
    $seance = presentation();
    casSpecial($seance, nouveauCandidat($this->equipe));
    $programme = ProgrammeSeance::complet($seance->fresh());

    expect($programme->informations()['Passages'])->toStartWith('1 candidat et 1 doctorant, ')
        ->and($programme->html())->toContain('ZAFY Hery')->toContain('>Nom</th>')->not->toContain('cas spécial')->not->toContain('Doctorant D2')
        ->and(feuilleExcel(file_get_contents($programme->excel())))->toContain('ZAFY Hery')->not->toContain('cas spécial')->not->toContain('Doctorant D2');
});

it('convenes the special case to present their work, not a thesis project', function (): void {
    $passage = casSpecial(presentation());
    $courriel = (new ConvocationPassage($passage))->toMail($passage->doctorant->user);

    expect((string) $courriel->render())->toContain('pour présenter vos travaux')->toContain('Matricule')->not->toContain('N° de candidature')->not->toContain('projet de thèse. Voici')
        ->and($courriel->rawAttachments)->toHaveCount(2);
});

it('evaluates the special case with a student report, and keeps them out of the applications', function (): void {
    $this->travelTo('2026-12-10 18:00');
    $seance = presentation();
    $candidat = nouveauCandidat($this->equipe);
    $passage = casSpecial($seance, $candidat);

    $this->putJson(route('passages.decision', $passage), ['decision' => 'admis'])->assertUnprocessable();
    $this->getJson(route('passages.proces-verbal', $passage))->assertOk()->assertJsonPath('saisie_ouverte', true)->assertJsonPath('proposition.niveau', 'D2');
    $this->getJson(route('passages.proces-verbal', Passage::query()->where('doctorant_id', $candidat->id)->sole()))->assertJsonPath('saisie_ouverte', false);
    $this->getJson(route('evaluations.candidatures', ['suivi' => 'a_evaluer']))->assertOk()->assertJsonCount(1, 'data');
    $this->get(route('seances.fiches-evaluation', $seance))->assertOk();
    expect(GenerateurFichesEvaluation::fiche($passage)['candidature'])->toBeFalse()
        ->and(GenerateurFichesEvaluation::fiche($passage)['niveau'])->toContain('D2');
});

it('never takes an admitted candidate for a special case, even when the type of the session changes', function (): void {
    $seance = presentation();
    $candidat = nouveauCandidat($this->equipe);
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$candidat->uuid]])->assertOk();
    $passage = Passage::query()->sole();
    $this->putJson(route('passages.decision', $passage), ['decision' => 'admis'])->assertOk();
    $candidat->update(['statut' => 'actif', 'admis_le' => now()]);
    $valeurs = ['titre' => 'Séance', 'date' => '2026-12-10', 'heure_debut' => '08:00', 'duree_passage' => 30];

    $this->getJson(route('seances.show', $seance))->assertJsonPath('data.passages.0.cas_special', false);
    $this->putJson(route('seances.update', $seance), [...$valeurs, 'type' => 'etat_avancement'])->assertOk();
    $this->putJson(route('seances.update', $seance), [...$valeurs, 'type' => 'presentation_projet'])->assertOk()->assertJsonPath('data.passages.0.cas_special', false);

    $autre = presentation(['type' => 'etat_avancement', 'date' => '2026-12-11']);
    $special = casSpecial($autre);
    expect($special->cas_special)->toBeFalse();
    $this->putJson(route('seances.update', $autre), [...$valeurs, 'date' => '2026-12-11', 'type' => 'presentation_projet'])->assertOk()->assertJsonPath('data.passages.0.cas_special', true);
});

it('saves the evaluation of a candidate field by field, the project opinion before the decision', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    $this->actingAs($this->admin)->postJson(route('seances.passages', presentation()), ['doctorants' => [$candidat->uuid]])->assertOk();
    $passage = Passage::query()->where('doctorant_id', $candidat->id)->sole();

    $this->actingAs($this->admin)->patchJson(route('passages.decision.champs', $passage), ['avis_projet' => 'valide_sous_reserve'])->assertOk()->assertJsonPath('decision', null);
    $this->actingAs($this->admin)->patchJson(route('passages.decision.champs', $passage), ['remarques_projet' => 'Revoir la méthodologie.', 'observation' => '  '])->assertOk();
    expect($passage->fresh())->avis_projet->value->toBe('valide_sous_reserve')->remarques_projet->toBe('Revoir la méthodologie.')->decision->toBeNull()->decision_observation->toBeNull();

    $this->actingAs($this->admin)->patchJson(route('passages.decision.champs', $passage), ['decision' => 'ajourne'])->assertOk()->assertJsonPath('decision', 'ajourne');
    expect($passage->fresh())->avis_projet->value->toBe('valide_sous_reserve')->decision->value->toBe('ajourne')
        ->and($candidat->fresh()->decision_candidature->value)->toBe('ajourne');
});

it('keeps the mode of the hearing chosen in the evaluation of a candidate, proposed from the place of the session', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    $seance = presentation();
    $seance->update(['lieu' => 'En ligne (Google Meet)']);
    $this->actingAs($this->admin)->postJson(route('seances.passages', $seance), ['doctorants' => [$candidat->uuid]])->assertOk();
    $passage = Passage::query()->where('doctorant_id', $candidat->id)->sole();
    $passage->intervenants()->attach(MembreEquipe::factory()->create()->id, ['role' => 'moderateur']);

    expect($passage->fresh()->modaliteAudition())->toBe(ModaliteAudition::Visioconference)
        ->and(FichesResultat::html(collect([$passage->fresh()])))->toContain('VISIOCONFÉRENCE');

    $this->actingAs($this->admin)->patchJson(route('passages.decision.champs', $passage), ['modalite_audition' => 'a_distance'])->assertJsonValidationErrors('modalite_audition');
    $this->patchJson(route('passages.decision.champs', $passage), ['modalite_audition' => 'presentiel'])->assertOk();

    expect($passage->fresh())->modalite_audition->toBe(ModaliteAudition::Presentiel)->avis_projet->toBeNull()
        ->and(FichesResultat::html(collect([$passage->fresh()])))->toContain('PRESENTIEL')->not->toContain('VISIOCONFÉRENCE')
        ->and(AdmettreCandidat::champsFiche($passage->fresh())['modalite_audition'])->toBe('PRESENTIEL');
    $this->getJson(route('evaluations.candidatures'))->assertOk()->assertJsonPath('data.0.modalite_audition', 'presentiel');
});

it('puts a modified evaluation of a candidate back to be announced, but not an unchanged one', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    $this->actingAs($this->admin)->postJson(route('seances.passages', presentation()), ['doctorants' => [$candidat->uuid]])->assertOk();
    $passage = Passage::query()->where('doctorant_id', $candidat->id)->sole();
    $passage->update(['decision' => 'ajourne', 'decision_notifiee_le' => now()]);

    $this->actingAs($this->admin)->patchJson(route('passages.decision.champs', $passage), ['decision' => 'ajourne'])->assertOk();
    expect($passage->fresh()->decision_notifiee_le)->not->toBeNull();
    $this->actingAs($this->admin)->patchJson(route('passages.decision.champs', $passage), ['observation' => 'Corriger le titre.'])->assertOk();
    expect($passage->fresh()->decision_notifiee_le)->toBeNull();
});

it('refuses the field by field evaluation of a candidate to the wrong role, for an admitted one, or with a wrong value', function (): void {
    $candidat = nouveauCandidat($this->equipe);
    $this->actingAs($this->admin)->postJson(route('seances.passages', presentation()), ['doctorants' => [$candidat->uuid]])->assertOk();
    $passage = Passage::query()->where('doctorant_id', $candidat->id)->sole();

    $this->actingAs(User::factory()->membreEad()->create())->patchJson(route('passages.decision.champs', $passage), ['decision' => 'admis'])->assertForbidden();
    $this->actingAs(User::factory()->doctorant()->create())->patchJson(route('passages.decision.champs', $passage), ['decision' => 'admis'])->assertForbidden();
    $this->actingAs($this->admin)->patchJson(route('passages.decision.champs', $passage), ['decision' => 'reçu', 'remarques_projet' => str_repeat('a', 2001)])
        ->assertJsonValidationErrors(['decision', 'remarques_projet']);
    expect($passage->fresh()->decision)->toBeNull();

    $candidat->update(['statut' => 'actif']);
    $this->actingAs($this->admin)->patchJson(route('passages.decision.champs', $passage), ['decision' => 'admis'])->assertUnprocessable();
});
