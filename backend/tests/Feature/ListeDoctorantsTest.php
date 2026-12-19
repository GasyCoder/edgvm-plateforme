<?php

use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use App\Models\User;
use App\Support\CodeQr;
use App\Support\ListeDoctorants;

beforeEach(function (): void {
    $this->travelTo('2026-12-14 09:00');
    anneeCourante();
    $this->ead2 = EquipeAccueil::factory()->create(['sigle' => 'EAD 2', 'nom' => 'Valorisation des plantes']);
    $this->ead10 = EquipeAccueil::factory()->create(['sigle' => 'EAD 10', 'nom' => 'Géoressources']);
    $this->admin = superAdmin();
});

function inscrit(string $nom, EquipeAccueil $equipe, array $valeurs = [], NiveauDoctorat $niveau = NiveauDoctorat::D2): Doctorant
{
    $doctorant = Doctorant::factory()->dansEquipe($equipe)->create([
        'nom' => $nom, 'prenoms' => 'Aina', 'sujet_these' => 'Sujet de '.$nom, 'directeur_these' => 'Pr DIRECTEUR '.$nom,
        'co_directeur' => 'Dr CODIRECTEUR '.$nom, 'co_encadrant' => 'Dr COENCADRANT '.$nom, ...$valeurs,
    ]);
    Inscription::factory()->for($doctorant)->for(AnneeUniversitaire::courante(), 'anneeUniversitaire')->niveau($niveau)->create();

    return $doctorant;
}

function candidatDeListe(string $nom, EquipeAccueil $equipe): Doctorant
{
    return Doctorant::factory()->dansEquipe($equipe)->create(['nom' => $nom, 'prenoms' => 'Fanja', 'statut' => StatutDoctorant::Candidat, 'sujet_these' => 'Projet de '.$nom, 'directeur_these' => 'Pr DIRECTEUR '.$nom]);
}

/** Contenu d'un fichier du classeur téléchargé, texte lisible. */
function partieExcel(string $contenu, string $partie = 'xl/worksheets/sheet1.xml'): string|false
{
    $chemin = tempnam(sys_get_temp_dir(), 'test');
    file_put_contents($chemin, $contenu);
    $archive = new ZipArchive;
    expect($archive->open($chemin))->toBeTrue();
    $texte = $archive->getFromName($partie);
    $archive->close();
    unlink($chemin);

    return is_string($texte) && str_ends_with($partie, '.xml') ? html_entity_decode($texte, ENT_QUOTES | ENT_XML1) : $texte;
}

function listeExcel(array $parametres): string
{
    return partieExcel(test()->actingAs(test()->admin)->get(route('listes.telecharger', ['format' => 'xlsx', ...$parametres]))->assertOk()->streamedContent());
}

it('gives the school the list of students as a PDF and as an Excel file, under the title it typed', function (): void {
    inscrit('Rabe', $this->ead2, ['sujet_these' => 'Les lémuriens & la forêt']);

    $pdf = $this->actingAs($this->admin)->get(route('listes.telecharger', ['format' => 'pdf', 'titre' => 'Doctorants retardataires']))->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($pdf->headers->get('Content-Disposition'))->toContain('doctorants-retardataires-2026-12-14.pdf')
        ->and($pdf->getContent())->toStartWith('%PDF');

    expect(listeExcel(['titre' => 'Doctorants retardataires']))
        ->toContain('DOCTORANTS RETARDATAIRES')->toContain('RABE Aina')->toContain('en deuxième année')->toContain('EAD 2')->toContain('Valorisation des plantes')
        ->toContain('LES LÉMURIENS & LA FORÊT')->toContain('Pr DIRECTEUR Rabe')->toContain('Dr CODIRECTEUR Rabe')->toContain('Dr COENCADRANT Rabe')
        ->toContain('Co-directeur')->toContain('Co-encadrant');
});

