<?php

use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\DocumentEcole;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\ProcesVerbal;
use App\Models\Reglage;
use App\Models\User;
use App\Support\FicheInscription;
use App\Support\FichierWord;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->travelTo('2026-12-18 09:00');
    $this->annee = anneeCourante();
    $this->admin = superAdmin();
    tarifsInscription(['D1' => 1_000_000, 'D2' => 900_000, 'D3' => 800_000, 'derogation' => 700_000]);
});

function inscritPourFiche(NiveauDoctorat $niveau, array $valeurs = [], array $inscription = []): Doctorant
{
    $doctorant = Doctorant::factory()->create($valeurs);
    Inscription::factory()->for($doctorant)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau($niveau)->create($inscription);

    return $doctorant;
}

function ficheHtml(Doctorant $doctorant): string
{
    return html_entity_decode(FicheInscription::html(collect([FicheInscription::de($doctorant->fresh())])), ENT_QUOTES);
}

function pagesDe(string $pdf): int
{
    return preg_match_all('#/Type\s*/Page\b#', $pdf);
}

it('fills the form with the file of the student and leaves the unknown to write by hand', function (): void {
    MembreEquipe::factory()->create(['nom' => 'RASOANANDRASANA Emilienne', 'titre' => 'Professeur Titulaire', 'email' => 'emilienne@exemple.mg']);
    $doctorant = inscritPourFiche(NiveauDoctorat::D2, [
        'nom' => 'Rakoto', 'prenoms' => 'Jean', 'matricule' => 'EDGVM-25-0007', 'adresse' => 'Lot 12 Mahabibo', 'diplome' => 'Master en biologie', 'universite_diplome' => null,
        'sujet_these' => 'Étude des plantes', 'directeur_these' => 'Professeur Tit RASOANANDRASANA Emilienne', 'co_directeur' => 'Docteur RABE Paul',
    ]);

    expect(ficheHtml($doctorant))
        ->toContain("FICHE D'INSCRIPTION EN DOCTORAT", 'Deuxième année (D2)', 'Année universitaire 2026-2027', 'RAKOTO Jean', 'EDGVM-25-0007', 'Lot 12 Mahabibo', 'Master en biologie', 'ÉTUDE DES PLANTES')
        ->toContain('RASOANANDRASANA Emilienne', 'Professeur Titulaire', 'emilienne@exemple.mg', 'RABE Paul')
        ->toContain('Droit de réinscription', '900 000 Ar', 'Formulaire de rapport du comité de suivi de thèse')
        ->not->toContain('1 400 000 Ar', 'Résumé du projet de recherche', 'Docteur');
    expect(FicheInscription::de($doctorant->fresh())->manques())->toContain("Établissement d'obtention")->not->toContain('Adresse', "Diplôme d'accès");
});

it('gives a new student a blank form, with their papers and their own dues', function (): void {
    $nouveau = inscritPourFiche(NiveauDoctorat::D1, ['nom' => 'Rakoto', 'matricule' => 'EDGVM-26-0009', 'nationalite' => 'Comorien', 'sujet_these' => 'Étude des plantes', 'directeur_these' => 'Docteur RABE Paul', 'est_boursier' => true]);
    $inconnu = inscritPourFiche(NiveauDoctorat::D1, ['nationalite' => null]);
    $fiche = FicheInscription::de($nouveau->fresh());

    expect(ficheHtml($nouveau))
        ->toContain('Première année (D1)', 'Résumé de la proposition de protocole de recherche', 'légalisée depuis moins de 3 mois', '1 400 000 Ar', 'doctorant étranger')
        ->not->toContain('1 000 000 Ar', 'RAKOTO', 'EDGVM-26-0009', 'ÉTUDE DES PLANTES', 'RABE Paul', $nouveau->user->email, "Rapport d'état d'avancement", 'Demande de dérogation', '>X</span>')
        ->and(ficheHtml($inconnu))->toContain('1 000 000 Ar')->not->toContain('1 400 000 Ar')
        ->and($fiche->manques())->toBe([])->and($fiche->nomFichier('docx'))->toBe('fiche-inscription-d1-vierge.docx')
        ->and($fiche->adresseVerification())->toBe(FicheInscription::vierge('D1')->adresseVerification());
});

