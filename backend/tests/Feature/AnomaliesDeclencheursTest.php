<?php

use App\Anomalies\ControleAnomalies;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutAnomalie;
use App\Enums\TypeAnomalie;
use App\Enums\TypeInscription;
use App\Models\Anomalie;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use Illuminate\Http\UploadedFile;

function csvAnomalies(string $contenu): UploadedFile
{
    return UploadedFile::fake()->createWithContent('doctorants.csv', $contenu);
}

it('checks a file when it is saved', function (): void {
    $doctorant = Doctorant::factory()->create(['directeur_these' => 'Pr RABE']);

    $doctorant->update(['prenoms' => '#N/A']);

    expect(Anomalie::query()->where('doctorant_id', $doctorant->id)->where('type', TypeAnomalie::ValeurTableur)->exists())->toBeTrue();

    $doctorant->update(['prenoms' => 'Jean']);

    expect(Anomalie::query()->where('doctorant_id', $doctorant->id)->where('type', TypeAnomalie::ValeurTableur)->sole()->statut)->toBe(StatutAnomalie::Reparee);
});

it('checks a file when its account or an inscription is saved', function (): void {
    $premier = Doctorant::factory()->create();
    $second = Doctorant::factory()->create();
    $premier->user->update(['telephone' => '+261340000001']);

    $second->user->update(['telephone' => '+261340000001']);
    $inscription = Inscription::factory()->for($second)->create(['niveau' => NiveauDoctorat::D3, 'type' => TypeInscription::Premiere]);

    expect(Anomalie::query()->where('type', TypeAnomalie::DoublonProbable)->sole()->doctorant_lie_id)->toBe($second->id)
        ->and(Anomalie::query()->where('type', TypeAnomalie::TypeInscription)->sole()->details['inscription_id'])->toBe($inscription->id);
});

it('does not check each line during an import but checks the imported files at the end', function (): void {
    EquipeAccueil::factory()->create(['sigle' => 'EAD 1']);
    anneeCourante();
    $espion = new class extends ControleAnomalies
    {
        public int $appels = 0;

        public bool $suspenduPendantAppel = false;

        public function controler(Doctorant $doctorant): void
        {
            $this->appels++;
            parent::controler($doctorant);
        }
    };
    app()->instance(ControleAnomalies::class, $espion);
    $csv = "Nom;Prénoms;E-mail;Équipe;Niveau\nRasoa;#REF!;un@exemple.mg;EAD 1;D2\nBema;Paul;deux@exemple.mg;EAD 1;D1\n";

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => csvAnomalies($csv), 'envoyer_invitation' => false])
        ->assertOk()
        ->assertJsonPath('data.crees', 2)
        ->assertJsonPath('data.anomalies', 3);

    expect($espion->appels)->toBe(2)
        ->and(Anomalie::query()->where('type', TypeAnomalie::ValeurTableur)->count())->toBe(1)
        ->and(ControleAnomalies::estSuspendu())->toBeFalse();
});

it('records name differences, duplicated cards and unknown lines of an update file', function (): void {
    $bezara = Doctorant::factory()->create(['nom' => 'BEZARA', 'prenoms' => 'Roussel Forent', 'matricule' => '128-26']);
    $bezara->user->update(['email' => 'bezara@exemple.mg']);
    $rama = Doctorant::factory()->create(['nom' => 'RAZAFINDRAKOTO', 'prenoms' => 'Ando Franck', 'matricule' => '010-26']);
    $rama->user->update(['email' => 'ando@exemple.mg']);
    $perline = Doctorant::factory()->create(['nom' => 'RANOMEZANJANARY', 'prenoms' => 'Perline', 'matricule' => '011-26']);
    $perline->user->update(['email' => 'perline@exemple.mg']);
    $csv = "E-mail;Nom;Prénoms;Matricule;Sujet de thèse\n"
        ."bezara@exemple.mg;BEZARA;Roussel Florent;269-26;Transformation numérique\n"
        ."ando@exemple.mg;RAZAFINDRAKOTO;Ando Franck;149-23;Sujet A\n"
        ."perline@exemple.mg;RANOMENJANAHARY;Perline;149-23;Sujet B\n"
        .";HOUSSEN;Fils Auguste;;Géoressources\n";

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => csvAnomalies($csv), 'mise_a_jour' => true, 'simulation' => true])
        ->assertOk()
        ->assertJsonPath('data.valides', 3)
        ->assertJsonPath('data.erreurs', [])
        ->assertJsonPath('data.introuvables.0.libelle', 'HOUSSEN Fils Auguste');
    expect(Anomalie::query()->where('origine', Anomalie::ORIGINE_IMPORT)->count())->toBe(0);

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => csvAnomalies($csv), 'mise_a_jour' => true])
        ->assertOk()->assertJsonPath('data.crees', 3);

    $ecarts = Anomalie::query()->where('type', TypeAnomalie::EcartImport)->get();
    $carte = Anomalie::query()->where('type', TypeAnomalie::CarteEnDoubleImport)->sole();
    $introuvable = Anomalie::query()->where('type', TypeAnomalie::IntrouvableImport)->sole();

    expect($ecarts->pluck('doctorant_id')->sort()->values()->all())->toBe([$bezara->id, $perline->id])
        ->and($ecarts->firstWhere('doctorant_id', $bezara->id)->details)->toMatchArray(['champ' => 'prenoms', 'dossier' => 'Roussel Forent', 'fichier' => 'Roussel Florent', 'fichier_nom' => 'doctorants.csv'])
        ->and($carte->details['matricule'])->toBe('149-23')
        ->and(collect($carte->details['candidats'])->pluck('id')->all())->toBe([$rama->id, $perline->id])
        ->and(collect($carte->details['candidats'])->pluck('uuid')->all())->toBe([$rama->uuid, $perline->uuid])
        ->and($carte->origine)->toBe(Anomalie::ORIGINE_IMPORT)
        ->and($introuvable->doctorant_id)->toBeNull()
        ->and($introuvable->details['valeurs']['sujet_these'])->toBe('Géoressources')
        ->and($bezara->fresh()->matricule)->toBe('269-26')
        ->and($rama->fresh())->matricule->toBe('010-26')->sujet_these->toBe('Sujet A');

    $this->actingAs(superAdmin())->post(route('doctorants.import'), ['fichier' => csvAnomalies($csv), 'mise_a_jour' => true])->assertOk();

    expect(Anomalie::query()->where('origine', Anomalie::ORIGINE_IMPORT)->count())->toBe(4);
});