it('gives the same list in Word, in landscape, with the chosen columns only', function (): void {
    $doctorant = inscrit('Rabe', $this->ead2, ['sujet_these' => 'Les lémuriens & la forêt']);

    $word = $this->actingAs($this->admin)->get(route('listes.telecharger', ['format' => 'docx', 'titre' => 'Doctorants retardataires']))->assertOk()->assertDownload('doctorants-retardataires-2026-12-14.docx')->streamedContent();
    expect(texteWord($word))->toContain('DOCTORANTS RETARDATAIRES', 'RABE Aina', 'LES LÉMURIENS & LA FORÊT', 'Dr COENCADRANT Rabe', 'EAD 2 : ', 'Liste arrêtée à 1 doctorant.')->not->toContain($doctorant->user->email)
        ->and(texteWord($word, brut: true))->toContain('w:orient="landscape"', '<w:tblHeader/>');

    $contacts = $this->get(route('listes.telecharger', ['format' => 'docx', 'colonnes' => ['email']]))->assertOk()->streamedContent();
    expect(texteWord($contacts))->toContain($doctorant->user->email)->not->toContain('LÉMURIENS');
    $this->actingAs($doctorant->user)->get(route('listes.telecharger', ['format' => 'docx']))->assertForbidden();
});

it('numbers the people from 1, in alphabetical order, by team or by level', function (string $ordre, array $noms): void {
    inscrit('Zafy', $this->ead2, niveau: NiveauDoctorat::D3);
    inscrit('Rabe', $this->ead10, niveau: NiveauDoctorat::D1);
    inscrit('Soa', $this->ead2, niveau: NiveauDoctorat::D1);

    $lignes = ListeDoctorants::pour(Doctorant::query()->with(ListeDoctorants::RELATIONS)->get(), 'Liste', $ordre)->lignes();

    expect($lignes->pluck('numero')->all())->toBe([1, 2, 3])
        ->and($lignes->pluck('nom')->all())->toBe($noms);
})->with([
    'nom' => ['nom', ['RABE Aina', 'SOA Aina', 'ZAFY Aina']],
    'équipe (EAD 2 avant EAD 10)' => ['equipe', ['SOA Aina', 'ZAFY Aina', 'RABE Aina']],
    'niveau' => ['niveau', ['RABE Aina', 'SOA Aina', 'ZAFY Aina']],
]);

it('follows the filters of the list, or only the people chosen one by one', function (): void {
    inscrit('Rabe', $this->ead2);
    $zafy = inscrit('Zafy', $this->ead10, niveau: NiveauDoctorat::D3);
    $soa = inscrit('Soa', $this->ead2);

    expect(listeExcel(['equipe' => $this->ead10->id]))->toContain('ZAFY Aina')->not->toContain('RABE Aina')
        ->and(listeExcel(['niveau' => 'D3']))->toContain('ZAFY Aina')->not->toContain('SOA Aina')
        ->and(listeExcel(['niveau' => 'D3', 'ids' => [$zafy->uuid, $soa->uuid]]))->toContain('ZAFY Aina')->toContain('SOA Aina')->not->toContain('RABE Aina');
});

it('makes the same list for the candidates, without any level, apart from the students', function (): void {
    inscrit('Rabe', $this->ead2);
    candidatDeListe('Vola', $this->ead10);

    $feuille = listeExcel(['qui' => 'candidats']);
    expect($feuille)->toContain('LISTE DES CANDIDATS AU DOCTORAT')->toContain('VOLA Fanja')->toContain('PROJET DE VOLA')->toContain('1 candidat')
        ->not->toContain('RABE Aina')->not->toContain('Niveau')
        ->and(listeExcel([]))->toContain('LISTE DES DOCTORANTS EN DEUXIÈME ANNÉE')->toContain('1 doctorant')->not->toContain('VOLA');

    $this->get(route('listes.telecharger', ['format' => 'pdf', 'qui' => 'candidats']))->assertOk();
});

