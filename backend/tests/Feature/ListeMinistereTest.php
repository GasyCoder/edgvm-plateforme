<?php

use App\Enums\CodeRedoublement;
use App\Enums\NiveauDoctorat;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\User;

/**
 * Télécharge la liste du Ministère et la lit : nom de feuille => [référence de cellule => valeur].
 *
 * @return array<string, array<string, string>>
 */
function lireListeMinistere(AnneeUniversitaire $annee): array
{
    $reponse = test()->actingAs(superAdmin())->get(route('doctorants.export-ministere', ['annee' => $annee->id]))->assertOk();
    expect($reponse->headers->get('content-disposition'))->toContain("liste-ministere-{$annee->libelle}.xlsx");

    $chemin = tempnam(sys_get_temp_dir(), 'test');
    file_put_contents($chemin, $reponse->streamedContent());
    $archive = new ZipArchive;
    $archive->open($chemin);
    $classeur = simplexml_load_string($archive->getFromName('xl/workbook.xml'));
    $feuilles = [];
    $rang = 1;
    foreach ($classeur->sheets->sheet as $declaration) {
        $xml = simplexml_load_string($archive->getFromName("xl/worksheets/sheet{$rang}.xml"));
        $cellules = [];
        foreach ($xml->sheetData->row as $ligne) {
            foreach ($ligne->c as $cellule) {
                $cellules[(string) $cellule['r']] = isset($cellule->is) ? (string) $cellule->is->t : (string) $cellule->v;
            }
        }
        $feuilles[(string) $declaration['name']] = $cellules;
        $rang++;
    }
    $archive->close();
    unlink($chemin);

    return $feuilles;
}

it('exports one sheet per level and team with the canevas layout', function (): void {
    $annee = anneeCourante();
    $equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 1', 'nom' => 'Biotechnologie Analytique']);
    $premier = Doctorant::factory()->dansEquipe($equipe)->create([
        'nom' => 'Rabe', 'prenoms' => 'Fanja', 'genre' => 'F', 'date_naissance' => '1990-03-25', 'nom_mere' => 'MARI',
        'numero_piece' => '303 011 015 515', 'piece_delivree_le' => '2009-02-25', 'piece_delivree_a' => 'Maroantsetra', 'nationalite' => 'Malagasy',
        'bac_annee' => 2009, 'bac_serie' => 'D', 'est_boursier' => false, 'taux_bourse' => 0, 'adresse' => 'Lot 58',
    ]);
    $second = Doctorant::factory()->dansEquipe($equipe)->create(['nom' => 'Andria', 'est_boursier' => true, 'taux_bourse' => 25]);
    $troisieme = Doctorant::factory()->dansEquipe($equipe)->create(['nom' => 'Soa']);
    Inscription::factory()->for($premier)->for($annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create(['code_redoublement' => CodeRedoublement::Nouveau]);
    Inscription::factory()->for($second)->for($annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D1)->create(['code_redoublement' => CodeRedoublement::Redoublant]);
    Inscription::factory()->for($troisieme)->for($annee, 'anneeUniversitaire')->niveau(NiveauDoctorat::D3)->create();

    $feuilles = lireListeMinistere($annee);

    expect(array_keys($feuilles))->toBe(['D1 - EAD 1', 'D3 - EAD 1']);
    $d1 = $feuilles['D1 - EAD 1'];
    expect($d1['B4'])->toBe("LISTE DES ÉTUDIANTS AU TITRE DE L'ANNEE {$annee->libelle}")
        ->and($d1['B10'])->toBe('Parcours :')
        ->and($d1['C10'])->toBe('Biotechnologie Analytique')
        ->and($d1['C12'])->toBe('S11 et S12')
        ->and($d1['B14'])->toBe('NOM')
        ->and($d1['T14'])->toBe('ADRESSE MAIL')
        ->and($d1['C15'])->toBe('[ 1 ]')
        /* Ordre alphabétique : ANDRIA puis RABE */
        ->and($d1['B16'])->toBe('ANDRIA')
        ->and($d1['M16'])->toBe('R (Redoublant)')
        ->and($d1['N16'])->toBe('OUI')
        ->and($d1['O16'])->toBe('0.25')
        ->and($d1['A17'])->toBe('RABE Fanja')
        ->and($d1['C17'])->toBe('Fanja')
        ->and($d1['D17'])->toBe('F')
        ->and($d1['E17'])->toBe('25/03/1990')
        ->and($d1['F17'])->toBe('MARI')
        ->and($d1['G17'])->toBe('303 011 015 515')
        ->and($d1['H17'])->toBe('25/02/2009')
        ->and($d1['I17'])->toBe('Maroantsetra')
        ->and($d1['J17'])->toBe('Malagasy')
        ->and($d1['K17'])->toBe('2009')
        ->and($d1['L17'])->toBe('D')
        ->and($d1['M17'])->toBe('N (Nouveau)')
        ->and($d1['N17'])->toBe('NON')
        ->and($d1['O17'])->toBe('0')
        ->and($d1['R17'])->toBe('Lot 58')
        ->and($d1['T17'])->toBe($premier->user->email)
        ->and($feuilles['D3 - EAD 1']['C12'])->toBe('S15 et S16');
});

it('exports an empty year as a single sheet', function (): void {
    $feuilles = lireListeMinistere(anneeCourante());

    expect(array_keys($feuilles))->toBe(['Aucun doctorant']);
});

it('leaves candidates and other years out', function (): void {
    $annee = anneeCourante();
    $equipe = EquipeAccueil::factory()->create(['sigle' => 'EAD 2']);
    $candidat = Doctorant::factory()->dansEquipe($equipe)->create(['nom' => 'Candidat', 'statut' => 'candidat']);
    Inscription::factory()->for($candidat)->for($annee, 'anneeUniversitaire')->create();
    $ancien = Doctorant::factory()->dansEquipe($equipe)->create(['nom' => 'Ancien']);
    Inscription::factory()->for($ancien)->for(AnneeUniversitaire::factory()->rentree(2020), 'anneeUniversitaire')->create();

    expect(array_keys(lireListeMinistere($annee)))->toBe(['Aucun doctorant']);
});

it('forbids the export to a student and to a team member', function (): void {
    $annee = anneeCourante();
    $doctorant = Doctorant::factory()->create();

    $this->actingAs($doctorant->user)->get(route('doctorants.export-ministere', ['annee' => $annee->id]))->assertForbidden();
    $this->actingAs(User::factory()->membreEad($doctorant->equipeAccueil)->create())->get(route('doctorants.export-ministere', ['annee' => $annee->id]))->assertForbidden();
});

it('writes the Ministry settings in the header', function (): void {
    $annee = anneeCourante();
    $doctorant = Doctorant::factory()->create();
    Inscription::factory()->for($doctorant)->for($annee, 'anneeUniversitaire')->create();
    $reglages = collect($this->actingAs(superAdmin())->getJson(route('reglages-application.show'))->assertOk()->json('data'))->except('logos')->all();

    $this->postJson(route('reglages-application.update'), [...$reglages, 'ministere_domaine' => '(STECH) Science et Technologie', 'ministere_localisation' => 'Mahajanga Be'])
        ->assertOk();

    $feuille = collect(lireListeMinistere($annee))->first();
    expect($feuille['C8'])->toBe('(STECH) Science et Technologie')
        ->and($feuille['C6'])->toBe('Mahajanga Be')
        ->and($feuille['C9'])->toBe('Génie du Vivant et Modelisation');
});
