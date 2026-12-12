<?php

use App\Enums\RoleIntervenant;
use App\Enums\StatutSeance;
use App\Enums\TypeSeance;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Support\AvisSoutenance;

beforeEach(function (): void {
    $this->equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1', 'nom' => 'Biotechnologie Analytique']);
    $this->admin = superAdmin();
});

/**
 * Soutenance complète, publiée, avec le jury d'un avis réel.
 *
 * @param  array<string, mixed>  $seance
 * @param  array<string, mixed>  $doctorant
 */
function soutenancePrete(array $seance = [], array $doctorant = []): Passage
{
    $s = Seance::factory()->soutenance()->create(['date' => '2026-12-20', 'heure_debut' => '14:30', 'lieu' => 'Salle de conférence Kakal', 'statut' => StatutSeance::Publiee, ...$seance]);
    $d = Doctorant::factory()->dansEquipe(test()->equipe)->create([
        'nom' => 'RAVELOSON', 'prenoms' => 'Rood', 'genre' => 'M', 'sujet_these' => 'Modèle de traitement des déchets & effluents',
        'directeur_these' => null, 'co_directeur' => null, 'co_encadrant' => null, ...$doctorant,
    ]);
    $passage = Passage::factory()->for($s)->for($d)->entre('2026-12-20 14:30', '2026-12-20 17:30')->create(['specialite' => 'Environnement et Déchets']);
    jure($passage, 'RANDRIA Blanchard', RoleIntervenant::President);
    jure($passage, 'RAVONINJATOVO Achille', RoleIntervenant::RapporteurInterne, ['etablissement' => 'CNRE Antananarivo']);
    jure($passage, 'RANARIJAONA Hery', RoleIntervenant::RapporteurExterne);
    jure($passage, 'RASOANANDRASANA Emilienne', RoleIntervenant::Directeur);

    return $passage->fresh();
}

function pagesPdf(string $pdf): int
{
    return (int) preg_match_all('#/Type\s*/Page\b(?!s)#', $pdf);
}

/**
 * @param  array<string, mixed>  $valeurs
 */
function jure(Passage $passage, string $nom, RoleIntervenant $role, array $valeurs = []): MembreEquipe
{
    $membre = MembreEquipe::factory()->create(['nom' => $nom, 'titre' => 'Professeur Titulaire', 'etablissement' => 'Université de Mahajanga', ...$valeurs]);
    $passage->intervenants()->attach($membre, ['role' => $role->value]);

    return $membre;
}

it('prints everything the public needs to attend the defence', function (): void {
    $passage = soutenancePrete();
    jure($passage, 'RASOLONJATOVO Martial', RoleIntervenant::CoEncadrant, ['titre' => 'Maître de conférences', 'email' => 'martial@exemple.mg']);

    $html = html_entity_decode(AvisSoutenance::html(collect([$passage->fresh()]), signature: true), ENT_QUOTES);

    expect($html)->toContain("AVIS DE SOUTENANCE D'UNE THÈSE DE DOCTORAT")->toContain('Mr. RAVELOSON Rood,')->toContain('MODÈLE DE TRAITEMENT DES DÉCHETS & EFFLUENTS')
        ->toContain('aura lieu le 20 décembre 2026 à 14h30 à la Salle de conférence Kakal')->toContain('en « Génie du Vivant et Modélisation »')
        ->toContain('Biotechnologie Analytique')->toContain('Environnement et Déchets')->toContain('Devant le jury composé de :')
        ->toContain('Rapporteur interne')->toContain('RAVONINJATOVO Achille')->toContain('CNRE Antananarivo')
        ->toContain('Rapporteur externe')->toContain('Directeur de Thèse')->toContain('Co-Encadrant')->toContain('Maître de conférences')
        ->not->toContain('PROVISOIRE')->not->toContain('martial@exemple.mg')->not->toContain($passage->doctorant->matricule);
});

