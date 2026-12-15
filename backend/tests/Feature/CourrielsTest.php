<?php

use App\Enums\FormatDemande;
use App\Enums\RoleIntervenant;
use App\Enums\StatutDemande;
use App\Enums\StatutDoctorant;
use App\Enums\TypeSeance;
use App\Models\DemandeDocument;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\FraisDoctorant;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\Reglage;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\AnnonceSoutenance;
use App\Notifications\CodeActivation;
use App\Notifications\ConvocationIntervenant;
use App\Notifications\ConvocationPassage;
use App\Notifications\DemandeDocumentTraitee;
use App\Notifications\InvitationPlateforme;
use App\Notifications\NouveauFrais;
use App\Notifications\RappelDepotLivre;
use App\Notifications\RappelPaiement;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;

beforeEach(function (): void {
    $this->travelTo('2026-12-12 09:00');
    anneeCourante();
    $this->doctorant = Doctorant::factory()->dansEquipe(EquipeAccueil::factory()->create(['sigle' => 'EAD 3', 'nom' => 'Biodiversité']))
        ->create(['nom' => 'Rabe', 'prenoms' => 'Aina', 'sujet_these' => 'Plantes du Boeny', 'directeur_these' => 'Pr RAKOTO Jean']);
});

function passageLe(Doctorant $doctorant, TypeSeance $type = TypeSeance::Seminaire): Passage
{
    $seance = Seance::factory()->create(['type' => $type, 'titre' => $type->libelle(), 'lieu' => 'Salle Kakal', 'date' => '2026-12-16', 'heure_debut' => '07:00']);

    return Passage::factory()->for($seance)->for($doctorant)->entre('2026-12-16 07:00', '2026-12-16 07:30')->create();
}

/** Version texte de l'e-mail, pour les messageries sans HTML. */
function versionTexte(MailMessage $courriel): string
{
    return (string) app(Markdown::class)->renderText($courriel->markdown, $courriel->data());
}

it('signs every e-mail with the logo, the school and its real contact details', function (Closure $courriel): void {
    /** @var MailMessage $message */
    $message = $courriel($this->doctorant);
    $html = html_entity_decode((string) $message->render(), ENT_QUOTES);

    expect($html)->toContain('/marque/logo_droite')->toContain('/marque/logo_gauche')
        ->toContain('École Doctorale Génie du Vivant et Modélisation')->toContain('Université de Mahajanga')
        ->toContain("Campus d'Ambondrona")->toContain('contact@edgvm.mahajanga-univ.mg')->toContain('+261 32 42 887 65')
        ->toContain('https://edgvm.mahajanga-univ.mg')->toContain('N° 12259-2022-MESupRES')->toContain('La scolarité')
        ->not->toContain('—')->not->toContain('–')
        ->and($message->replyTo[0][0])->toBe('contact@edgvm.mahajanga-univ.mg');

    expect(versionTexte($message))->toContain('contact@edgvm.mahajanga-univ.mg')->not->toContain('<')->not->toContain('All rights reserved');
})->with([
    'convocation' => fn (Doctorant $d) => (new ConvocationPassage(passageLe($d)))->toMail($d->user),
    'jury' => fn (Doctorant $d) => (new ConvocationIntervenant(($p = passageLe($d))->seance, MembreEquipe::factory()->create(), collect([$p])))->toMail(new AnonymousNotifiable),
    'nouveau frais' => fn (Doctorant $d) => (new NouveauFrais(FraisDoctorant::factory()->for($d)->create()))->toMail($d->user),
    'invitation' => fn (Doctorant $d) => (new InvitationPlateforme('jeton'))->toMail($d->user),
    'code' => fn (Doctorant $d) => (new CodeActivation('4821', 'mail'))->toMail($d->user),
    'mot de passe' => fn (Doctorant $d) => (new ResetPassword('jeton'))->toMail($d->user),
]);

it('uses the contact details changed in the settings', function (): void {
    Reglage::definir('ecole.contact_email', 'scolarite@exemple.mg');
    Reglage::definir('ecole.contact_telephone', '+261 34 00 000 01');

    $courriel = (new NouveauFrais(FraisDoctorant::factory()->for($this->doctorant)->create()))->toMail($this->doctorant->user);

    expect((string) $courriel->render())->toContain('scolarite@exemple.mg')->toContain('+261 34 00 000 01')->not->toContain('contact@edgvm')
        ->and($courriel->replyTo[0][0])->toBe('scolarite@exemple.mg');
});

it('gives every detail of the passage in a convocation', function (): void {
    $passage = passageLe($this->doctorant);
    $passage->intervenants()->attach(MembreEquipe::factory()->create(['nom' => 'ZAFY Hery', 'titre' => 'Pr']), ['role' => RoleIntervenant::Jury->value]);

    $courriel = (new ConvocationPassage($passage->fresh()))->toMail($this->doctorant->user);
    $texte = versionTexte($courriel);

    expect($courriel->subject)->toBe('Programme détaillé : Séminaire doctoral, 16 décembre 2026 à 07:00, EDGVM')
        ->and($texte)->toContain('Date : Mercredi 16 décembre 2026')->toContain('Horaire : 07:00 à 07:30 (30 minutes)')->toContain('Lieu : Salle Kakal')
        ->toContain('Sujet présenté : PLANTES DU BOENY')->toContain('Jury : Pr ZAFY Hery')->toContain('Matricule : '.$this->doctorant->matricule)
        ->toContain('empêchement');
});

