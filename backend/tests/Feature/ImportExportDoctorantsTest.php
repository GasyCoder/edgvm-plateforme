<?php

use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\FraisDoctorant;
use App\Models\Inscription;
use App\Models\User;
use App\Notifications\InvitationPlateforme;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;

function fichierCsv(string $contenu): UploadedFile
{
    return UploadedFile::fake()->createWithContent('doctorants.csv', $contenu);
}

beforeEach(function (): void {
    EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    EquipeAccueil::factory()->create(['sigle' => 'EAD 2']);
});

it('exports the filtered list as an Excel friendly CSV', function (): void {
    $annee = anneeCourante();
    $equipe = EquipeAccueil::query()->where('sigle', 'EAD 2')->sole();
    $doctorant = Doctorant::factory()->dansEquipe($equipe)->create(['nom' => 'Rabe', 'prenoms' => 'Fanja', 'date_naissance' => '1991-04-02']);
    Inscription::factory()->for($doctorant)->for($annee, 'anneeUniversitaire')->create();
    FraisDoctorant::factory()->for($doctorant)->create(['montant' => 1_200_000, 'montant_paye' => 200_000]);
    Doctorant::factory()->create(['nom' => 'Autre']);

    $reponse = $this->actingAs(superAdmin())->get(route('doctorants.export', ['equipe' => $equipe->id]))->assertOk();
    $contenu = $reponse->streamedContent();

    expect($reponse->headers->get('content-disposition'))->toContain('doctorants-edgvm-')
        ->and($contenu)->toStartWith("\xEF\xBB\xBFMatricule;Nom;Prénoms")
        ->and($contenu)->toContain('RABE;Fanja')
        ->and($contenu)->toContain('02/04/1991')
        ->and($contenu)->toContain(';D1;Validée;1200000;200000;1000000;Partiel')
        ->and($contenu)->not->toContain('AUTRE');
});

it('exports only the selected students', function (): void {
    $choisi = Doctorant::factory()->create(['nom' => 'Choisi']);
    Doctorant::factory()->create(['nom' => 'Ignore']);

    $contenu = $this->actingAs(superAdmin())->get(route('doctorants.export', ['ids' => [$choisi->uuid]]))->streamedContent();

    expect($contenu)->toContain('CHOISI')->not->toContain('IGNORE');
});

it('gives team members an export without personal data or fees', function (): void {
    $equipe = EquipeAccueil::query()->where('sigle', 'EAD 1')->sole();
    Doctorant::factory()->dansEquipe($equipe)->create(['nom' => 'Sien', 'date_naissance' => '1990-01-01']);
    Doctorant::factory()->create(['nom' => 'Pas_le_sien']);

    $contenu = $this->actingAs(User::factory()->membreEad($equipe)->create())->get(route('doctorants.export'))->streamedContent();

    expect($contenu)->toContain('SIEN')->not->toContain('PAS_LE_SIEN')->not->toContain('Date de naissance')->not->toContain('Droits');
    $this->actingAs(Doctorant::factory()->create()->user)->get(route('doctorants.export'))->assertForbidden();
});

it('provides an import template that the import accepts as is', function (): void {
    anneeCourante();
    $admin = superAdmin();
    $modele = $this->actingAs($admin)->get(route('doctorants.modele-import'))->assertOk()->streamedContent();

    $this->actingAs($admin)->post(route('doctorants.import'), ['fichier' => fichierCsv($modele), 'simulation' => true])
        ->assertOk()
        ->assertJsonPath('data.valides', 1)
        ->assertJsonPath('data.erreurs', []);
});

