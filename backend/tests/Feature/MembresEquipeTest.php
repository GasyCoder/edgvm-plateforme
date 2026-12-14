<?php

use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use Illuminate\Http\UploadedFile;

beforeEach(function (): void {
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    $this->admin = superAdmin();
});

function fichierMembres(array $lignes): UploadedFile
{
    $contenu = "\xEF\xBB\xBF".implode("\n", array_map(fn (array $ligne) => implode(';', $ligne), [
        ['Grade', 'Nom complet', 'Fonction', 'Équipe', 'Spécialité', 'Établissement', 'E-mail', 'Téléphone'],
        ...$lignes,
    ]));

    return UploadedFile::fake()->createWithContent('membres.csv', $contenu);
}

it('lists every team member with filters on team, outsiders, function and search', function (): void {
    $autre = EquipeAccueil::factory()->create(['sigle' => 'EAD 2']);
    MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RAKOTO Eliot', 'titre' => 'Pr']);
    MembreEquipe::factory()->for($autre)->membre()->create(['nom' => 'BEMA Lova']);
    MembreEquipe::factory()->exterieur()->create(['nom' => 'ZAFY Paul', 'email' => 'paul.zafy@univ.mg']);

    $this->actingAs($this->admin)->getJson(route('membres-equipe.index'))
        ->assertOk()
        ->assertJsonPath('data.*.nom', ['BEMA Lova', 'RAKOTO Eliot', 'ZAFY Paul'])
        ->assertJsonPath('data.1.equipe.sigle', 'EAD 1')
        ->assertJsonPath('data.2.equipe', null)
        ->assertJsonPath('meta.total', 3);

    $this->actingAs($this->admin)->getJson(route('membres-equipe.index', ['equipe' => $this->equipe->id]))->assertJsonPath('data.*.nom', ['RAKOTO Eliot']);
    $this->actingAs($this->admin)->getJson(route('membres-equipe.index', ['equipe' => 'sans']))->assertJsonPath('data.*.nom', ['ZAFY Paul']);
    $this->actingAs($this->admin)->getJson(route('membres-equipe.index', ['fonction' => 'membre']))->assertJsonPath('data.*.nom', ['BEMA Lova', 'ZAFY Paul']);
    $this->actingAs($this->admin)->getJson(route('membres-equipe.index', ['recherche' => 'univ.mg']))->assertJsonPath('data.*.nom', ['ZAFY Paul']);
});

it('creates a team member with or without a team, and refuses a duplicate e-mail', function (): void {
    $this->actingAs($this->admin)->postJson(route('membres-equipe.creer'), ['titre' => 'Dr', 'nom' => 'RABE Hery', 'fonction' => 'membre', 'email' => 'Hery@Exemple.mg'])
        ->assertCreated()->assertJsonPath('data.equipe_accueil_id', null)->assertJsonPath('data.email', 'hery@exemple.mg');

    $this->actingAs($this->admin)->postJson(route('membres-equipe.creer'), ['nom' => 'RAKOTO Jean', 'fonction' => 'encadrant', 'equipe_accueil_id' => $this->equipe->id])
        ->assertCreated()->assertJsonPath('data.equipe.sigle', 'EAD 1');

    $this->actingAs($this->admin)->postJson(route('membres-equipe.creer'), ['nom' => 'Autre', 'fonction' => 'membre', 'email' => 'hery@exemple.mg'])
        ->assertUnprocessable()->assertJsonValidationErrors(['email' => 'déjà celle d\'un autre membre']);

    $hery = MembreEquipe::query()->where('email', 'hery@exemple.mg')->sole();
    $this->actingAs($this->admin)->putJson(route('membres-equipe.update', $hery), ['nom' => 'RABE Hery', 'fonction' => 'membre', 'email' => 'hery@exemple.mg', 'equipe_accueil_id' => $this->equipe->id])
        ->assertOk()->assertJsonPath('data.equipe.sigle', 'EAD 1');
});

