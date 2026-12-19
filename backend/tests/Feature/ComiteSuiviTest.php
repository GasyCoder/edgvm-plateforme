<?php

use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\User;
use App\Support\FormulaireComite;

beforeEach(function (): void {
    $this->travelTo('2026-12-19 09:00');
    $this->annee = anneeCourante();
    $this->admin = superAdmin();
    $this->doctorant = Doctorant::factory()->create(['directeur_these' => 'Pr RASOANANDRASANA Emilienne', 'co_directeur' => null, 'co_encadrant' => null]);
    Inscription::factory()->for($this->doctorant)->for($this->annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create();
    $this->enregistrer = fn (array $personnalites, ?User $compte = null) => $this->actingAs($compte ?? $this->admin)
        ->putJson(route('doctorants.comite-suivi', $this->doctorant), ['personnalites' => $personnalites]);
    $this->html = fn (): string => html_entity_decode(FormulaireComite::html(collect([FormulaireComite::de($this->doctorant->fresh())])), ENT_QUOTES);
});

it('keeps the two external members in order and prints them on the form of the year', function (): void {
    $connu = MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RAKOTO Jean', 'email' => 'rakoto@exemple.mg', 'etablissement' => null]);
    expect(FormulaireComite::de($this->doctorant)->manques())->toContain('Personnalités extérieures');

    ($this->enregistrer)([
        ['nom' => ' RABE  Hery ', 'titre' => 'Dr', 'etablissement' => "Université d'Antananarivo", 'adresse' => 'BP 566, Antananarivo 101', 'email' => 'Hery@Exemple.mg', 'telephone' => '034 12 345 67'],
        ['id' => $connu->id, 'titre' => 'Pr', 'etablissement' => 'Université de Toliara', 'email' => 'rakoto@exemple.mg'],
    ])->assertOk()->assertJsonPath('data.0.nom_avec_titre', 'Dr RABE Hery')->assertJsonPath('data.0.telephone', '+261341234567')->assertJsonPath('data.1.id', $connu->id);

    expect(MembreEquipe::query()->where('email', 'hery@exemple.mg')->sole())->equipe_accueil_id->toBeNull()->adresse->toBe('BP 566, Antananarivo 101')
        ->and($connu->fresh()->etablissement)->toBe('Université de Toliara')
        ->and(($this->html)())->toContain('RABE Hery', "Université d'Antananarivo", 'BP 566, Antananarivo 101', '034 12 345 67, hery@exemple.mg', 'RAKOTO Jean', 'Université de Toliara')
        ->and(FormulaireComite::de($this->doctorant->fresh())->manques())->toBe([]);

    /* Même comité sur le rapport de l'année suivante */
    $this->doctorant->inscriptions()->sole()->update(['niveau' => NiveauDoctorat::D2]);
    $html = ($this->html)();
    expect($html)->toContain('RAPPORT DU COMITÉ DE THÈSE')->and(strpos($html, 'Dr RABE Hery'))->toBeLessThan(strpos($html, 'Pr RAKOTO Jean'));

    /* Ordre inversé, puis une seule personne, puis plus aucune */
    $hery = MembreEquipe::query()->where('email', 'hery@exemple.mg')->value('id');
    ($this->enregistrer)([['id' => $connu->id], ['id' => $hery]])->assertOk()->assertJsonPath('data.0.id', $connu->id)->assertJsonPath('data.1.etablissement', "Université d'Antananarivo");
    ($this->enregistrer)([['id' => $hery]])->assertOk()->assertJsonCount(1, 'data');
    expect(FormulaireComite::de($this->doctorant->fresh())->manques())->toBe(['Deuxième personnalité extérieure']);
    ($this->enregistrer)([])->assertOk()->assertJsonCount(0, 'data');
});

it('keeps the proposal for first-year students only, whatever the committee', function (NiveauDoctorat $niveau, bool $derogation, string $titre): void {
    $membre = MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RAKOTO Jean', 'email' => 'rakoto@exemple.mg', 'adresse' => 'BP 566, Antananarivo 101']);
    $this->doctorant->inscriptions()->sole()->update(['niveau' => $niveau, 'est_derogation' => $derogation, 'motif_derogation' => $derogation ? 'Retard' : null]);

    /* Le rapport n'envoie que le nom et le grade : les coordonnées de la personne restent */
    ($this->enregistrer)([['id' => $membre->id, 'nom' => 'RAKOTO Jean', 'titre' => 'Pr']])->assertOk()->assertJsonPath('data.0.adresse', 'BP 566, Antananarivo 101')->assertJsonPath('data.0.email', 'rakoto@exemple.mg');
    $this->getJson(route('doctorants.show', $this->doctorant))->assertJsonPath('data.formulaire_comite', ['titre' => $titre, 'proposition' => $niveau === NiveauDoctorat::D1]);

    $html = ($this->html)();
    expect(str_contains($html, 'Composition du Comité'))->toBe($niveau === NiveauDoctorat::D1)
        ->and(str_contains($html, 'BP 566'))->toBe($niveau === NiveauDoctorat::D1)
        ->and($html)->toContain('RAKOTO Jean');
})->with([
    'D1' => [NiveauDoctorat::D1, false, 'Proposition (D1)'],
    'D2' => [NiveauDoctorat::D2, false, 'Rapport, RDV 1'],
    'D3' => [NiveauDoctorat::D3, false, 'Rapport, RDV 2'],
    'dérogation' => [NiveauDoctorat::D3, true, 'Rapport, RDV 3'],
]);

it('never creates the same person twice', function (): void {
    $parEmail = MembreEquipe::factory()->create(['titre' => 'Dr', 'nom' => 'RABE Hery', 'email' => 'rabe@exemple.mg', 'telephone' => null]);
    $parNom = MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'ZAFY Paul', 'email' => null]);

    ($this->enregistrer)([
        ['nom' => 'Autre nom', 'email' => 'rabe@exemple.mg', 'titre' => 'Pr', 'telephone' => '0341234567'],
        ['nom' => 'Professeur Paul Zafy', 'email' => 'zafy@exemple.mg'],
    ])->assertOk()->assertJsonPath('data.0.id', $parEmail->id)->assertJsonPath('data.1.id', $parNom->id);

    expect(MembreEquipe::query()->count())->toBe(2)
        ->and($parEmail->fresh())->titre->toBe('Dr')->nom->toBe('RABE Hery')->telephone->toBe('+261341234567')
        ->and($parNom->fresh()->email)->toBe('zafy@exemple.mg');
});