it('simulates an import without saving anything, then imports the valid lines', function (): void {
    Notification::fake();
    anneeCourante();
    tarifsInscription();
    Doctorant::factory()->for(User::factory()->doctorant()->state(['email' => 'deja@edgvm.mg']))->create();
    $csv = "Nom;Prénoms;Sexe;Né le;E-mail;Téléphone;EAD;Niveau;Droits (Ar)\n"
        ."Rasoa;Mialy;Femme;05/06/1992;Mialy@Exemple.mg;034 11 222 33;ead1;D2;1 500 000\n"
        ."Bema;Paul;M;1990-13-45;paul@exemple.mg;;EAD 9;D1;0\n"
        ."Doublon;;M;;deja@edgvm.mg;;EAD 2;;\n"
        ."Copie;;F;;mialy@exemple.mg;;EAD 2;;\n"
        .";;;;;;;;\n";
    $admin = superAdmin();

    $simulation = $this->actingAs($admin)->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'simulation' => true])
        ->assertOk()
        ->assertJsonPath('data.total', 4)
        ->assertJsonPath('data.valides', 1)
        ->assertJsonPath('data.crees', 0)
        ->assertJsonPath('data.apercu.0.libelle', 'RASOA Mialy')
        ->json('data.erreurs');

    expect(collect($simulation)->pluck('ligne')->all())->toBe([3, 4, 5])
        ->and($simulation[0]['erreurs'])->toBe([
            'Date de naissance illisible : « 1990-13-45 » (format attendu : 25/03/1990).',
            "Équipe d'accueil inconnue : « EAD 9 ».",
        ])
        ->and($simulation[1]['erreurs'])->toContain('Cette adresse e-mail est déjà utilisée par un autre compte.')
        ->and($simulation[2]['erreurs'])->toContain('Adresse e-mail déjà présent ligne 2 du fichier.')
        ->and(Doctorant::query()->count())->toBe(1);

    $this->actingAs($admin)->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'envoyer_invitation' => true])
        ->assertOk()
        ->assertJsonPath('data.crees', 1);

    $importe = Doctorant::query()->where('nom', 'Rasoa')->sole();
    expect($importe)->genre->toBe('F')
        ->and($importe->date_naissance->toDateString())->toBe('1992-06-05')
        ->and($importe->user->email)->toBe('mialy@exemple.mg')
        ->and($importe->user->telephone)->toBe('+261341122233')
        ->and($importe->equipeAccueil->sigle)->toBe('EAD 1')
        ->and($importe->inscriptions()->sole()->niveau->value)->toBe('D2')
        ->and($importe->frais()->sole()->montant)->toBe(1_200_000);
    Notification::assertSentTo($importe->user, InvitationPlateforme::class);
});

it('reads files saved by Excel with commas and Windows encoding', function (): void {
    $csv = mb_convert_encoding("Nom,Prénoms,E-mail,Équipe\nRakoto,Hérilala,heri@exemple.mg,EAD 2\n", 'Windows-1252', 'UTF-8');

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'simulation' => true])
        ->assertOk()
        ->assertJsonPath('data.valides', 1)
        ->assertJsonPath('data.apercu.0.libelle', 'RAKOTO Hérilala');
});

it('rejects a file without the required columns or with no lines', function (string $csv, string $message): void {
    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'simulation' => true], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.fichier.0', $message);
})->with([
    'sans e-mail' => ["Nom;Équipe\nRabe;EAD 1\n", "Colonne obligatoire absente : « email ». Partez du modèle d'import."],
    'vide' => ["Nom;E-mail;Équipe\n", 'Le fichier est vide ou ne contient que la ligne des titres.'],
]);

it('reserves the import to the school', function (): void {
    $this->actingAs(User::factory()->membreEad()->create())
        ->post(route('doctorants.import'), ['fichier' => fichierCsv("Nom;E-mail;Équipe\nA;a@b.mg;EAD 1\n")], ['Accept' => 'application/json'])
        ->assertForbidden();
});