it('hides a placeholder address', function (): void {
    $doctorant = inscritPourFiche(NiveauDoctorat::D2);
    $doctorant->user->update(['email' => 'nom@adresse-a-completer.invalid']);

    expect(ficheHtml($doctorant))->not->toContain('.invalid')->and(FicheInscription::de($doctorant->fresh())->manques())->toContain('E-mail');
});

it('asks for the corrected progress report from D2, and for the request of a dérogation only', function (NiveauDoctorat $niveau, bool $derogation): void {
    $doctorant = inscritPourFiche($niveau, [], ['est_derogation' => $derogation, 'motif_derogation' => $derogation ? 'Retard' : null]);
    $demande = "Demande de dérogation adressée à Madame la Directrice de l'EDGVM, validée et signée par le directeur de thèse";
    $pieces = $this->actingAs($doctorant->user)->getJson(route('documents-niveau.index'))->assertJsonPath('data.fiche.vierge', false)->json('data.fiche.pieces');

    expect($pieces)->toContain("Rapport d'état d'avancement corrigé après les remarques du comité scientifique (10 pages au plus)")->not->toContain('Résumé de la proposition de protocole de recherche')
        ->and(in_array($demande, $pieces, true))->toBe($derogation)
        ->and(str_contains(ficheHtml($doctorant), $demande))->toBe($derogation);
})->with(['D2' => [NiveauDoctorat::D2, false], 'D3' => [NiveauDoctorat::D3, false], 'dérogation' => [NiveauDoctorat::D3, true]]);

it('gives the same form in Word, to its owner and to the school', function (): void {
    $moi = inscritPourFiche(NiveauDoctorat::D3, ['nom' => 'Rakoto', 'sujet_these' => 'Étude des plantes', 'nationalite' => null], ['est_derogation' => true, 'motif_derogation' => 'Retard']);
    $autre = inscritPourFiche(NiveauDoctorat::D2);

    $reponse = $this->actingAs($moi->user)->get(route('fiches-inscription.une', [$moi, 'docx']))->assertOk()->assertHeader('Content-Type', FichierWord::TYPE)->assertDownload();
    $word = $reponse->streamedContent();
    expect(texteWord($word))->toContain("FICHE D'INSCRIPTION EN DOCTORAT", 'Troisième année (D3), avec dérogation', $moi->nomComplet(), 'ÉTUDE DES PLANTES', '700 000 Ar', 'Demande de dérogation')
        ->and(texteWord($word, 'word/footer1.xml'))->toContain('vérifiable')
        ->and(texteWord($word, 'word/header2.xml'))->toBe('');
    $this->actingAs($moi->user)->get(route('fiches-inscription.une', [$autre, 'docx']))->assertForbidden();
    $this->actingAs($moi->user)->get(route('fiches-inscription.vierge', ['D1', 'docx']))->assertForbidden();

    $lot = $this->actingAs($this->admin)->get(route('fiches-inscription.lot', ['format' => 'docx', 'tous' => 1]))->assertOk()->streamedContent();
    expect(texteWord($lot))->toContain($moi->nomComplet(), $autre->nomComplet())
        ->and(substr_count(texteWord($lot, brut: true), '<w:sectPr>'))->toBe(4);
    expect(texteWord($this->actingAs($this->admin)->get(route('fiches-inscription.vierge', ['derogation', 'docx']))->assertOk()->streamedContent()))->toContain('Demande de dérogation');
});