it('lists the people of a session in the order of their passages, with the subject of the session', function (): void {
    $seance = Seance::factory()->create(['type' => 'seminaire', 'titre' => 'Séminaire du 17 décembre', 'date' => '2026-12-17']);
    inscrit('Absent', $this->ead2);
    Passage::factory()->for($seance)->for(inscrit('Zafy', $this->ead2))->entre('2026-12-17 08:00', '2026-12-17 08:10')->create(['sujet' => 'Sujet saisi']);
    Passage::factory()->for($seance)->for(inscrit('Rabe', $this->ead2))->entre('2026-12-17 08:10', '2026-12-17 08:20')->create(['sujet' => null]);

    $feuille = listeExcel(['seance' => $seance->id, 'ordre' => 'programme']);
    expect($feuille)->toContain('SUJET SAISI')->toContain('SUJET DE RABE')->toContain('Heure')->toContain('>08:10<')->toContain('séance du jeudi 17 décembre 2026')->not->toContain('ABSENT')
        ->and(strpos($feuille, 'ZAFY Aina'))->toBeLessThan(strpos($feuille, 'RABE Aina'));
    $alphabetique = listeExcel(['seance' => $seance->id, 'ordre' => 'nom']);
    expect(strpos($alphabetique, 'RABE Aina'))->toBeLessThan(strpos($alphabetique, 'ZAFY Aina'));
});

it('shortens the grades and explains the team codes under the printed table', function (): void {
    $doctorant = inscrit('Rabe', $this->ead2, ['directeur_these' => 'Professeur Titulaire RAKOTO Jean', 'co_directeur' => null]);

    $liste = ListeDoctorants::pour(collect([$doctorant]), 'Liste');
    expect($liste->lignes()->first())->toMatchArray(['directeur' => 'Pr Tit. RAKOTO Jean', 'co_directeur' => ''])
        ->and($liste->html())->toContain('<strong>EAD 2</strong> : Valorisation des plantes');
});

it('writes a level shared by everyone once in the title instead of repeating it in a column', function (NiveauDoctorat $niveau, string $titre): void {
    inscrit('Rabe', $this->ead2, niveau: $niveau);
    inscrit('Zafy', $this->ead2, niveau: $niveau);

    $feuille = listeExcel(['niveau' => $niveau->value]);
    expect($feuille)->toContain('LISTE DES DOCTORANTS '.$titre)->not->toContain('Niveau')->not->toContain('>'.$niveau->value.'<')
        ->and(ListeDoctorants::pour(Doctorant::query()->with(ListeDoctorants::RELATIONS)->get())->html())->toContain('LISTE DES DOCTORANTS '.$titre)->toContain('2 doctorants au')->not->toContain('Niveau');
    /* Un titre saisi reste tel quel : le niveau se lit en dessous */
    expect(listeExcel(['titre' => 'Journée portes ouvertes']))->toContain('JOURNÉE PORTES OUVERTES')->toContain('2 doctorants '.mb_strtolower($titre))->not->toContain('Niveau');
})->with([
    'D1' => [NiveauDoctorat::D1, 'EN PREMIÈRE ANNÉE'],
    'D2' => [NiveauDoctorat::D2, 'EN DEUXIÈME ANNÉE'],
    'D3' => [NiveauDoctorat::D3, 'EN TROISIÈME ANNÉE'],
]);

it('keeps the level column as soon as two levels are mixed', function (): void {
    inscrit('Rabe', $this->ead2, niveau: NiveauDoctorat::D1);
    inscrit('Zafy', $this->ead2, niveau: NiveauDoctorat::D3);

    expect(listeExcel([]))->toContain('Niveau')->toContain('>D1<')->toContain('>D3<')->toContain('LISTE DES DOCTORANTS<')->toContain('2 doctorants au');
});

it('marks and unmarks late students, then filters, counts and prints them in two clicks', function (): void {
    $rabe = inscrit('Rabe', $this->ead2);
    $zafy = inscrit('Zafy', $this->ead10, niveau: NiveauDoctorat::D3);
    $soa = inscrit('Soa', $this->ead2);
    $candidat = candidatDeListe('Vola', $this->ead2);

    $this->actingAs($this->admin)->postJson(route('doctorants.retardataires'), ['ids' => [$rabe->uuid, $zafy->uuid, $candidat->uuid], 'retardataire' => true])
        ->assertOk()->assertJsonPath('message', '2 doctorants signalés retardataires.');
    expect($candidat->fresh()->est_retardataire)->toBeFalse();

    $this->getJson(route('doctorants.index', ['retardataire' => 1]))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.est_retardataire', true);
    $this->getJson(route('doctorants.index', ['retardataire' => 0]))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $soa->uuid);
    $this->getJson(route('doctorants.compteurs'))->assertJsonPath('retardataires', 2);
    expect(listeExcel(['retardataire' => 1]))->toContain('LISTE DES DOCTORANTS RETARDATAIRES')->toContain('RABE Aina')->toContain('ZAFY Aina')->not->toContain('SOA Aina')->not->toContain('Heure');

    $this->postJson(route('doctorants.retardataires'), ['ids' => [$rabe->uuid], 'retardataire' => false])->assertJsonPath('message', '1 doctorant retiré des retardataires.');
    expect($rabe->fresh()->est_retardataire)->toBeFalse()->and($zafy->fresh()->est_retardataire)->toBeTrue();
});