it('exports the filtered list as a real Excel workbook with numeric amounts', function (): void {
    $partiel = Doctorant::factory()->create(['nom' => 'Rabe & fils']);
    FraisDoctorant::factory()->for($partiel)->create(['montant' => 700_000, 'montant_paye' => 300_000]);
    $aPayer = Doctorant::factory()->create(['nom' => 'Ignore']);
    FraisDoctorant::factory()->for($aPayer)->create(['montant' => 700_000]);

    $reponse = $this->actingAs(superAdmin())->get(route('doctorants.export-excel', ['paiement' => 'partiel']))->assertOk();
    $chemin = tempnam(sys_get_temp_dir(), 'test');
    file_put_contents($chemin, $reponse->streamedContent());
    $archive = new ZipArchive;
    $archive->open($chemin);
    $feuille = $archive->getFromName('xl/worksheets/sheet1.xml');
    $classeur = $archive->getFromName('xl/workbook.xml');
    $archive->close();
    unlink($chemin);

    expect($reponse->headers->get('content-disposition'))->toContain('.xlsx')
        ->and($reponse->headers->get('content-type'))->toContain('spreadsheetml')
        ->and($classeur)->toContain('name="Doctorants"')
        ->and($feuille)->toContain('RABE &amp; FILS')
        ->and($feuille)->toContain('<v>700000</v>')
        ->and($feuille)->toContain('<v>400000</v>')
        ->and($feuille)->toContain('Partiel')
        ->and($feuille)->not->toContain('IGNORE')
        ->and(simplexml_load_string($feuille))->not->toBeFalse();

    $this->actingAs(Doctorant::factory()->create()->user)->get(route('doctorants.export-excel'))->assertForbidden();
});

it('reads the scholarship column of an import and writes it in the export', function (): void {
    Notification::fake();
    $csv = "Nom;E-mail;Équipe;Boursier\n"
        ."Rasoa;rasoa@exemple.mg;EAD 1;Oui\n"
        ."Bema;bema@exemple.mg;EAD 1;non\n"
        ."Kely;kely@exemple.mg;EAD 1;peut-être\n";
    $admin = superAdmin();

    $this->actingAs($admin)->post(route('doctorants.import'), ['fichier' => fichierCsv($csv)])->assertOk()->assertJsonPath('data.valides', 2);

    expect(Doctorant::query()->where('nom', 'Rasoa')->sole()->est_boursier)->toBeTrue()
        ->and(Doctorant::query()->where('nom', 'Bema')->sole()->est_boursier)->toBeFalse();
    expect($this->actingAs($admin)->get(route('doctorants.export', ['boursier' => 1]))->streamedContent())
        ->toContain(';Boursier;')->toContain('RASOA')->not->toContain('BEMA');
});

it('imports a past year list on that year, without creating fees', function (): void {
    Notification::fake();
    anneeCourante();
    tarifsInscription();
    $passee = AnneeUniversitaire::factory()->rentree(2025)->create();
    $csv = "Nom;Prénoms;E-mail;Équipe;Niveau\nRasoa;Mialy;mialy@exemple.mg;EAD 1;D2\nBema;Paul;paul@exemple.mg;EAD 2;D3\n";

    $this->actingAs(superAdmin())->post(route('doctorants.import'), [
        'fichier' => fichierCsv($csv), 'annee_universitaire_id' => $passee->id, 'sans_frais' => true, 'envoyer_invitation' => false,
    ])->assertOk()->assertJsonPath('data.crees', 2);

    expect(Inscription::query()->pluck('annee_universitaire_id')->unique()->all())->toBe([$passee->id])
        ->and(Inscription::query()->where('niveau', 'D3')->exists())->toBeTrue()
        ->and(FraisDoctorant::query()->count())->toBe(0);
    Notification::assertNothingSent();

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'annee_universitaire_id' => 999])
        ->assertJsonValidationErrors(['annee_universitaire_id']);
});

it('still creates the fees of the current year by default', function (): void {
    anneeCourante();
    tarifsInscription();

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv("Nom;E-mail;Équipe;Niveau\nRasoa;mialy@exemple.mg;EAD 1;D1\n"), 'envoyer_invitation' => false])
        ->assertOk()->assertJsonPath('data.crees', 1);

    expect(FraisDoctorant::query()->count())->toBeGreaterThan(0);
});

it('marks a student imported in D2 or D3 as a re-enrolment', function (): void {
    anneeCourante();
    $csv = "Nom;E-mail;Équipe;Niveau\nPremier;un@exemple.mg;EAD 1;D1\nAncien;deux@exemple.mg;EAD 1;D3\n";

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'envoyer_invitation' => false])->assertOk();

    expect(Inscription::query()->where('niveau', 'D1')->sole()->type->value)->toBe('premiere')
        ->and(Inscription::query()->where('niveau', 'D3')->sole()->type->value)->toBe('reinscription');
});