it('keeps every form on two pages, even with the longest file', function (NiveauDoctorat $niveau): void {
    $long = inscritPourFiche($niveau, [
        'nom' => 'Randriamanantenasoa', 'prenoms' => 'Jean Baptiste Emmanuel Florentin', 'adresse' => str_repeat('Lot 25 bis Mahavoky ', 6), 'sujet_these' => str_repeat('Valorisation pharmacologique des plantes ', 11),
        'diplome' => str_repeat('Master en biotechnologie ', 4), 'universite_diplome' => "Institut Supérieur des Sciences et Technologies de l'Université de Mahajanga",
        'directeur_these' => 'Professeur RAZAFINDRAMAROLAHY Emilienne Jeannine Fanjaniaina', 'co_directeur' => 'Docteur ANDRIANTSIMAHAVANDY Abel Christophe', 'co_encadrant' => 'Docteur RAKOTONDRAMANANA Heritiana Joseph',
        'equipe_accueil_id' => EquipeAccueil::factory()->create(['sigle' => 'EAD 3', 'nom' => "Conception et Développement de Modèles Biologiques in vitro et in Vivo pour découvrir des Médicaments d'origine Naturelle"]),
    ]);
    $pieces = fn (int $nombre): string => implode("\n", array_fill(0, $nombre, 'Chronogramme des travaux et des publications visées, proposé par le directeur de thèse et signé par le laboratoire'));
    Reglage::definir('fiche_inscription.pieces_premiere', $pieces(20));
    Reglage::definir('fiche_inscription.pieces_reinscription', $pieces(15));
    Reglage::definir('fiche_inscription.pieces_derogation', $pieces(5));

    expect(pagesDe(FicheInscription::pdf(collect([FicheInscription::de($long)]))))->toBe(2)
        ->and(pagesDe(FicheInscription::pdf(collect([FicheInscription::vierge($niveau->value)]))))->toBe(2)
        ->and(pagesDe(FicheInscription::pdf(collect([FicheInscription::vierge('derogation')]))))->toBe(2);
})->with([NiveauDoctorat::D1, NiveauDoctorat::D3]);

it('gives a student their own form only, at the level of their announced registration', function (): void {
    $moi = inscritPourFiche(NiveauDoctorat::D1);
    $autre = inscritPourFiche(NiveauDoctorat::D2);
    $membre = User::factory()->membreEad($moi->equipeAccueil)->create();
    $url = fn (Doctorant $d) => route('fiches-inscription.une', [$d, 'pdf']);

    $reponse = $this->actingAs($moi->user)->get($url($moi))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($reponse->headers->get('Cache-Control'))->toContain('private');
    $this->actingAs($moi->user)->get($url($autre))->assertForbidden();
    $this->actingAs($moi->user)->get(route('fiches-inscription.vierge', ['D2', 'pdf']))->assertForbidden();
    $this->actingAs($moi->user)->get(route('fiches-inscription.lot', ['format' => 'pdf', 'tous' => 1]))->assertForbidden();
    $this->actingAs($moi->user)->getJson(route('fiches-inscription.index'))->assertForbidden();
    $this->actingAs($moi->user)->putJson(route('fiches-inscription.regler'), ['visible' => false])->assertForbidden();
    $this->actingAs($membre)->get($url($moi))->assertForbidden();
    $this->actingAs($this->admin)->get($url($autre))->assertOk();

    $this->actingAs($moi->user)->getJson(route('documents-niveau.index'))->assertOk()
        ->assertJsonPath('data.fiche.niveau_libelle', 'Première année (D1)')->assertJsonPath('data.fiche.annee', '2026-2027')
        ->assertJsonPath('data.fiche.url', "/telechargements/doctorants/{$moi->uuid}/fiche-inscription.pdf")
        ->assertJsonPath('data.fiche.vierge', true)->assertJsonPath('data.fiche.manques', [])
        ->assertJsonCount(16, 'data.fiche.pieces');
});