it('saves the late mark from the file of a student', function (): void {
    $rabe = inscrit('Rabe', $this->ead2);
    $donnees = ['nom' => 'Rabe', 'email' => $rabe->user->email, 'equipe_accueil_id' => $this->ead2->id, 'statut' => 'actif'];

    $this->actingAs($this->admin)->putJson(route('doctorants.update', $rabe), [...$donnees, 'est_retardataire' => true])->assertOk()->assertJsonPath('data.est_retardataire', true);
    $this->putJson(route('doctorants.update', $rabe), [...$donnees, 'est_retardataire' => 'peut-être'])->assertUnprocessable()->assertJsonValidationErrors('est_retardataire');
});

it('keeps the late mark for the school only', function (): void {
    $rabe = inscrit('Rabe', $this->ead2, ['est_retardataire' => true]);
    inscrit('Soa', $this->ead2);
    $choix = ['ids' => [$rabe->uuid], 'retardataire' => false];
    $membre = User::factory()->membreEad($this->ead2)->create();

    $this->postJson(route('doctorants.retardataires'), $choix)->assertUnauthorized();
    $this->actingAs($rabe->user)->postJson(route('doctorants.retardataires'), $choix)->assertForbidden();
    $this->getJson(route('doctorants.show', $rabe))->assertOk()->assertJsonMissingPath('data.est_retardataire');
    $this->actingAs($membre)->postJson(route('doctorants.retardataires'), $choix)->assertForbidden();
    $this->getJson(route('doctorants.index', ['retardataire' => 1]))->assertOk()->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.est_retardataire');
    $this->getJson(route('doctorants.compteurs'))->assertJsonMissingPath('retardataires');
    expect($rabe->fresh()->est_retardataire)->toBeTrue();

    foreach ([['ids' => []], ['ids' => ['12']], ['retardataire' => 'non sait']] as $erreur) {
        $this->actingAs($this->admin)->postJson(route('doctorants.retardataires'), [...$choix, ...$erreur])->assertUnprocessable();
    }
});

it('never prints registration numbers nor contact details unless their columns are ticked', function (): void {
    $doctorant = inscrit('Rabe', $this->ead2);

    expect(ListeDoctorants::pour(collect([$doctorant->load(ListeDoctorants::RELATIONS)]), 'Liste')->html())
        ->not->toContain($doctorant->matricule)->not->toContain($doctorant->user->email)->not->toContain((string) $doctorant->user->telephone ?: 'aucun numéro');
});

