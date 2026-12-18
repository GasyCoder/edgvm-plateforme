<?php

namespace App\Actions;

use App\Enums\DecisionCandidature;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Enums\TypeInscription;
use App\Exceptions\ActeImpossible;
use App\Exceptions\AdmissionImpossible;
use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\ModeleActe;
use App\Models\Passage;
use App\Models\User;
use App\Notifications\AdmissionPrononcee;
use App\Support\FichesCandidature;
use App\Support\FichesResultat;
use App\Support\NumeroMatricule;
use App\Support\RythmeEnvoi;
use Illuminate\Support\Facades\DB;

/**
 * Le candidat admis par le jury devient doctorant, en une seule opération :
 * statut actif et vrai matricule, inscription en D1 pour l'année en cours avec ses droits d'inscription,
 * lettre d'admission et fiche d'évaluation de candidature délivrées, compte activé avec lien d'accès,
 * notification (e-mail avec la lettre et la liste signée des candidats admis en pièces jointes).
 */
class AdmettreCandidat
{
    public const MODELE_ADMISSION = 'admission-doctorat';

    public const MODELE_FICHE = 'fiche-evaluation-candidature';

    public function __construct(
        private AppliquerFraisInscription $appliquerFrais,
        private DelivrerActe $delivrerActe,
        private EnvoyerInvitation $envoyerInvitation,
    ) {}

    /**
     * @return array{doctorant: Doctorant, acte: ?Acte, fiche: ?Acte, droits: int}
     *
     * @throws AdmissionImpossible
     */
    public function __invoke(Doctorant $doctorant, User $par, ?Passage $passage = null): array
    {
        $annee = self::verifier($doctorant);
        $passage ??= $doctorant->passages()->with('seance')->where('decision', DecisionCandidature::Admis->value)->latest('debut')->first();

        $resultat = DB::transaction(function () use ($doctorant, $par, $annee, $passage): array {
            $doctorant->update([
                'statut' => StatutDoctorant::Actif,
                'matricule' => NumeroMatricule::estProvisoire($doctorant->matricule) ? NumeroMatricule::suivant() : $doctorant->matricule,
                'admis_le' => now(),
            ]);
            $doctorant->user->update(['actif' => true]);

            $inscription = $doctorant->inscriptions()->firstOrCreate(
                ['annee_universitaire_id' => $annee->id],
                [
                    'niveau' => NiveauDoctorat::D1,
                    'type' => TypeInscription::Premiere,
                    'statut' => StatutInscription::Validee,
                    'date_inscription' => now()->toDateString(),
                ],
            );
            if ($inscription->wasRecentlyCreated) {
                ($this->appliquerFrais)($inscription, $par);
            }
            $droits = (int) $doctorant->frais()->where('inscription_id', $inscription->id)->whereNull('annule_le')->sum('montant');

            $acte = null;
            $modele = ModeleActe::query()->where('code', self::MODELE_ADMISSION)->where('actif', true)->first();
            if ($modele) {
                try {
                    $acte = ($this->delivrerActe)($modele, $doctorant->refresh(), $annee, self::champsLettre($modele, $passage), $par);
                } catch (ActeImpossible) {
                    $acte = null;
                }
            }

            $fiche = $passage ? $this->delivrerFiche($doctorant, $annee, $passage, $par) : null;

            if ($passage) {
                $passage->update(['decision_notifiee_le' => now()]);
            }

            return ['doctorant' => $doctorant->refresh(), 'acte' => $acte, 'fiche' => $fiche, 'droits' => $droits];
        });

        /* Deux e-mails par candidat, souvent admis par dizaines : chacun prend sa place dans le rythme commun, jamais en rafale */
        $doctorant->user->notify((new AdmissionPrononcee($resultat['doctorant'], $resultat['acte'], $resultat['droits']))->delay(['mail' => RythmeEnvoi::prochain()]));
        ($this->envoyerInvitation)($doctorant->user, enNombre: true);

        return $resultat;
    }

    /**
     * Le candidat peut être admis : donne l'année où l'inscrire.
     *
     * @throws AdmissionImpossible
     */
    public static function verifier(Doctorant $doctorant): AnneeUniversitaire
    {
        if (! $doctorant->estCandidat()) {
            throw new AdmissionImpossible("{$doctorant->nomComplet()} n'est pas candidat.");
        }

        if ($doctorant->decision_candidature !== DecisionCandidature::Admis) {
            throw new AdmissionImpossible("Le jury n'a pas déclaré {$doctorant->nomComplet()} admis.");
        }

        return AnneeUniversitaire::courante()
            ?? throw new AdmissionImpossible("Aucune année universitaire en cours : impossible d'inscrire en D1.");
    }

    /**
     * Champs de la lettre d'admission : la date de présentation ne sert qu'à l'ancienne attestation, si l'École l'a gardée.
     *
     * @return array<string, string>
     */
    public static function champsLettre(ModeleActe $modele, ?Passage $passage): array
    {
        return in_array('date_presentation', array_column($modele->champs ?? [], 'cle'), true)
            ? ['date_presentation' => ($passage?->debut ?? now())->toDateString()]
            : [];
    }

    /**
     * Fiche d'évaluation de candidature, remplie d'après le passage de présentation : date et heure, examinateurs
     * (jury, ou à défaut modérateurs, trois au plus), évaluation du projet et remarques du jury. Sans jury (champ obligatoire) ou modèle
     * désactivé, pas de fiche. Signée par le directeur (signature et cachet des réglages des actes).
     */
    public function delivrerFiche(Doctorant $doctorant, AnneeUniversitaire $annee, Passage $passage, User $par): ?Acte
    {
        $modele = ModeleActe::query()->where('code', self::MODELE_FICHE)->where('actif', true)->first();
        $champs = self::champsFiche($passage);

        if ($modele === null || $champs === null) {
            return null;
        }

        try {
            return ($this->delivrerActe)($modele, $doctorant, $annee, $champs, $par);
        } catch (ActeImpossible) {
            return null;
        }
    }

    /**
     * Champs de la fiche d'évaluation tirés du passage (examinateurs, décision, modalité), ou null sans examinateur.
     *
     * @return array<string, ?string>|null
     */
    public static function champsFiche(Passage $passage): ?array
    {
        $passage->loadMissing('seance');
        $jury = FichesResultat::examinateursFiche($passage);

        if ($jury === []) {
            return null;
        }

        /* Mêmes lignes, dans les mêmes mots, que la fiche exportée (FichesResultat) */
        return [
            'date_audition' => $passage->debut->toDateString(),
            'heure_audition' => $passage->debut->format('H:i'),
            ...array_combine(
                array_map(fn (int $rang): string => 'examinateur_'.$rang, range(1, FichesResultat::EXAMINATEURS_MAX)),
                array_map(fn (int $rang): ?string => $jury[$rang] ?? null, range(0, FichesResultat::EXAMINATEURS_MAX - 1)),
            ),
            'decision_examinateurs' => FichesCandidature::decisionExaminateurs($passage),
            'decision_conseil' => 'Admission',
            'modalite_audition' => FichesResultat::modaliteAudition($passage),
        ];
    }
}