it('rejects an invalid team member', function (array $donnees, string $champ): void {
    $this->actingAs($this->admin)->postJson(route('membres-equipe.creer'), [...['nom' => 'RABE Hery', 'fonction' => 'membre'], ...$donnees])
        ->assertUnprocessable()->assertJsonValidationErrors($champ);
})->with([
    'sans nom' => [['nom' => ''], 'nom'],
    'fonction inconnue' => [['fonction' => 'doyen'], 'fonction'],
    'équipe inconnue' => [['equipe_accueil_id' => 999], 'equipe_accueil_id'],
    'e-mail faux' => [['email' => 'hery'], 'email'],
]);

it('refuses to delete a person still scheduled in a session', function (): void {
    $membre = MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RAKOTO Eliot', 'titre' => 'Pr']);
    $passage = Passage::factory()->for(Seance::factory())->create();
    $passage->intervenants()->attach($membre->id, ['role' => 'jury']);

    $this->actingAs($this->admin)->deleteJson(route('membres-equipe.destroy', $membre))
        ->assertConflict()->assertJsonPath('message', fn (string $texte) => str_contains($texte, 'Pr RAKOTO Eliot'));

    $passage->intervenants()->detach();
    $this->actingAs($this->admin)->deleteJson(route('membres-equipe.destroy', $membre))->assertNoContent();
});

it('exports the filtered list in CSV and Excel', function (): void {
    MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RAKOTO Eliot', 'titre' => 'Pr', 'email' => 'eliot@exemple.mg']);
    MembreEquipe::factory()->exterieur()->create(['nom' => 'ZAFY Paul']);

    $csv = $this->actingAs($this->admin)->get(route('membres-equipe.export', ['format' => 'csv', 'equipe' => $this->equipe->id]))->assertOk()->streamedContent();
    expect($csv)->toContain('Grade;"Nom complet";Fonction')
        ->toContain('Pr;"RAKOTO Eliot";Encadrant;"EAD 1"')
        ->not->toContain('ZAFY');

    $this->actingAs($this->admin)->get(route('membres-equipe.export', ['format' => 'xlsx']))->assertOk()->assertDownload();
    $this->actingAs($this->admin)->get(route('membres-equipe.modele-import'))->assertOk()->assertDownload('modele-import-membres-equipe.csv');
});