it('prints only the ticked columns, in the same order, in Excel and in the PDF', function (): void {
    $rabe = inscrit('Rabe', $this->ead2, ['diplome' => 'Master II en Biologie']);
    $rabe->user->update(['email' => 'rabe@exemple.mg', 'telephone' => '+261341234567']);

    $feuille = listeExcel(['colonnes' => ['email', 'telephone', 'directeur', 'nom']]);
    expect($feuille)->toContain('RABE Aina')->toContain('>034 12 345 67<')->toContain('rabe@exemple.mg')->toContain('Pr DIRECTEUR Rabe')
        ->not->toContain('Thème de thèse')->not->toContain('Co-directeur')->not->toContain('Master II')->not->toContain($rabe->matricule)
        ->and(strpos($feuille, 'Téléphone'))->toBeLessThan(strpos($feuille, 'E-mail'))
        ->and(strpos($feuille, 'E-mail'))->toBeLessThan(strpos($feuille, 'Directeur de thèse'));

    $tout = array_keys(ListeDoctorants::COLONNES);
    $html = ListeDoctorants::pour(Doctorant::query()->with([...ListeDoctorants::RELATIONS, 'user'])->get(), colonnes: ['telephone'])->html();
    expect($html)->toContain('RABE Aina')->toContain('034 12 345 67')->not->toContain('rabe@exemple.mg')->not->toContain('Valorisation des plantes')
        ->and(listeExcel(['colonnes' => $tout]))->toContain('Master II en Biologie')->toContain($rabe->matricule);
    foreach ([['nom'], ['telephone', 'email'], $tout] as $colonnes) {
        $this->get(route('listes.telecharger', ['format' => 'pdf', 'colonnes' => $colonnes]))->assertOk();
    }
});

it('gives the contacts of the candidates admitted by the jury, under their own title, and of a session', function (): void {
    $vola = candidatDeListe('Vola', $this->ead10);
    $vola->update(['decision_candidature' => 'admis', 'reference_dossier' => 'D007/26']);
    candidatDeListe('Zafy', $this->ead10);
    $colonnes = ['reference', 'nom', 'telephone', 'email', 'decision'];

    expect(listeExcel(['qui' => 'candidats', 'etat' => 'admis_jury', 'colonnes' => $colonnes]))
        ->toContain('LISTE DES CANDIDATS ADMIS AU DOCTORAT')->toContain($vola->user->email)->toContain('D007/26')->toContain('>Admis<')->not->toContain('ZAFY')
        ->and(listeExcel(['qui' => 'candidats', 'colonnes' => $colonnes]))->toContain('LISTE DES CANDIDATS AU DOCTORAT')->toContain('ZAFY');

    $seance = Seance::factory()->create(['type' => 'seminaire', 'date' => '2026-12-17']);
    $rabe = inscrit('Rabe', $this->ead2);
    Passage::factory()->for($seance)->for($rabe)->entre('2026-12-17 08:00', '2026-12-17 08:10')->create();
    Passage::factory()->for($seance)->for(inscrit('Soa', $this->ead2))->entre('2026-12-17 08:10', '2026-12-17 08:20')->create();
    expect(listeExcel(['seance' => $seance->id, 'colonnes' => ['nom', 'email']]))->toContain('Heure')->toContain($rabe->user->email);
});

it('puts both logos and the QR code in the Excel file', function (): void {
    inscrit('Rabe', $this->ead2);
    $contenu = $this->actingAs($this->admin)->get(route('listes.telecharger', ['format' => 'xlsx']))->assertOk()->streamedContent();

    expect(substr_count((string) partieExcel($contenu, 'xl/drawings/drawing1.xml'), '<xdr:pic>'))->toBe(3)
        ->and(partieExcel($contenu, 'xl/worksheets/sheet1.xml'))->toContain('<drawing r:id="rId1"/>')
        ->and(partieExcel($contenu, '[Content_Types].xml'))->toContain('drawing+xml')->toContain('Extension="png"');
    foreach ([1, 2, 3] as $numero) {
        $images = array_filter([partieExcel($contenu, "xl/media/image1-{$numero}.png"), partieExcel($contenu, "xl/media/image1-{$numero}.jpeg")]);
        expect($images)->toHaveCount(1)->and(getimagesizefromstring(reset($images)))->not->toBeFalse();
    }
});

it('leads the QR code to a public page with the title, the date and the number of people, never the names', function (): void {
    $liste = ListeDoctorants::pour(collect([inscrit('Rabe', $this->ead2), inscrit('Zafy', $this->ead2)]), 'Doctorants retardataires');
    $adresse = $liste->adresseVerification();

    expect($liste->html())->toContain(CodeQr::image($adresse));
    $this->travelTo('2027-03-01 09:00');
    $this->get($adresse)->assertOk()->assertSee('Liste authentique')->assertSee('Doctorants retardataires')->assertSee('14 décembre 2026')->assertSee('2 doctorants')
        ->assertDontSee('RABE')->assertDontSee('ZAFY');
});