it('refuses a supervisor of the thesis, the same person twice and wrong values, without saving anything', function (): void {
    $directeur = MembreEquipe::factory()->create(['nom' => 'RASOANANDRASANA Emilienne']);
    $autre = MembreEquipe::factory()->create(['nom' => 'RABE Hery', 'email' => 'rabe@exemple.mg', 'etablissement' => 'Avant']);

    ($this->enregistrer)([['id' => $autre->id, 'etablissement' => 'Après'], ['id' => $directeur->id]])->assertUnprocessable()->assertJsonValidationErrors(['personnalites.1.nom' => 'encadre cette thèse']);
    ($this->enregistrer)([['id' => $autre->id], ['nom' => 'Rabe Hery']])->assertUnprocessable()->assertJsonValidationErrors(['personnalites.1.nom' => 'déjà la première']);
    ($this->enregistrer)([['id' => $directeur->id, 'email' => 'rabe@exemple.mg']])->assertUnprocessable()->assertJsonValidationErrors(['personnalites.0.email' => 'RABE Hery']);
    ($this->enregistrer)([['nom' => ' ', 'email' => 'faux', 'telephone' => '12'], ['id' => 9999]])->assertUnprocessable()
        ->assertJsonValidationErrors(['personnalites.0.nom', 'personnalites.0.email', 'personnalites.0.telephone', 'personnalites.1.id']);
    ($this->enregistrer)([['nom' => 'A'], ['nom' => 'B'], ['nom' => 'C']])->assertUnprocessable()->assertJsonValidationErrors(['personnalites' => 'au plus']);

    expect($this->doctorant->comiteSuivi()->count())->toBe(0)->and($autre->fresh()->etablissement)->toBe('Avant')->and(MembreEquipe::query()->count())->toBe(2);

    $this->doctorant->update(['statut' => StatutDoctorant::Candidat]);
    ($this->enregistrer)([['id' => $autre->id]])->assertUnprocessable();
});

it('lets the school only change the committee, and hides the contact details from the others', function (): void {
    $membre = MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RAKOTO Jean', 'email' => 'rakoto@exemple.mg', 'etablissement' => 'Université de Toliara']);
    $this->doctorant->comiteSuivi()->attach($membre->id, ['ordre' => 1]);
    $equipe = User::factory()->membreEad($this->doctorant->equipeAccueil)->create();

    foreach ([$this->doctorant->user, $equipe] as $compte) {
        ($this->enregistrer)([], $compte)->assertForbidden();
        $this->actingAs($compte)->getJson(route('doctorants.show', $this->doctorant))->assertOk()
            ->assertJsonPath('data.comite_suivi', [['nom_avec_titre' => 'Pr RAKOTO Jean', 'etablissement' => 'Université de Toliara']]);
    }
    ($this->enregistrer)([], Doctorant::factory()->create()->user)->assertForbidden();
    $this->actingAs($this->admin)->getJson(route('doctorants.show', $this->doctorant))->assertJsonPath('data.comite_suivi.0.email', 'rakoto@exemple.mg');
    $this->getJson(route('formulaires-comite.index'))->assertJsonPath('data.0.comite_suivi.0.id', $membre->id);
});

it('keeps a member of a committee in the directory', function (): void {
    $membre = MembreEquipe::factory()->create(['titre' => 'Pr', 'nom' => 'RAKOTO Jean']);
    $this->doctorant->comiteSuivi()->attach($membre->id, ['ordre' => 1]);

    $this->actingAs($this->admin)->deleteJson(route('membres-equipe.destroy', $membre))->assertConflict();
    $this->actingAs($this->admin)->postJson(route('membres-equipe.supprimer-lot'), ['ids' => [$membre->id]])->assertConflict();
    expect($membre->fresh())->not->toBeNull();
});

it('keeps two pages and four pages with the longest external members', function (): void {
    $long = fn (string $nom): array => ['nom' => $nom, 'titre' => 'Maître de conférences habilité à diriger des recherches', 'etablissement' => str_repeat("Institut supérieur des sciences de l'environnement ", 3),
        'adresse' => str_repeat('Lot 123 bis Ambondrona, Mahajanga 401, ', 4), 'email' => 'une.adresse.vraiment.tres.longue.'.mb_strtolower(substr($nom, 0, 3)).'@institut-superieur-environnement.mg', 'telephone' => '0341234567'];
    ($this->enregistrer)([$long('RAZAFINDRAMAROLAHY Emilienne Jeannine Fanjaniaina'), $long('ANDRIANTSIMAHAVANDY Abel Christophe Heritiana')])->assertOk();

    foreach ([NiveauDoctorat::D1, NiveauDoctorat::D2] as $niveau) {
        $this->doctorant->inscriptions()->sole()->update(['niveau' => $niveau]);
        $formulaire = FormulaireComite::de($this->doctorant->fresh());
        expect(preg_match_all('#/Type\s*/Page\b#', FormulaireComite::pdf(collect([$formulaire]))))->toBe($formulaire->type()->pages());
    }
});