it('says nothing of a result that is not announced yet', function (): void {
    $passee = AnneeUniversitaire::factory()->rentree(2025)->create();
    $doctorant = Doctorant::factory()->create();
    Inscription::factory()->for($doctorant)->for($passee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();
    $pv = ProcesVerbal::factory()->for($doctorant)->create(['resultat_notifie_le' => null]);
    Inscription::factory()->for($doctorant)->for($this->annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D2)->create(['statut' => StatutInscription::EnAttente, 'proces_verbal_id' => $pv->id]);

    $this->actingAs($doctorant->user)->getJson(route('documents-niveau.index'))->assertOk()
        ->assertJsonPath('data.fiche.url', null)->assertJsonPath('data.fiche.niveau_libelle', null)->assertJsonPath('data.fiche.pieces', []);
    $this->actingAs($doctorant->user)->get(route('fiches-inscription.une', [$doctorant, 'pdf']))->assertNotFound();
    $this->actingAs($this->admin)->getJson(route('fiches-inscription.index'))->assertJsonCount(0, 'data');

    $pv->update(['resultat_notifie_le' => now()]);
    $this->actingAs($doctorant->user->fresh())->getJson(route('documents-niveau.index'))->assertJsonPath('data.fiche.niveau_libelle', 'Deuxième année (D2)');
    $this->actingAs($doctorant->user->fresh())->get(route('fiches-inscription.une', [$doctorant, 'pdf']))->assertOk();
});

it('has no form for a closed file, and none for the students when the school hides it', function (): void {
    $suspendu = inscritPourFiche(NiveauDoctorat::D2, ['statut' => StatutDoctorant::Suspendu]);
    $actif = inscritPourFiche(NiveauDoctorat::D2);
    expect(FicheInscription::de($suspendu))->toBeNull();

    $this->actingAs($this->admin)->putJson(route('fiches-inscription.regler'), ['visible' => false])->assertOk()->assertJsonPath('data.visible', false);
    $this->actingAs($actif->user)->getJson(route('documents-niveau.index'))->assertJsonPath('data.fiche', null);
    $this->actingAs($actif->user)->get(route('fiches-inscription.une', [$actif, 'pdf']))->assertForbidden();
    $this->actingAs($this->admin)->get(route('fiches-inscription.une', [$actif, 'pdf']))->assertOk();
});

it('lists the registered students by level for the school and prints several forms at once', function (): void {
    inscritPourFiche(NiveauDoctorat::D1, ['nom' => 'Andria']);
    $d2 = inscritPourFiche(NiveauDoctorat::D2, ['nom' => 'Bema']);
    inscritPourFiche(NiveauDoctorat::D3, ['nom' => 'Celestin'], ['est_derogation' => true, 'motif_derogation' => 'Retard']);
    Doctorant::factory()->create(['nom' => 'Sans inscription']);

    $this->actingAs($this->admin)->getJson(route('fiches-inscription.index'))->assertOk()
        ->assertJsonPath('compteurs', ['tous' => 2, 'D2' => 1, 'D3' => 0, 'derogation' => 1])
        ->assertJsonPath('data.0.nom_complet', $d2->nomComplet())->assertJsonPath('data.0.niveau', 'D2')->assertJsonPath('meta.total', 2);
    $this->actingAs($this->admin)->getJson(route('fiches-inscription.index', ['niveau' => 'D2', 'recherche' => 'bem']))->assertJsonCount(1, 'data');
    $this->actingAs($this->admin)->getJson(route('fiches-inscription.index', ['niveau' => 'D1']))->assertUnprocessable();

    expect(pagesDe($this->actingAs($this->admin)->get(route('fiches-inscription.lot', ['format' => 'pdf', 'tous' => 1]))->assertOk()->getContent()))->toBe(4)
        ->and(pagesDe($this->actingAs($this->admin)->get(route('fiches-inscription.lot', ['format' => 'pdf', 'ids' => [$d2->uuid]]))->assertOk()->getContent()))->toBe(2);
    $this->actingAs($this->admin)->getJson(route('fiches-inscription.lot', 'pdf'))->assertUnprocessable();
    $this->actingAs($this->admin)->getJson(route('fiches-inscription.lot', ['format' => 'pdf', 'ids' => array_fill(0, FicheInscription::LOT_MAX + 1, $d2->uuid)]))->assertUnprocessable();
    $this->actingAs($this->admin)->get(route('fiches-inscription.lot', ['format' => 'pdf', 'tous' => 1, 'partie' => 2]))->assertNotFound();
    $this->actingAs($this->admin)->get(route('fiches-inscription.vierge', ['D3', 'pdf']))->assertOk();
    $this->actingAs($this->admin)->get('/telechargements/fiche-inscription-vierge/D9.pdf')->assertNotFound();
});

it('splits a long list into several files without losing anyone', function (): void {
    collect(range(1, FicheInscription::LOT_MAX + 2))->each(fn () => inscritPourFiche(NiveauDoctorat::D2));

    $this->actingAs($this->admin)->getJson(route('fiches-inscription.index'))->assertJsonPath('lot_max', FicheInscription::LOT_MAX)->assertJsonPath('meta.total', FicheInscription::LOT_MAX + 2);
    expect(pagesDe($this->actingAs($this->admin)->get(route('fiches-inscription.lot', ['format' => 'pdf', 'tous' => 1, 'partie' => 2]))->assertOk()->getContent()))->toBe(4);
});

it('lets the school change the papers, and go back to the list of the model', function (): void {
    $this->actingAs($this->admin)->putJson(route('fiches-inscription.regler'), ['pieces_reinscription' => [' Charte  signée ', '', 'Bordereau']])
        ->assertOk()->assertJsonPath('data.pieces_reinscription', ['Charte signée', 'Bordereau'])->assertJsonPath('data.visible', true);
    expect(ficheHtml(inscritPourFiche(NiveauDoctorat::D2, ['nationalite' => 'Comorien'])))->toContain('Charte signée')->not->toContain('Formulaire de rapport');

    $this->actingAs($this->admin)->putJson(route('fiches-inscription.regler'), ['pieces_reinscription' => []])->assertOk()->assertJsonPath('data.pieces_reinscription', FicheInscription::PIECES['reinscription']);
    $this->actingAs($this->admin)->putJson(route('fiches-inscription.regler'), ['pieces_premiere' => array_fill(0, 21, 'X')])->assertJsonValidationErrors('pieces_premiere');
    $this->actingAs($this->admin)->putJson(route('fiches-inscription.regler'), ['pieces_derogation' => ['Demande signée']])->assertOk()->assertJsonPath('data.pieces_derogation', ['Demande signée']);
    $this->actingAs($this->admin)->putJson(route('fiches-inscription.regler'), ['pieces_reinscription' => array_fill(0, 20, 'X')])->assertJsonValidationErrors('pieces_derogation');
});

it('verifies a printed form from its QR code, without its contact details', function (): void {
    $doctorant = inscritPourFiche(NiveauDoctorat::D3, [], ['statut' => StatutInscription::EnAttente, 'est_derogation' => true]);
    $inscription = $doctorant->inscriptions()->sole();
    $chemin = fn (FicheInscription $fiche) => parse_url($fiche->adresseVerification(), PHP_URL_PATH);
    $adresse = $chemin(FicheInscription::de($doctorant));

    $this->get($adresse)->assertOk()->assertSee($doctorant->nomComplet())->assertSee('Inscription pas encore validée')->assertSee('2026-2027')
        ->assertDontSee($doctorant->user->email)->assertDontSee('dérogation');
    $inscription->update(['statut' => StatutInscription::Validee]);
    $this->get($adresse)->assertSee('Inscription validée');
    $inscription->update(['statut' => StatutInscription::Annulee]);
    $this->get($adresse)->assertSee('plus valable')->assertDontSee($doctorant->nomComplet());

    $this->get($chemin(FicheInscription::vierge('D1')))->assertOk()->assertSee("Modèle de l'École", false);
    $this->get(str_replace('-D3-', '-D2-', $adresse))->assertNotFound();
});

it('refuses a student the papers of another level, even with their address', function (): void {
    Storage::fake(DocumentEcole::DISQUE);
    Storage::disk(DocumentEcole::DISQUE)->put('documents-ecole/x.pdf', 'x');
    $document = DocumentEcole::query()->create(['titre' => 'Dossier D2', 'niveaux' => ['D2'], 'chemin' => 'documents-ecole/x.pdf', 'nom_original' => 'x.pdf', 'type_mime' => 'application/pdf', 'taille' => 1, 'joindre_admission' => false, 'visible_doctorants' => true, 'ordre' => 0]);

    $this->actingAs(inscritPourFiche(NiveauDoctorat::D1)->user)->get(route('documents-ecole.telecharger', $document))->assertForbidden();
    $this->actingAs(inscritPourFiche(NiveauDoctorat::D2)->user)->get(route('documents-ecole.telecharger', $document))->assertOk();
});