it('does not confirm a list whose title, date or number was changed', function (string $cherche, string $remplace): void {
    $adresse = ListeDoctorants::pour(collect([inscrit('Rabe', $this->ead2)]), 'Doctorants')->adresseVerification();
    $falsifiee = str_replace($cherche, $remplace, $adresse);

    expect($falsifiee)->not->toBe($adresse);
    $this->get($falsifiee)->assertNotFound()->assertSee('Aucune liste ne correspond à ce code')->assertDontSee('Liste authentique');
})->with([
    'titre' => ['t=Doctorants', 't=Admis'],
    'date' => ['20261214', '20261215'],
    'nombre' => ['20261214-1-', '20261214-9-'],
]);

it('answers a broken verification link without error', function (): void {
    $this->get('/verifier/liste/inconnu')->assertNotFound()->assertSee('Aucune liste ne correspond à ce code');
    $this->get('/verifier/liste/20261214-1-d-'.str_repeat('0', 16).'?t[]=x')->assertNotFound();
});

it('refuses teams, students and guests', function (): void {
    $doctorant = inscrit('Rabe', $this->ead2);
    $adresse = route('listes.telecharger', ['format' => 'pdf']);

    $this->get($adresse)->assertRedirect();
    $this->actingAs($doctorant->user)->get($adresse)->assertForbidden();
    $this->actingAs(User::factory()->membreEad()->create())->get($adresse)->assertForbidden();
});

it('answers 404 for an empty list and refuses wrong choices', function (): void {
    $this->actingAs($this->admin)->get(route('listes.telecharger', ['format' => 'pdf']))->assertNotFound();
    $this->get('/telechargements/liste-imprimable.csv')->assertNotFound();

    foreach ([['qui' => 'tous'], ['ordre' => 'age'], ['titre' => str_repeat('a', 121)], ['seance' => 999], ['ids' => 'x'], ['colonnes' => ['nom', 'reste_a_payer']]] as $choix) {
        $this->getJson(route('listes.telecharger', ['format' => 'pdf', ...$choix]))->assertUnprocessable();
    }
});

/** Doctorant évalué dans une séance d'état d'avancement (ou hors séance). */
function evalue(string $nom, EquipeAccueil $equipe, ?Seance $seance, string $niveau = 'D2', string $date = '2026-11-12', bool $derogation = false): ProcesVerbal
{
    $doctorant = inscrit($nom, $equipe, niveau: NiveauDoctorat::from($niveau));
    $date = $seance?->date->toDateString() ?? $date;
    $passage = $seance ? Passage::factory()->for($seance)->for($doctorant)->entre("{$date} 08:00", "{$date} 08:10")->create() : null;

    return ProcesVerbal::factory()->create(['passage_id' => $passage?->id, 'doctorant_id' => $doctorant->id, 'niveau' => $niveau, 'est_derogation' => $derogation, 'evalue_le' => $date]);
}

function seanceAvancement(string $date, string $titre = 'État d\'avancement, D2 et D3'): Seance
{
    return Seance::factory()->create(['type' => 'etat_avancement', 'titre' => $titre, 'date' => $date]);
}