it('sends the detailed programme of a communication session, and keeps the word convocation for a candidate or a defence', function (TypeSeance $type, string $titre, bool $convocation): void {
    $passage = passageLe($this->doctorant, $type)->fresh();
    $notification = new ConvocationPassage($passage);
    $courriel = $notification->toMail($this->doctorant->user);
    $texte = versionTexte($courriel);
    $membre = MembreEquipe::factory()->create();
    $passage->intervenants()->attach($membre, ['role' => RoleIntervenant::pour($type)[0]->value]);
    $intervenant = (new ConvocationIntervenant($passage->seance, $membre, collect([$passage->fresh()])))->toMail(new AnonymousNotifiable);

    expect($courriel->subject)->toStartWith($titre.', 16 décembre 2026 à 07:00')
        ->and($notification->toArray($this->doctorant->user)['titre'])->toBe($titre)
        ->and($intervenant->subject)->toStartWith($titre.', ')
        ->and(str_contains($texte, 'convoqué'))->toBe($convocation)
        ->and(str_starts_with((string) $notification->toSms($this->doctorant->user), 'Convocation'))->toBe($convocation)
        ->and($texte)->toContain('07:00')->toContain('Salle Kakal')->toContain('empêchement');
    if (! $convocation) {
        expect($texte)->toContain('Voici le programme détaillé de la séance')->toContain('Votre passage : 16 décembre 2026 à 07:00');
    }
})->with([
    'état d\'avancement' => [TypeSeance::EtatAvancement, "Programme détaillé : État d'avancement", false],
    'séminaire' => [TypeSeance::Seminaire, 'Programme détaillé : Séminaire doctoral', false],
    'présentation de projet' => [TypeSeance::PresentationProjet, 'Convocation : Présentation de projet de thèse', true],
    'soutenance' => [TypeSeance::Soutenance, 'Convocation : Soutenance de thèse', true],
]);

it('speaks of the thesis project to a candidate, and says candidate to the jury', function (): void {
    $this->doctorant->update(['statut' => StatutDoctorant::Candidat]);
    $passage = passageLe($this->doctorant->fresh(), TypeSeance::PresentationProjet);
    $membre = MembreEquipe::factory()->create();
    $passage->intervenants()->attach($membre, ['role' => RoleIntervenant::Jury->value]);

    expect(versionTexte((new ConvocationPassage($passage->fresh()))->toMail($this->doctorant->user)))->toContain('présenter votre projet de thèse')->toContain('N° de candidature : ');
    $html = (string) (new ConvocationIntervenant($passage->seance, $membre, collect([$passage->fresh()])))->toMail(new AnonymousNotifiable)->render();
    expect($html)->toContain('>Candidat<')->not->toContain('Non inscrit')->toContain('Salle Kakal')->toContain('07:00 à 07:30');
});

it('details fees, reminders and answered requests', function (): void {
    $frais = FraisDoctorant::factory()->for($this->doctorant)->create(['libelle' => 'Tee-shirt', 'montant' => 40_000, 'echeance' => '2027-01-15']);
    expect(versionTexte((new NouveauFrais($frais))->toMail($this->doctorant->user)))
        ->toContain('Objet : Tee-shirt')->toContain("Montant : 40\u{00A0}000\u{00A0}Ar")->toContain('À régler avant le : 15 janvier 2027');

    expect(versionTexte((new RappelPaiement(300_000, 800_000))->toMail($this->doctorant->user)))
        ->toContain("Échéance dépassée : 300\u{00A0}000\u{00A0}Ar")->toContain("Reste total à payer : 800\u{00A0}000\u{00A0}Ar");

    expect(versionTexte((new RappelDepotLivre)->toMail($this->doctorant->user)))
        ->toContain('Sujet de thèse : PLANTES DU BOENY')->toContain('Directeur de thèse : Pr RAKOTO Jean');

    $demande = DemandeDocument::create(['doctorant_id' => $this->doctorant->id, 'libelle_libre' => 'Relevé', 'format' => FormatDemande::Papier, 'exemplaires' => 2, 'statut' => StatutDemande::Prete]);
    expect(versionTexte((new DemandeDocumentTraitee($demande->fresh()))->toMail($this->doctorant->user)))
        ->toContain('Document : Relevé')->toContain('Demandé le : 12 décembre 2026')->toContain('Exemplaires : 2');
});

it('presents a public defence line by line', function (): void {
    $texte = versionTexte((new AnnonceSoutenance(passageLe($this->doctorant, TypeSeance::Soutenance)->seance->load('passages.doctorant')))->toMail(User::factory()->create()));

    expect($texte)->toContain('Doctorant : RABE Aina')->toContain('Titre de la thèse : PLANTES DU BOENY')->toContain('Date : Mercredi 16 décembre 2026')->toContain('Lieu : Salle Kakal');
});

it('writes the password e-mail in French, with how long the link lasts', function (): void {
    $courriel = (new ResetPassword('jeton'))->toMail($this->doctorant->user);

    expect($courriel->subject)->toBe('Nouveau mot de passe, EDGVM')
        ->and($courriel->actionUrl)->toContain('/mot-de-passe/jeton')
        ->and(versionTexte($courriel))->toContain('60 minutes')->not->toContain('password');
});