it('completes existing files found by e-mail, only with the filled columns', function (): void {
    $doctorant = Doctorant::factory()->create(['matricule' => '005-26', 'sujet_these' => null, 'lieu_naissance' => 'Ancien lieu']);
    $doctorant->user->update(['email' => 'mialy@exemple.mg']);
    $csv = "Nom;E-mail;Matricule;Sujet de thèse;Directeur de thèse;Co-directeur;Lieu de naissance\n"
        ."Rasoa;MIALY@exemple.mg;025-18;Étude des sols;Professeur RABE;Docteur SOA;\n"
        ."Inconnu;personne@exemple.mg;;Sujet;;;\n";

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'mise_a_jour' => true, 'simulation' => true])
        ->assertOk()
        ->assertJsonPath('data.valides', 1)
        ->assertJsonPath('data.crees', 0)
        ->assertJsonPath('data.erreurs', [])
        ->assertJsonPath('data.introuvables.0.libelle', 'INCONNU');
    expect($doctorant->fresh()->matricule)->toBe('005-26');

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'mise_a_jour' => true])
        ->assertOk()->assertJsonPath('data.crees', 1);

    expect($doctorant->fresh())
        ->matricule->toBe('025-18')
        ->sujet_these->toBe('ÉTUDE DES SOLS')
        ->directeur_these->toBe('Professeur RABE')
        ->co_directeur->toBe('Docteur SOA')
        ->lieu_naissance->toBe('Ancien lieu')
        ->and(Doctorant::query()->count())->toBe(1);
});

it('lets two files of the update swap their numbers but refuses a number held by another file', function (): void {
    $premier = Doctorant::factory()->create(['matricule' => '001-26']);
    $second = Doctorant::factory()->create(['matricule' => '002-26']);
    $tiers = Doctorant::factory()->create(['matricule' => '003-26']);
    $refuse = Doctorant::factory()->create(['matricule' => '004-26']);
    $csv = "E-mail;Matricule\n{$premier->user->email};002-26\n{$second->user->email};001-26\n{$refuse->user->email};003-26\n";

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'mise_a_jour' => true])
        ->assertOk()
        ->assertJsonPath('data.crees', 2)
        ->assertJsonPath('data.erreurs.0.erreurs.0', 'Ce matricule est déjà attribué à un autre dossier.');

    expect($premier->fresh()->matricule)->toBe('002-26')
        ->and($second->fresh()->matricule)->toBe('001-26')
        ->and($tiers->fresh()->matricule)->toBe('003-26')
        ->and($refuse->fresh()->matricule)->toBe('004-26');
});

it('rejects an update file without e-mail or without any column to update', function (string $csv, string $message): void {
    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'mise_a_jour' => true])
        ->assertUnprocessable()
        ->assertJsonPath('errors.fichier.0', $message);
})->with([
    'sans e-mail' => ["Nom;Sujet de thèse\nRasoa;Sujet\n", 'Colonne obligatoire absente : « email ». Les dossiers sont retrouvés par leur e-mail.'],
    'rien à mettre à jour' => ["Nom;E-mail\nRasoa;mialy@exemple.mg\n", 'Aucune colonne à mettre à jour : Matricule, Lieu de naissance, Sujet de thèse, Directeur de thèse, Co-directeur, Co-encadrant, Diplôme, Université de délivrance ou une colonne du canevas (mère, délivrance, bac, redoublement, bourse).'],
]);

it('reserves the update import to the school', function (): void {
    $doctorant = Doctorant::factory()->create();
    $csv = "E-mail;Sujet de thèse\n{$doctorant->user->email};Pirate\n";

    $this->actingAs($doctorant->user)->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'mise_a_jour' => true])->assertForbidden();
    $this->actingAs(User::factory()->membreEad($doctorant->equipeAccueil)->create())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'mise_a_jour' => true])->assertForbidden();

    expect($doctorant->fresh()->sujet_these)->not->toBe('Pirate');
});