it('lists the students evaluated in the chosen sessions, whether or not the result was sent', function (): void {
    $premiere = seanceAvancement('2026-11-11');
    $deuxieme = seanceAvancement('2026-11-12');
    $retard = seanceAvancement('2026-12-12', 'État d\'avancement, retardataires');
    evalue('Rabe', $this->ead2, $premiere, 'D3', derogation: true);
    evalue('Andry', $this->ead2, $deuxieme)->update(['resultat_notifie_le' => now()]);
    evalue('Soa', $this->ead10, $deuxieme, 'D1');
    evalue('Tovo', $this->ead10, $retard, 'D3');
    evalue('Koto', $this->ead10, null);

    $novembre = listeExcel(['evaluations' => [$premiere->id, $deuxieme->id], 'niveaux' => ['D2', 'D3'], 'colonnes' => ['niveau', 'audition']]);
    expect($novembre)->toContain('LISTE DES DOCTORANTS EN D2 ET D3, ÉTAT D\'AVANCEMENT, NOVEMBRE 2026')
        ->toContain('ANDRY Aina')->toContain('12/11/2026')->toContain('RABE Aina')->toContain('11/11/2026')->toContain('Dérogation')->toContain('2 doctorants')
        ->not->toContain('SOA Aina')->not->toContain('TOVO Aina')->not->toContain('KOTO Aina')
        ->and(strpos($novembre, 'ANDRY Aina'))->toBeLessThan(strpos($novembre, 'RABE Aina'));

    expect(listeExcel(['evaluations' => [$retard->id]]))->toContain('LISTE DES DOCTORANTS RETARDATAIRES, 12 DÉCEMBRE 2026')->toContain('TOVO Aina')->not->toContain('RABE Aina')
        ->and(listeExcel(['evaluations' => [0]]))->toContain('KOTO Aina')->not->toContain('ANDRY Aina');

    $this->actingAs($this->admin)->get(route('listes.telecharger', ['format' => 'pdf', 'evaluations' => [$premiere->id]]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('keeps the level at which a student was evaluated, even after the next registration', function (): void {
    $pv = evalue('Rabe', $this->ead2, seanceAvancement('2026-11-12'));
    $pv->doctorant->inscriptions()->update(['niveau' => NiveauDoctorat::D3]);
    $pvs = ProcesVerbal::query()->with(['passage.seance', 'doctorant.inscriptionCourante', 'doctorant.derniereInscription', 'doctorant.equipeAccueil'])->get();

    expect(ListeDoctorants::deEvaluations($pvs)->lignes()->first())->toMatchArray(['niveau' => 'D2', 'audition' => '12/11/2026']);
});

it('offers the sessions that have evaluations, the latest first, to the school only', function (): void {
    $novembre = seanceAvancement('2026-11-12');
    $retard = seanceAvancement('2026-12-12', 'État d\'avancement, retardataires');
    seanceAvancement('2026-12-13');
    evalue('Rabe', $this->ead2, $novembre, 'D3');
    evalue('Andry', $this->ead2, $novembre);
    evalue('Tovo', $this->ead10, $retard);
    Passage::factory()->for($retard)->for(inscrit('Absent', $this->ead2))->entre('2026-12-12 09:00', '2026-12-12 09:10')->create();
    evalue('Koto', $this->ead10, null);

    $this->actingAs($this->admin)->getJson(route('evaluations.seances'))->assertOk()->assertJsonPath('data', [
        ['id' => $retard->id, 'titre' => $retard->titre, 'dates' => ['2026-12-12'], 'niveaux' => ['D2' => 1], 'programmes' => 2, 'retardataires' => true, 'avancement' => true],
        ['id' => $novembre->id, 'titre' => $novembre->titre, 'dates' => ['2026-11-12'], 'niveaux' => ['D2' => 1, 'D3' => 1], 'programmes' => 2, 'retardataires' => false, 'avancement' => true],
        ['id' => 0, 'titre' => 'Évalués hors séance', 'dates' => ['2026-11-12'], 'niveaux' => ['D2' => 1], 'programmes' => null, 'retardataires' => false, 'avancement' => false],
    ]);

    foreach ([User::factory()->membreEad()->create(), User::factory()->doctorant()->create()] as $autre) {
        $this->actingAs($autre)->getJson(route('evaluations.seances'))->assertForbidden();
        $this->actingAs($autre)->get(route('listes.telecharger', ['format' => 'pdf', 'evaluations' => [$novembre->id]]))->assertForbidden();
    }
});

it('refuses a wrong level or session, and answers 404 when nobody was evaluated', function (): void {
    $seance = seanceAvancement('2026-11-12');
    $this->actingAs($this->admin);

    $this->getJson(route('listes.telecharger', ['format' => 'pdf', 'evaluations' => ['x']]))->assertUnprocessable();
    $this->getJson(route('listes.telecharger', ['format' => 'pdf', 'evaluations' => [$seance->id], 'niveaux' => ['D9']]))->assertUnprocessable();
    $this->getJson(route('listes.telecharger', ['format' => 'pdf', 'evaluations' => [$seance->id]]))->assertNotFound();
});
