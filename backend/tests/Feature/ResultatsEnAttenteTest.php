<?php

use App\Actions\AdmettreNiveauSuperieur;
use App\Actions\EnregistrerPaiement;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutInscription;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\FraisDoctorant;
use App\Models\Inscription;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\RappelPaiement;
use App\Support\JetonApiPublique;
use App\Support\ListeDoctorants;
use App\Support\ResultatsEnAttente;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Un doctorant en D1 l'année passée, évalué le 10/12/2026 et admis : son inscription en D2 (année en cours) et ses droits
 * sont créés, mais son résultat n'est pas encore notifié.
 */
beforeEach(function (): void {
    $this->travelTo('2026-12-16 10:00');
    Storage::fake(ProcesVerbal::DISQUE);
    tarifsInscription();
    $this->passee = AnneeUniversitaire::factory()->rentree(2025)->create();
    $this->annee = anneeCourante();
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
    $this->doctorant = Doctorant::factory()->dansEquipe($this->equipe)->create(['sujet_these' => 'Résistance du riz', 'visible_annuaire' => true]);
    Inscription::factory()->for($this->doctorant)->for($this->passee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();
    $this->seance = Seance::factory()->create(['date' => '2026-12-10', 'annee_universitaire_id' => $this->passee->id, 'statut' => 'publiee']);
    $passage = Passage::factory()->for($this->seance)->for($this->doctorant)->entre('2026-12-10 08:00', '2026-12-10 08:30')->create();
    $this->pv = ProcesVerbal::factory()->pour($passage)->create(['niveau' => 'D1', 'est_derogation' => false, 'admis' => true, 'evalue_le' => '2026-12-10', 'remarques_generales' => 'Très bon travail.']);
    app(AdmettreNiveauSuperieur::class)($this->pv->fresh(), $this->admin);
    $this->suivante = Inscription::query()->where('doctorant_id', $this->doctorant->id)->where('niveau', 'D2')->sole();
});

it('keeps the new level and its fees out of the student home until the result is sent', function (): void {
    $this->actingAs($this->doctorant->user)->getJson(route('mon-espace'))->assertOk()
        ->assertJsonPath('data.doctorant.niveau', 'D1')
        ->assertJsonPath('data.doctorant.annee', $this->passee->libelle)
        ->assertJsonPath('data.paiements.reste', 0)
        ->assertJsonPath('data.evaluation_en_attente.date', '2026-12-10')
        ->assertJsonPath('data.evaluation_en_attente.intitule', $this->seance->intitule());
});

it('shows everything once the school has notified the result', function (): void {
    Notification::fake();
    $this->actingAs($this->admin)->postJson(route('evaluations.notifier'), ['ids' => [$this->pv->id], 'directeur_en_copie' => false])->assertOk();

    $this->actingAs($this->doctorant->user)->getJson(route('mon-espace'))->assertOk()
        ->assertJsonPath('data.doctorant.niveau', 'D2')
        ->assertJsonPath('data.paiements.reste', 1_200_000)
        ->assertJsonPath('data.evaluation_en_attente', null);
    $this->getJson(route('doctorants.proces-verbaux', $this->doctorant))->assertOk()
        ->assertJsonPath('data.0.en_attente', false)
        ->assertJsonPath('data.0.admis', true);
    $this->get(route('proces-verbaux.pdf', $this->pv))->assertOk();
});

it('gives the student a pending report without any clue of the result', function (): void {
    $this->actingAs($this->doctorant->user);

    $pv = $this->getJson(route('doctorants.proces-verbaux', $this->doctorant))->assertOk()->json('data.0');
    expect($pv)->toHaveKeys(['id', 'evalue_le', 'en_attente'])
        ->en_attente->toBeTrue()
        ->rappels->toBe([])
        ->not->toHaveKeys(['admis', 'avis_comite', 'avis_rapport', 'remarques_generales', 'fiche_signee', 'libelles']);

    expect($this->getJson(route('seances.show', $this->seance))->assertOk()->json('data.passages.0.proces_verbal'))->toBe(['en_attente' => true]);
    $this->get(route('proces-verbaux.pdf', $this->pv))->assertForbidden();
});

it('hides the new registration from the file, the payments and the grouped call', function (): void {
    $this->actingAs($this->doctorant->user);
    $dossier = $this->getJson(route('doctorants.show', $this->doctorant))->assertOk();
    expect(collect($dossier->json('data.inscriptions'))->pluck('niveau')->all())->toBe(['D1'])
        ->and($dossier->json('data.inscription_courante'))->toBeNull();

    /* Les tarifs de l'École sont alors ceux de tous les niveaux, comme pour tout doctorant pas encore réinscrit */
    $this->getJson(route('doctorants.finances', $this->doctorant))->assertOk()
        ->assertJsonPath('data.situation.reste', 0)->assertJsonCount(0, 'data.frais');

    expect($this->getJson('/api/lot?'.http_build_query(['u' => ['/api/mon-espace']]))->assertOk()->getContent())
        ->toContain('"niveau":"D1"')->not->toContain('1200000');
});

it('still shows everything to the school and to the team members', function (): void {
    $membre = User::factory()->membreEad()->create();
    $membre->equipesAccueil()->attach($this->equipe);

    foreach ([$this->admin, $membre] as $utilisateur) {
        $this->actingAs($utilisateur)->getJson(route('doctorants.show', $this->doctorant))->assertOk()->assertJsonPath('data.inscription_courante.niveau', 'D2');
        $this->getJson(route('doctorants.proces-verbaux', $this->doctorant))->assertOk()->assertJsonPath('data.0.admis', true)->assertJsonPath('data.0.en_attente', false);
    }
});

it('counts the student at his previous level until the result is sent, then moves him up', function (): void {
    Notification::fake();
    $nouveau = Doctorant::factory()->dansEquipe($this->equipe)->create();
    Inscription::factory()->for($nouveau)->for($this->annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create();

    $this->actingAs($this->admin)->getJson(route('doctorants.compteurs'))->assertOk()
        ->assertJsonPath('niveaux.D1', 1)->assertJsonPath('niveaux.D2', 1)
        ->assertJsonPath('parcours.D1', ['nouveaux' => 0, 'anciens' => 1, 'en_cours' => 1, 'non_evalues' => 0, 'a_reinscrire' => 0])
        ->assertJsonPath('parcours.D2', ['nouveaux' => 1, 'anciens' => 0, 'en_cours' => 0, 'non_evalues' => 0, 'a_reinscrire' => 0])
        ->assertJsonPath('inscrits', 1);
    $this->getJson(route('doctorants.index', ['niveau' => 'D1', 'parcours' => 'ancien']))->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.resultat_en_cours', true)
        ->assertJsonPath('data.0.inscription_courante.niveau', 'D2')
        ->assertJsonPath('data.0.derniere_inscription.niveau', 'D1');
    $this->getJson(route('doctorants.index', ['niveau' => 'D1', 'parcours' => 'nouveau']))->assertJsonCount(0, 'data');
    $this->getJson(route('doctorants.index', ['niveau' => 'D2']))->assertJsonCount(1, 'data')->assertJsonPath('data.0.resultat_en_cours', false);
    $this->getJson(route('tableau-de-bord'))->assertJsonPath('data.par_niveau.D1', 1)->assertJsonPath('data.par_niveau.D2', 1)->assertJsonPath('data.inscrits', 1);
    expect($this->doctorant->fresh()->niveauConnu())->toBe('D1');

    $this->postJson(route('evaluations.notifier'), ['ids' => [$this->pv->id], 'directeur_en_copie' => false])->assertOk();

    $this->getJson(route('doctorants.compteurs'))
        ->assertJsonPath('niveaux.D1', 0)->assertJsonPath('niveaux.D2', 2)
        ->assertJsonPath('parcours.D2', ['nouveaux' => 2, 'anciens' => 0, 'en_cours' => 0, 'non_evalues' => 0, 'a_reinscrire' => 0])
        ->assertJsonPath('inscrits', 2);
    $this->getJson(route('doctorants.index', ['niveau' => 'D2', 'parcours' => 'nouveau']))->assertJsonCount(2, 'data')->assertJsonPath('data.0.resultat_en_cours', false);
    expect($this->doctorant->fresh()->niveauConnu())->toBe('D2');
});

it('evaluates and prints the student at the level he was evaluated for while the result is pending', function (): void {
    $passage = Passage::factory()->for(Seance::factory()->create(['date' => '2026-12-18', 'annee_universitaire_id' => $this->annee->id]))->for($this->doctorant)->entre('2026-12-18 08:00', '2026-12-18 08:30')->create();

    expect(ProcesVerbal::inscriptionPour($passage)?->niveau)->toBe(NiveauDoctorat::D1)
        ->and(Doctorant::query()->niveauCourant('D1')->whereKey($this->doctorant->id)->exists())->toBeTrue()
        ->and(Doctorant::query()->niveauCourant('D2')->whereKey($this->doctorant->id)->exists())->toBeFalse();
});

it('marks every student evaluated without a sent result as « Résultats en cours », admitted or not', function (): void {
    Notification::fake();
    $refuse = Doctorant::factory()->dansEquipe($this->equipe)->create();
    Inscription::factory()->for($refuse)->for($this->passee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();
    $passage = Passage::factory()->for($this->seance)->for($refuse)->entre('2026-12-10 09:00', '2026-12-10 09:30')->create();
    ProcesVerbal::factory()->pour($passage)->create(['niveau' => 'D1', 'est_derogation' => false, 'admis' => false, 'evalue_le' => '2026-12-10']);

    foreach ([$this->doctorant, $refuse] as $evalue) {
        $this->actingAs($evalue->user)->getJson(route('mon-espace'))->assertJsonPath('data.doctorant.resultat_en_cours', true)->assertJsonPath('data.doctorant.niveau', 'D1');
        $this->getJson(route('doctorants.show', $evalue))->assertJsonPath('data.resultat_en_cours', true)->assertJsonPath('data.derniere_inscription.niveau', 'D1');
    }
    $this->actingAs($this->admin)->getJson(route('doctorants.index', ['niveau' => 'D1']))->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.resultat_en_cours', true)->assertJsonPath('data.1.resultat_en_cours', true);

    $this->postJson(route('evaluations.notifier'), ['ids' => [$this->pv->id], 'directeur_en_copie' => false])->assertOk();
    $this->actingAs($this->doctorant->user)->getJson(route('mon-espace'))->assertJsonPath('data.doctorant.resultat_en_cours', false)->assertJsonPath('data.doctorant.niveau', 'D2');
    $this->actingAs($refuse->user)->getJson(route('mon-espace'))->assertJsonPath('data.doctorant.resultat_en_cours', true);
});

it('keeps new and former students of a level apart in the list of their level', function (): void {
    $nouveau = Doctorant::factory()->dansEquipe($this->equipe)->create(['nom' => 'NOUVEAU', 'visible_annuaire' => true]);
    Inscription::factory()->for($nouveau)->for($this->annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();
    $ancien = Doctorant::factory()->dansEquipe($this->equipe)->create(['nom' => 'ANCIEN', 'visible_annuaire' => true]);
    Inscription::factory()->for($ancien)->for($this->passee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();

    $this->actingAs($nouveau->user)->getJson(route('documents-niveau.index'))
        ->assertJsonPath('data.liste.nombre', 1)->assertJsonPath('data.liste.titre', "Liste des doctorants en première année ({$this->annee->libelle})");
    $this->actingAs($ancien->user)->getJson(route('documents-niveau.index'))
        ->assertJsonPath('data.liste.nombre', 2)->assertJsonPath('data.liste.titre', 'Liste des doctorants en première année, anciens');
    $this->actingAs($this->doctorant->user)->get(route('documents-niveau.liste'))->assertOk();

    $this->actingAs($this->admin)->get(route('listes.telecharger', ['format' => 'pdf', 'niveau' => 'D1', 'parcours' => 'ancien']))->assertOk();
    expect(ListeDoctorants::titreNiveau('D2', 'ancien'))->toBe('Liste des doctorants en deuxième année, anciens')
        ->and(ListeDoctorants::titreNiveau('D2', 'en_cours'))->toBe('Liste des doctorants en deuxième année, résultats en cours');
});

it('splits former students by their evaluation of the year: pending result, not evaluated, result sent', function (): void {
    $ancien = function (string $nom, ?array $pv): Doctorant {
        $doctorant = Doctorant::factory()->dansEquipe($this->equipe)->create(['nom' => $nom]);
        Inscription::factory()->for($doctorant)->for($this->passee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();
        if ($pv !== null) {
            $passage = Passage::factory()->for($this->seance)->for($doctorant)->create();
            ProcesVerbal::factory()->pour($passage)->create(['niveau' => 'D1', 'est_derogation' => false, 'admis' => false, 'evalue_le' => '2026-12-10', ...$pv]);
        }

        return $doctorant;
    };
    $ancien('JAMAIS', null);
    $ancien('AVANT', ['evalue_le' => '2026-03-10', 'resultat_notifie_le' => '2026-03-12 08:00']);
    $ancien('AJOURNE', ['ajourne' => true, 'resultat_notifie_le' => '2026-12-12 08:00']);

    $this->actingAs($this->admin)->getJson(route('doctorants.compteurs'))->assertOk()
        ->assertJsonPath('parcours.D1', ['nouveaux' => 0, 'anciens' => 4, 'en_cours' => 1, 'non_evalues' => 2, 'a_reinscrire' => 1]);
    $noms = fn (string $parcours): array => $this->getJson(route('doctorants.index', ['niveau' => 'D1', 'parcours' => $parcours]))->assertOk()->json('data.*.nom');
    expect($noms('en_cours'))->toBe([$this->doctorant->nom])->and($noms('non_evalue'))->toBe(['AVANT', 'JAMAIS'])->and($noms('a_reinscrire'))->toBe(['AJOURNE']);
    $this->getJson(route('doctorants.index', ['niveau' => 'D1', 'parcours' => 'non_evalue']))->assertJsonPath('data.0.evalue_cette_annee', false);
    $this->getJson(route('doctorants.index', ['niveau' => 'D1', 'parcours' => 'a_reinscrire']))->assertJsonPath('data.0.evalue_cette_annee', true);
    $this->get(route('listes.telecharger', ['format' => 'pdf', 'niveau' => 'D1', 'parcours' => 'non_evalue']))->assertOk();
});

it('puts a result corrected after its sending back on hold', function (): void {
    $this->pv->update(['resultat_notifie_le' => now()]);
    $this->pv->refresh()->update(['admis' => false]);

    expect($this->pv->fresh()->resultatAnnonce())->toBeFalse();
    $this->actingAs($this->doctorant->user)->getJson(route('doctorants.proces-verbaux', $this->doctorant))->assertOk()
        ->assertJsonPath('data.0.en_attente', true)->assertJsonMissingPath('data.0.admis');
    $this->get(route('proces-verbaux.pdf', $this->pv))->assertForbidden();
});

it('shows a registration the school has validated or the student has started to pay', function (string $cas): void {
    if ($cas === 'validée') {
        $this->suivante->update(['statut' => StatutInscription::Validee]);
    } else {
        FraisDoctorant::query()->where('inscription_id', $this->suivante->id)->firstOrFail()->update(['montant_paye' => 100_000]);
    }

    $this->actingAs($this->doctorant->user)->getJson(route('mon-espace'))->assertOk()->assertJsonPath('data.doctorant.niveau', 'D2');
})->with(['validée', 'payée en partie']);

it('tells the public site the previous level only', function (): void {
    $jeton = JetonApiPublique::generer();
    $this->withToken($jeton)->getJson(route('public.doctorants.index'))->assertOk()->assertJsonPath('data.0.niveau', 'D1');
    $this->withToken($jeton)->getJson(route('public.doctorants.index', ['niveau' => 'D2']))->assertOk()->assertJsonCount(0, 'data');
    $this->withToken($jeton)->getJson(route('public.equipes.index'))->assertOk()->assertJsonPath('data.0.effectifs.D2', 0);

    $this->pv->update(['resultat_notifie_le' => now()]);
    $this->withToken($jeton)->getJson(route('public.doctorants.index'))->assertOk()->assertJsonPath('data.0.niveau', 'D2');
});

it('never reminds the student of fees that would reveal the result', function (): void {
    FraisDoctorant::query()->where('inscription_id', $this->suivante->id)->update(['echeance' => '2026-12-01']);

    $this->artisan('paiements:rappels')->assertSuccessful();
    $this->actingAs($this->admin)->postJson(route('paiements.rappels'), ['doctorants' => [$this->doctorant->uuid]]);
    expect($this->doctorant->user->notifications()->where('type', RappelPaiement::class)->count())->toBe(0);

    $this->pv->update(['resultat_notifie_le' => now()]);
    $this->artisan('paiements:rappels')->assertSuccessful();
    expect($this->doctorant->user->notifications()->where('type', RappelPaiement::class)->count())->toBe(1);
});

it('leaves the hidden fees out of the remaining amount printed on a receipt', function (): void {
    $ancien = FraisDoctorant::factory()->for($this->doctorant)->create(['montant' => 300_000, 'inscription_id' => null]);

    $paiement = app(EnregistrerPaiement::class)($this->doctorant, ['montant' => 100_000, 'date_paiement' => '2026-12-16', 'mode' => 'especes', 'repartition' => [['frais_id' => $ancien->id, 'montant' => 100_000]]], $this->admin);

    expect($paiement->fresh()->reste_apres)->toBe(200_000);
});

it('restores the previous state after a hidden reading, even when it fails', function (): void {
    expect(fn () => ResultatsEnAttente::masquer(fn () => throw new RuntimeException('panne')))->toThrow(RuntimeException::class)
        ->and(ResultatsEnAttente::masques())->toBeFalse()
        ->and(ResultatsEnAttente::masquer(fn () => ResultatsEnAttente::masquer(fn () => ResultatsEnAttente::masques(), false)))->toBeFalse();
});

it('attaches the registrations already created before this rule to their report', function (): void {
    $this->suivante->update(['proces_verbal_id' => null]);
    $migration = require glob(database_path('migrations/*_ajouter_proces_verbal_aux_inscriptions.php'))[0];
    $migration->down();
    $migration->up();

    expect($this->suivante->fresh()->proces_verbal_id)->toBe($this->pv->id)
        ->and(Inscription::query()->whereNotNull('proces_verbal_id')->count())->toBe(1);
});