it('gives one PDF for one doctoral student or for several', function (): void {
    $un = soutenancePrete();
    $deux = soutenancePrete(['date' => '2026-12-21'], ['nom' => 'RAKOTOTIALAZA', 'prenoms' => 'Henri']);

    $seul = $this->actingAs($this->admin)->get(route('soutenances.avis-pdf', ['passages' => [$un->id]]))->assertOk();
    expect($seul->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($seul->headers->get('Content-Disposition'))->toContain('avis-soutenance-raveloson-rood.pdf')
        ->and($seul->getContent())->toStartWith('%PDF')
        ->and(pagesPdf($seul->getContent()))->toBe(1);

    $lot = $this->get(route('soutenances.avis-pdf', ['passages' => [$un->id, $deux->id]]))->assertOk();
    expect($lot->headers->get('Content-Disposition'))->toContain('avis-de-soutenance-2.pdf')
        ->and(pagesPdf($lot->getContent()))->toBe(2);
});

it('fits a long title and a full jury on one page', function (): void {
    $passage = soutenancePrete(doctorant: ['sujet_these' => mb_strtoupper(str_repeat('Diversification des potentialités des ressources halieutiques ', 8))]);
    foreach (['ROUKIA Aa', 'RAMILAVONJY Bb', 'RAZAFIMAHEFA Cc'] as $nom) {
        jure($passage, $nom, RoleIntervenant::Examinateur);
    }
    jure($passage, 'PAMPHILE Mananjara', RoleIntervenant::CoDirecteur);
    jure($passage, 'RAMIANDRISOA Lucien', RoleIntervenant::CoEncadrant);

    expect(pagesPdf(AvisSoutenance::pdf(collect([$passage->fresh()]), signature: true)))->toBe(1);
});

it('takes the supervisors of the file when they are not in the jury, without naming anyone twice', function (): void {
    $passage = soutenancePrete(doctorant: ['co_directeur' => 'Docteur FAHARANO Marcel', 'co_encadrant' => 'Pr RANARIJAONA Hery']);

    $jury = collect(AvisSoutenance::jury($passage));

    expect($jury->firstWhere('nom', 'FAHARANO Marcel'))->toBe(['role' => 'Co-Directeur', 'nom' => 'FAHARANO Marcel', 'qualite' => 'Docteur'])
        ->and($jury->filter(fn (array $m) => str_contains($m['nom'], 'RANARIJAONA')))->toHaveCount(1);
});

it('keeps the official order of the jury, and completes a supervisor known as a team member', function (): void {
    $passage = soutenancePrete(doctorant: ['directeur_these' => 'Professeur RASOANARIVO Rivoharinala']);
    $passage->intervenants()->wherePivot('role', 'directeur')->detach();
    MembreEquipe::factory()->create(['nom' => 'RASOANARIVO Rivoharinala', 'titre' => 'Professeur Titulaire Émérite', 'etablissement' => 'Université de Mahajanga']);
    jure($passage, 'RANDRIANARIVELO Luc', RoleIntervenant::CoDirecteur);

    $jury = collect(AvisSoutenance::jury($passage->fresh()));

    expect($jury->pluck('role')->all())->toBe(['Président', 'Rapporteur interne', 'Rapporteur externe', 'Directeur de Thèse', 'Co-Directeur'])
        ->and($jury[3])->toBe(['role' => 'Directeur de Thèse', 'nom' => 'RASOANARIVO Rivoharinala', 'qualite' => 'Professeur Titulaire Émérite, Université de Mahajanga']);
});

it('refuses an incomplete notice and says what is missing', function (): void {
    $passage = soutenancePrete(['lieu' => null], ['sujet_these' => null]);
    $passage->intervenants()->wherePivot('role', 'president')->detach();

    expect(AvisSoutenance::manques($passage->fresh()))->toBe(['Titre de la thèse', 'Lieu', 'Président du jury']);
    $this->actingAs($this->admin)->getJson(route('soutenances.avis-pdf', ['passages' => [$passage->id]]))->assertUnprocessable()
        ->assertJsonPath('message', 'Avis incomplet pour RAVELOSON Rood : titre de la thèse, lieu, président du jury.');
});

it('refuses a cancelled defence, another kind of session and an empty list', function (): void {
    $annulee = soutenancePrete(['statut' => StatutSeance::Annulee]);
    $seminaire = Passage::factory()->for(Seance::factory()->create(['type' => TypeSeance::Seminaire]))->create();

    $this->actingAs($this->admin);
    $this->getJson(route('soutenances.avis-pdf', ['passages' => [$annulee->id]]))->assertUnprocessable();
    $this->getJson(route('soutenances.avis-pdf', ['passages' => [$seminaire->id]]))->assertUnprocessable();
    $this->getJson(route('soutenances.avis-pdf'))->assertUnprocessable();
});

it('marks the notice as provisional and leaves it unsigned until the defence is confirmed', function (): void {
    $passage = soutenancePrete(['statut' => StatutSeance::Brouillon]);
    expect(AvisSoutenance::html(collect([$passage]), signature: true))->toContain('PROVISOIRE')->not->toContain('class="signature-image"');

    $passage->seance->update(['annoncee_le' => now()]);
    expect(AvisSoutenance::html(collect([$passage->fresh()]), signature: true))->not->toContain('PROVISOIRE');
});

it('is reserved to the school', function (): void {
    $passage = soutenancePrete();

    foreach ([$passage->doctorant->user, User::factory()->membreEad($this->equipe)->create()] as $compte) {
        $this->actingAs($compte)->getJson(route('soutenances.avis-pdf', ['passages' => [$passage->id]]))->assertForbidden();
        $this->actingAs($compte)->getJson(route('soutenances.avis'))->assertForbidden();
    }
});

it('lists the defences with what each notice lacks', function (): void {
    $complete = soutenancePrete();
    $incomplete = soutenancePrete(['date' => '2026-12-22', 'lieu' => null]);
    soutenancePrete(['statut' => StatutSeance::Annulee]);

    $reponse = $this->actingAs($this->admin)->getJson(route('soutenances.avis'))->assertOk()->assertJsonCount(2, 'data');
    $lignes = collect($reponse->json('data'))->keyBy('id');
    expect($lignes[$complete->id]['manques'])->toBe([])->and($lignes[$incomplete->id]['manques'])->toBe(['Lieu']);

    $this->getJson(route('soutenances.avis', ['seance' => $complete->seance_id]))->assertOk()->assertJsonCount(1, 'data');
});

it('lets anyone check a notice with its QR code and tells when the defence has changed', function (): void {
    $passage = soutenancePrete();
    $adresse = parse_url(AvisSoutenance::adresseVerification($passage));
    $lien = $adresse['path'].'?'.$adresse['query'];

    $this->get($lien)->assertOk()->assertSee('Avis authentique et à jour')->assertSee('RAVELOSON Rood')->assertSee('14h30');

    $passage->seance->update(['lieu' => 'Amphithéâtre B']);
    $this->get($lien)->assertOk()->assertSee('Avis modifié')->assertSee('Amphithéâtre B');

    $passage->seance->update(['statut' => StatutSeance::Annulee]);
    $this->get($lien)->assertOk()->assertSee('Soutenance annulée');

    $this->get('/verifier/soutenance/'.str_repeat('x', 24).'/'.$passage->id)->assertNotFound();
});

it('keeps the speciality typed for a defence', function (): void {
    $passage = soutenancePrete();

    $this->actingAs($this->admin)->putJson(route('passages.update', $passage), ['heure_debut' => '14:30', 'duree' => 180, 'sujet' => null, 'specialite' => 'Biologie marine'])->assertOk()
        ->assertJsonPath('data.passages.0.specialite', 'Biologie marine');
});