it('imports the canevas columns', function (): void {
    anneeCourante();
    $csv = "Nom;E-mail;Équipe;Niveau;Nom et prénom de mère;CIN;DATE DE DELIVRANCE;Lieu de délivrance;ANNÉE D’OBTENTION DU BACC;SÉRIE DU BACC;CODE DE REDOUBLEMENT;TAUX DE BOURSE;ADRESSE EXACTE\n"
        ."Rasoa;rasoa@exemple.mg;EAD 1;D2;MARI;303 011 015 515;25 fev-09;Maroantsetra;2009;D;R (Redoublant);0.25;Lot 58 Ankirihiry\n";

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'envoyer_invitation' => false])
        ->assertOk()->assertJsonPath('data.crees', 1);

    $doctorant = Doctorant::query()->sole();
    expect($doctorant)
        ->nom_mere->toBe('MARI')
        ->numero_piece->toBe('303 011 015 515')
        ->piece_delivree_le->toDateString()->toBe('2009-02-25')
        ->piece_delivree_a->toBe('Maroantsetra')
        ->bac_annee->toBe(2009)
        ->bac_serie->toBe('D')
        ->taux_bourse->toBe(25)
        ->adresse->toBe('Lot 58 Ankirihiry')
        ->and($doctorant->inscriptions()->sole()->code_redoublement->value)->toBe('redoublant');
});

it('reports an unreadable issue date on the line', function (): void {
    $csv = "Nom;E-mail;Équipe;DATE DE DELIVRANCE\nRasoa;rasoa@exemple.mg;EAD 1;bientôt\n";

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'simulation' => true])
        ->assertOk()
        ->assertJsonPath('data.valides', 0)
        ->assertJsonPath('data.erreurs.0.erreurs.0', 'Date de délivrance illisible : « bientôt » (format attendu : 25/03/2009).');
});

it('completes canevas fields by e-mail', function (): void {
    $annee = anneeCourante();
    $doctorant = Doctorant::factory()->create();
    Inscription::factory()->for($doctorant)->for($annee, 'anneeUniversitaire')->create(['code_redoublement' => null]);
    $csv = "E-mail;Nom et prénom de mère;SÉRIE DU BACC;ANNÉE D’OBTENTION DU BACC;CODE DE REDOUBLEMENT;DATE DE DELIVRANCE\n{$doctorant->user->email};BAKOLINIRINA;A2;2008;T+ (Triplant ou plus);30/05/2008\n";

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'mise_a_jour' => true])
        ->assertOk()->assertJsonPath('data.crees', 1)->assertJsonPath('data.erreurs', []);

    expect($doctorant->fresh())
        ->nom_mere->toBe('BAKOLINIRINA')
        ->bac_serie->toBe('A2')
        ->bac_annee->toBe(2008)
        ->piece_delivree_le->toDateString()->toBe('2008-05-30')
        ->and($doctorant->inscriptions()->sole()->code_redoublement->value)->toBe('triplant');
});

it('reports a repeat code when the student has no registration this year', function (): void {
    $annee = anneeCourante();
    $doctorant = Doctorant::factory()->create();
    $csv = "E-mail;CODE DE REDOUBLEMENT\n{$doctorant->user->email};R\n";

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv), 'mise_a_jour' => true, 'simulation' => true])
        ->assertOk()
        ->assertJsonPath('data.valides', 0)
        ->assertJsonPath('data.erreurs.0.erreurs.0', "Code de redoublement : aucune inscription en {$annee->libelle}.");
});

it('publishes imported students in the website directory by default', function (): void {
    $csv = "Nom;Prénoms;E-mail;Équipe\nRakoto;Hérilala;heri@exemple.mg;EAD 2\n";

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => fichierCsv($csv)])->assertOk()->assertJsonPath('data.crees', 1);

    expect(Doctorant::query()->whereRelation('user', 'email', 'heri@exemple.mg')->sole()->visible_annuaire)->toBeTrue();
});