it('checks an import file first, then creates new people and updates known ones', function (): void {
    $connu = MembreEquipe::factory()->for($this->equipe)->membre()->create(['nom' => 'RAKOTO Eliot', 'email' => 'eliot@exemple.mg', 'specialite' => 'Chimie']);
    $fichier = fn () => fichierMembres([
        ['Pr', 'RAKOTO Eliot', 'Responsable', 'EAD 1', '', '', 'ELIOT@exemple.mg', ''],
        ['Dr', 'RABE Hery', '', '', 'Écologie', 'Université d\'Antananarivo', 'hery@exemple.mg', '034 12 345 67'],
        ['Dr', 'BEMA Lova', 'Doyen', 'EAD 9', '', '', 'lova', ''],
        ['', 'RABE Hery bis', '', '', '', '', 'hery@exemple.mg', ''],
    ]);

    $this->actingAs($this->admin)->post(route('membres-equipe.import'), ['fichier' => $fichier(), 'simulation' => '1'], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.valides', 2)
        ->assertJsonPath('data.a_creer', 1)
        ->assertJsonPath('data.a_mettre_a_jour', 1)
        ->assertJsonPath('data.apercu.0.action', 'mise_a_jour')
        ->assertJsonPath('data.erreurs.0.ligne', 4)
        ->assertJsonCount(3, 'data.erreurs.0.erreurs')
        ->assertJsonPath('data.erreurs.1.erreurs.0', 'Même personne que la ligne 3.');
    expect(MembreEquipe::query()->count())->toBe(1);

    $this->actingAs($this->admin)->post(route('membres-equipe.import'), ['fichier' => $fichier()], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.crees', 1)->assertJsonPath('data.mis_a_jour', 1);

    $connu->refresh();
    expect($connu->fonction->value)->toBe('responsable')
        ->and($connu->titre)->toBe('Pr')
        ->and($connu->specialite)->toBe('Chimie');
    $hery = MembreEquipe::query()->where('email', 'hery@exemple.mg')->sole();
    expect($hery->equipe_accueil_id)->toBeNull()
        ->and($hery->fonction->value)->toBe('membre')
        ->and($hery->telephone)->toBe('+261341234567');
});

it('recognises a known person by name when the file brings the missing e-mail', function (string $nom): void {
    $connu = MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RASOANANDRASANA Emilienne', 'titre' => 'Pr', 'email' => null]);

    $this->actingAs($this->admin)->post(route('membres-equipe.import'), ['fichier' => fichierMembres([
        ['', $nom, '', 'EAD 1', '', '', 'emilienne@exemple.mg', ''],
    ])], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.crees', 0)->assertJsonPath('data.mis_a_jour', 1);

    expect(MembreEquipe::query()->sole()->id)->toBe($connu->id)
        ->and($connu->refresh()->email)->toBe('emilienne@exemple.mg')
        ->and($connu->titre)->toBe('Pr');
})->with([
    'même écriture' => ['RASOANANDRASANA Emilienne'],
    'casse, accents et ordre' => ['Émilienne Rasoanandrasana'],
    'titre devant le nom' => ['Pr RASOANANDRASANA Emilienne'],
]);

it('moves a person recognised by name to the team written in the file', function (): void {
    $autre = EquipeAccueil::factory()->create(['sigle' => 'EAD 5']);
    $connu = MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RAMIANDRISOA Lucien', 'email' => null]);

    $this->actingAs($this->admin)->post(route('membres-equipe.import'), ['fichier' => fichierMembres([
        ['', 'RAMIANDRISOA Lucien', '', 'EAD 5', '', '', '', ''],
    ])], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.mis_a_jour', 1);

    expect($connu->refresh()->equipe_accueil_id)->toBe($autre->id);
});

it('keeps two people with the same name apart when their e-mail and team differ', function (): void {
    EquipeAccueil::factory()->create(['sigle' => 'EAD 5']);
    $connu = MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RABE Hery', 'email' => 'hery1@exemple.mg']);

    $this->actingAs($this->admin)->post(route('membres-equipe.import'), ['fichier' => fichierMembres([
        ['', 'RABE Hery', '', 'EAD 5', '', '', 'hery5@exemple.mg', ''],
    ])], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.crees', 1);

    expect($connu->refresh()->email)->toBe('hery1@exemple.mg');
});

it('asks for the e-mail when several known people have the same name', function (): void {
    $autre = EquipeAccueil::factory()->create(['sigle' => 'EAD 5']);
    MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RABE Hery', 'email' => 'hery1@exemple.mg']);
    MembreEquipe::factory()->for($autre)->create(['nom' => 'RABE Hery', 'email' => 'hery5@exemple.mg']);

    $this->actingAs($this->admin)->post(route('membres-equipe.import'), ['fichier' => fichierMembres([
        ['Pr', 'RABE Hery', '', '', '', '', '', ''],
        ['Pr', 'RABE Hery', '', 'EAD 5', '', '', '', ''],
    ]), 'simulation' => '1'], ['Accept' => 'application/json'])->assertOk()
        ->assertJsonPath('data.a_mettre_a_jour', 1)
        ->assertJsonPath('data.a_creer', 0)
        ->assertJsonPath('data.erreurs.0.ligne', 2)
        ->assertJsonPath('data.erreurs.0.erreurs.0', 'Plusieurs personnes portent ce nom : indiquez son adresse e-mail ou son équipe.');
});

it('refuses the same name twice in the file', function (): void {
    MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RABE Hery', 'email' => null]);

    $this->actingAs($this->admin)->post(route('membres-equipe.import'), ['fichier' => fichierMembres([
        ['', 'RABE Hery', '', 'EAD 1', '', '', 'hery@exemple.mg', ''],
        ['', 'Hery RABE', '', 'EAD 1', '', '', 'autre@exemple.mg', ''],
        ['', 'BEMA Lova', '', 'EAD 1', '', '', '', ''],
        ['', 'BEMA Lova', '', '', '', '', 'lova@exemple.mg', ''],
    ]), 'simulation' => '1'], ['Accept' => 'application/json'])->assertOk()
        ->assertJsonPath('data.valides', 2)
        ->assertJsonPath('data.erreurs.0.erreurs.0', 'Même personne que la ligne 2.')
        ->assertJsonPath('data.erreurs.1.erreurs.0', 'Même personne que la ligne 4.');
});

it('imports its own export back without creating anyone', function (): void {
    MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'RABEHAVANA Van Aldo', 'titre' => 'Pr', 'email' => null, 'telephone' => '+261341234567']);
    MembreEquipe::factory()->create(['nom' => 'ZAFILAZA', 'equipe_accueil_id' => null, 'email' => null, 'telephone' => null]);
    $csv = $this->actingAs($this->admin)->get(route('membres-equipe.export', ['format' => 'csv']))->streamedContent();

    $this->actingAs($this->admin)->post(route('membres-equipe.import'), ['fichier' => UploadedFile::fake()->createWithContent('export.csv', $csv)], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.erreurs', [])->assertJsonPath('data.crees', 0)->assertJsonPath('data.mis_a_jour', 2);
});

it('refuses an import file without the name column', function (): void {
    $fichier = UploadedFile::fake()->createWithContent('membres.csv', "Grade;E-mail\nPr;a@b.mg");

    $this->actingAs($this->admin)->post(route('membres-equipe.import'), ['fichier' => $fichier, 'simulation' => '1'], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['fichier' => 'Nom complet']);
});

it('changes the team, function and grade of several people at once', function (): void {
    $autre = EquipeAccueil::factory()->create(['sigle' => 'EAD 5']);
    $choisis = MembreEquipe::factory()->count(2)->for($this->equipe)->membre()->create(['titre' => 'Dr', 'specialite' => 'Chimie']);
    $laisse = MembreEquipe::factory()->for($this->equipe)->membre()->create(['titre' => 'Dr']);

    $this->actingAs($this->admin)->postJson(route('membres-equipe.modifier-lot'), [
        'ids' => $choisis->pluck('id')->all(), 'equipe_accueil_id' => $autre->id, 'fonction' => 'encadrant',
    ])->assertOk()->assertJsonPath('modifies', 2)->assertJsonPath('message', "2 membres d'équipe modifiés.");

    foreach ($choisis as $membre) {
        expect($membre->refresh()->equipe_accueil_id)->toBe($autre->id)
            ->and($membre->fonction->value)->toBe('encadrant')
            ->and($membre->titre)->toBe('Dr')
            ->and($membre->specialite)->toBe('Chimie');
    }
    expect($laisse->refresh()->equipe_accueil_id)->toBe($this->equipe->id);

    $this->actingAs($this->admin)->postJson(route('membres-equipe.modifier-lot'), ['ids' => [$laisse->id], 'equipe_accueil_id' => null, 'titre' => 'Pr'])->assertOk();
    expect($laisse->refresh()->equipe_accueil_id)->toBeNull()->and($laisse->titre)->toBe('Pr')->and($laisse->fonction->value)->toBe('membre');
});

it('refuses an invalid change of several people', function (array $corps, string $champ): void {
    $membre = MembreEquipe::factory()->for($this->equipe)->membre()->create();

    $this->actingAs($this->admin)->postJson(route('membres-equipe.modifier-lot'), ['ids' => [$membre->id], ...$corps])
        ->assertUnprocessable()->assertJsonValidationErrors($champ);
    expect($membre->refresh()->fonction->value)->toBe('membre');
})->with([
    'personne' => [['ids' => [], 'fonction' => 'encadrant'], 'ids'],
    'rien à changer' => [[], 'ids'],
    'équipe inconnue' => [['equipe_accueil_id' => 9999], 'equipe_accueil_id'],
    'responsable en lot' => [['fonction' => 'responsable'], 'fonction'],
]);

it('deletes several people at once but keeps those used in a session or a reading committee', function (): void {
    [$libre, $programme, $lecteur] = MembreEquipe::factory()->count(3)->for($this->equipe)->sequence(['nom' => 'AAA'], ['nom' => 'BBB'], ['nom' => 'CCC'])->create(['titre' => 'Dr']);
    Passage::factory()->create()->intervenants()->attach($programme->id, ['role' => 'jury']);
    Doctorant::factory()->create()->commissionLecture()->attach($lecteur->id);

    $this->actingAs($this->admin)->postJson(route('membres-equipe.supprimer-lot'), ['ids' => [$libre->id, $programme->id, $lecteur->id]])
        ->assertOk()->assertJsonPath('supprimes', 1)->assertJsonPath('gardes', ['Dr BBB', 'Dr CCC']);
    expect(MembreEquipe::query()->orderBy('nom')->pluck('nom')->all())->toBe(['BBB', 'CCC']);

    $this->actingAs($this->admin)->postJson(route('membres-equipe.supprimer-lot'), ['ids' => [$programme->id]])->assertConflict();
});

it('exports only the selected people', function (): void {
    [$a, $b] = MembreEquipe::factory()->count(2)->for($this->equipe)->sequence(['nom' => 'AAA'], ['nom' => 'BBB'])->create();

    $csv = $this->actingAs($this->admin)->get(route('membres-equipe.export', ['format' => 'csv', 'ids' => [$b->id]]))->assertOk()->streamedContent();
    expect($csv)->toContain('BBB')->not->toContain('AAA');
});

it('keeps the team members directory for the school only', function (string $role): void {
    $utilisateur = User::factory()->{$role}()->create();
    $membre = MembreEquipe::factory()->for($this->equipe)->create();

    $this->actingAs($utilisateur)->getJson(route('membres-equipe.index'))->assertForbidden();
    $this->actingAs($utilisateur)->postJson(route('membres-equipe.creer'), ['nom' => 'RABE Hery', 'fonction' => 'membre'])->assertForbidden();
    $this->actingAs($utilisateur)->putJson(route('membres-equipe.update', $membre), ['nom' => 'RABE Hery', 'fonction' => 'membre'])->assertForbidden();
    $this->actingAs($utilisateur)->deleteJson(route('membres-equipe.destroy', $membre))->assertForbidden();
    $this->actingAs($utilisateur)->postJson(route('membres-equipe.modifier-lot'), ['ids' => [$membre->id], 'fonction' => 'membre'])->assertForbidden();
    $this->actingAs($utilisateur)->postJson(route('membres-equipe.supprimer-lot'), ['ids' => [$membre->id]])->assertForbidden();
    $this->actingAs($utilisateur)->post(route('membres-equipe.import'), ['fichier' => fichierMembres([])], ['Accept' => 'application/json'])->assertForbidden();
    $this->actingAs($utilisateur)->get(route('membres-equipe.export', ['format' => 'csv']))->assertForbidden();
})->with(['membreEad', 'doctorant']);

it('adds an e-mail from the list without touching the other fields, and refuses an invalid or taken address', function (): void {
    $membre = MembreEquipe::factory()->create(['equipe_accueil_id' => $this->equipe->id, 'nom' => 'RABE Hery', 'titre' => 'Pr', 'fonction' => 'encadrant', 'specialite' => 'Biochimie', 'telephone' => '+261341234567', 'email' => null]);
    MembreEquipe::factory()->create(['email' => 'prise@exemple.mg']);
    $envoyer = fn (string $email) => $this->actingAs($this->admin)->putJson(route('membres-equipe.update', $membre), ['nom' => 'RABE Hery', 'fonction' => 'encadrant', 'email' => $email]);

    $envoyer('hery@')->assertUnprocessable()->assertJsonValidationErrors('email');
    $envoyer('Prise@exemple.mg')->assertUnprocessable()->assertJsonValidationErrors('email');
    expect($membre->fresh()->email)->toBeNull();

    $envoyer(' Hery@Exemple.mg ')->assertOk()->assertJsonPath('data.email', 'hery@exemple.mg');
    expect($membre->fresh()->only(['titre', 'specialite', 'telephone', 'equipe_accueil_id']))
        ->toBe(['titre' => 'Pr', 'specialite' => 'Biochimie', 'telephone' => '+261341234567', 'equipe_accueil_id' => $this->equipe->id]);
});

it('counts the people of each team, the outsiders and those without an e-mail, whatever the filter', function (): void {
    $ead2 = EquipeAccueil::factory()->create(['sigle' => 'EAD 2']);
    $ead10 = EquipeAccueil::factory()->create(['sigle' => 'EAD 10']);
    EquipeAccueil::factory()->create(['sigle' => 'EAD 3']);
    MembreEquipe::factory()->count(2)->create(['equipe_accueil_id' => $ead2->id]);
    MembreEquipe::factory()->create(['equipe_accueil_id' => $ead10->id, 'email' => null]);
    MembreEquipe::factory()->exterieur()->create(['email' => '']);

    $reponse = $this->actingAs(superAdmin())->getJson(route('membres-equipe.index', ['equipe' => $ead2->id]))->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('compteurs.total', 4)->assertJsonPath('compteurs.sans_equipe', 1)->assertJsonPath('compteurs.sans_email', 2);

    expect(collect($reponse->json('compteurs.equipes'))->map(fn (array $e) => "{$e['sigle']}:{$e['nombre']}")->all())
        ->toBe(['EAD 1:0', 'EAD 2:2', 'EAD 3:0', 'EAD 10:1']);
});

it('counts each function and the people without an e-mail within the chosen team and search, whatever the function tab', function (): void {
    $ead2 = EquipeAccueil::factory()->create(['sigle' => 'EAD 2']);
    MembreEquipe::factory()->for($ead2)->create(['fonction' => 'responsable', 'nom' => 'RAKOTO Jean']);
    MembreEquipe::factory()->for($ead2)->count(2)->create(['fonction' => 'encadrant', 'email' => null]);
    MembreEquipe::factory()->for($this->equipe)->create(['fonction' => 'membre']);

    $this->actingAs(superAdmin())->getJson(route('membres-equipe.index', ['equipe' => $ead2->id, 'fonction' => 'encadrant']))->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('compteurs.onglets', ['tous' => 3, 'responsable' => 1, 'encadrant' => 2, 'membre' => 0, 'sans_email' => 2]);

    $this->actingAs(superAdmin())->getJson(route('membres-equipe.index', ['recherche' => 'rakoto', 'email' => 'sans']))->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('compteurs.onglets', ['tous' => 1, 'responsable' => 1, 'encadrant' => 0, 'membre' => 0, 'sans_email' => 0]);
});

it('lists the people without an e-mail address', function (): void {
    MembreEquipe::factory()->create(['nom' => 'AVEC Adresse']);
    MembreEquipe::factory()->create(['nom' => 'SANS Adresse', 'email' => null]);

    $this->actingAs(superAdmin())->getJson(route('membres-equipe.index', ['email' => 'sans']))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.nom', 'SANS Adresse');
});

it('moves one or several people to another team, or out of any team', function (): void {
    $cible = EquipeAccueil::factory()->create(['sigle' => 'EAD 5']);
    $deux = MembreEquipe::factory()->count(2)->for($this->equipe)->create(['specialite' => 'Chimie']);
    $sansEquipe = MembreEquipe::factory()->exterieur()->create();
    $deja = MembreEquipe::factory()->for($cible)->create();
    $ids = [...$deux->pluck('id'), $sansEquipe->id, $deja->id];

    $this->actingAs($this->admin)->postJson(route('membres-equipe.changer-equipe'), ['ids' => $ids, 'equipe_accueil_id' => $cible->id])->assertOk()
        ->assertJsonPath('deplaces', 3)->assertJsonPath('message', '3 personnes placées dans EAD 5. 1 y était déjà.');
    expect(MembreEquipe::query()->whereKey($ids)->pluck('equipe_accueil_id')->unique()->all())->toBe([$cible->id])
        ->and($deux->first()->refresh()->specialite)->toBe('Chimie')->and($deux->first()->fonction->value)->toBe('encadrant');

    $this->postJson(route('membres-equipe.changer-equipe'), ['ids' => [$deja->id], 'equipe_accueil_id' => null])->assertOk()
        ->assertJsonPath('message', '1 personne sans équipe d\'accueil (extérieure).');
    expect($deja->refresh()->equipe_accueil_id)->toBeNull();
});

it('does not make a team leader the leader of the new team', function (string $route): void {
    $cible = EquipeAccueil::factory()->create(['sigle' => 'EAD 5']);
    $chef = MembreEquipe::factory()->responsable()->for($this->equipe)->create(['nom' => 'RAKOTO Jean', 'titre' => 'Pr']);

    $reponse = $this->actingAs($this->admin)->postJson(route($route), ['ids' => [$chef->id], 'equipe_accueil_id' => $cible->id])->assertOk();

    expect($chef->refresh()->fonction->value)->toBe('encadrant')->and($chef->equipe_accueil_id)->toBe($cible->id);
    if ($route === 'membres-equipe.changer-equipe') {
        expect($reponse->json('avertissements'))->toBe(['Pr RAKOTO Jean n\'est plus responsable : choisissez un nouveau responsable pour EAD 1.']);
    }
})->with(['membres-equipe.changer-equipe', 'membres-equipe.modifier-lot']);

it('warns that the account of a moved person still follows the former team', function (): void {
    $cible = EquipeAccueil::factory()->create(['sigle' => 'EAD 5']);
    $compte = User::factory()->membreEad($this->equipe)->create(['email' => 'hery@exemple.mg']);
    $membre = MembreEquipe::factory()->for($this->equipe)->create(['nom' => 'HERY Paul', 'titre' => 'Dr', 'email' => 'Hery@exemple.mg']);

    $this->actingAs($this->admin)->postJson(route('membres-equipe.changer-equipe'), ['ids' => [$membre->id], 'equipe_accueil_id' => $cible->id])->assertOk()
        ->assertJsonPath('avertissements.0', 'Le compte de Dr HERY Paul voit encore les doctorants d\'EAD 1 : changez ses équipes dans « Utilisateurs ».');
    expect($compte->idsEquipesSuivies())->toBe([$this->equipe->id]);
});

it('refuses to move people without a valid team or without the right', function (): void {
    $membre = MembreEquipe::factory()->for($this->equipe)->create();
    $route = route('membres-equipe.changer-equipe');

    $this->actingAs($this->admin)->postJson($route, ['ids' => [$membre->id]])->assertUnprocessable()->assertJsonValidationErrors('equipe_accueil_id');
    $this->postJson($route, ['ids' => [$membre->id], 'equipe_accueil_id' => 9999])->assertUnprocessable()->assertJsonValidationErrors('equipe_accueil_id');
    $this->postJson($route, ['ids' => [], 'equipe_accueil_id' => $this->equipe->id])->assertUnprocessable()->assertJsonValidationErrors('ids');

    foreach ([User::factory()->membreEad($this->equipe)->create(), User::factory()->doctorant()->create()] as $compte) {
        $this->actingAs($compte)->postJson($route, ['ids' => [$membre->id], 'equipe_accueil_id' => null])->assertForbidden();
    }
    expect($membre->refresh()->equipe_accueil_id)->toBe($this->equipe->id);
});
