<?php

namespace App\Actions;

use App\Models\Acte;
use App\Models\Anomalie;
use App\Models\DeclarationVersement;
use App\Models\Doctorant;
use App\Models\FraisDoctorant;
use App\Models\Inscription;
use App\Models\Paiement;
use App\Models\Passage;
use App\Models\PieceJointe;
use App\Models\ProcesVerbal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fusion simple de deux dossiers de la même personne : le dossier absorbé n'a ni paiement ni acte délivré.
 * Ses inscriptions (années libres), passages, PV, pièces, versements déclarés, commission de lecture et comité de suivi passent au dossier gardé,
 * puis il est supprimé avec son compte ; les valeurs choisies champ par champ sont reportées sur le dossier gardé.
 */
class FusionnerDoctorants
{
    /** Champs comparés : ceux du dossier, puis ceux du compte (e-mail, téléphone) */
    public const CHAMPS = [
        'nom' => 'Nom', 'prenoms' => 'Prénoms', 'genre' => 'Genre', 'date_naissance' => 'Date de naissance',
        'lieu_naissance' => 'Lieu de naissance', 'nationalite' => 'Nationalité', 'numero_piece' => 'CIN ou passeport',
        'diplome' => 'Diplôme', 'universite_diplome' => 'Université de délivrance',
        'adresse' => 'Adresse', 'matricule' => 'Matricule', 'sujet_these' => 'Sujet de thèse',
        'directeur_these' => 'Directeur de thèse', 'co_directeur' => 'Co-directeur', 'co_encadrant' => 'Co-encadrant',
        'email' => 'E-mail', 'telephone' => 'Téléphone',
    ];

    public const CHAMPS_COMPTE = ['email', 'telephone'];

    /**
     * @return array{champs: array<int, array{champ: string, libelle: string, a: ?string, b: ?string}>, gardable: array<int, string>, refus: ?string, connexion: array<string, bool>}
     */
    public function comparer(Doctorant $a, Doctorant $b): array
    {
        $a->loadMissing('user');
        $b->loadMissing('user');
        $champs = [];

        foreach (self::CHAMPS as $champ => $libelle) {
            [$valeurA, $valeurB] = [self::valeur($a, $champ), self::valeur($b, $champ)];
            if ($valeurA !== $valeurB) {
                $champs[] = ['champ' => $champ, 'libelle' => $libelle, 'a' => $valeurA, 'b' => $valeurB];
            }
        }

        $gardable = match (true) {
            $this->estEngage($a) && $this->estEngage($b) => [],
            $this->estEngage($a) => [$a->uuid],
            $this->estEngage($b) => [$b->uuid],
            default => [$a->uuid, $b->uuid],
        };

        return [
            'champs' => $champs,
            'gardable' => $gardable,
            'refus' => $this->refus($a, $b),
            'connexion' => [$a->uuid => $a->user->derniere_connexion_le !== null, $b->uuid => $b->user->derniere_connexion_le !== null],
        ];
    }

    /**
     * @param  array<string, string>  $choix  champ => « garde » ou « absorbe » (garde par défaut)
     */
    public function __invoke(Doctorant $garde, Doctorant $absorbe, array $choix, User $par, ?Anomalie $anomalie = null): Doctorant
    {
        if ($refus = $this->refus($garde, $absorbe)) {
            throw ValidationException::withMessages(['garder' => $refus]);
        }
        if ($this->estEngage($absorbe)) {
            throw ValidationException::withMessages(['garder' => 'Gardez le dossier qui a des paiements ou des actes délivrés : l\'autre sera absorbé.']);
        }

        return DB::transaction(function () use ($garde, $absorbe, $choix, $par, $anomalie): Doctorant {
            $garde->loadMissing('user');
            $absorbe->loadMissing(['user', 'inscriptions']);
            $valeurs = collect(self::CHAMPS)->keys()
                ->filter(fn (string $champ) => ($choix[$champ] ?? 'garde') === 'absorbe')
                ->mapWithKeys(fn (string $champ) => [$champ => self::valeurBrute($absorbe, $champ)])
                ->all();
            $instantane = $this->instantane($absorbe);

            $this->deplacerInscriptions($garde, $absorbe);
            Passage::query()->where('doctorant_id', $absorbe->id)->update(['doctorant_id' => $garde->id]);
            ProcesVerbal::query()->where('doctorant_id', $absorbe->id)->update(['doctorant_id' => $garde->id]);
            PieceJointe::query()->where('doctorant_id', $absorbe->id)->update(['doctorant_id' => $garde->id]);
            DeclarationVersement::query()->where('doctorant_id', $absorbe->id)->update(['doctorant_id' => $garde->id]);
            $this->fusionnerCommission($garde, $absorbe);
            $this->fusionnerComite($garde, $absorbe);

            $anomalie?->update(['doctorant_id' => $garde->id, 'doctorant_lie_id' => null]);
            Anomalie::query()->where('doctorant_lie_id', $absorbe->id)->delete();

            $compte = $absorbe->user;
            $absorbe->delete();
            $compte->notifications()->delete();
            $compte->delete();

            $garde->update(collect($valeurs)->except(self::CHAMPS_COMPTE)->all());
            $compteGarde = collect($valeurs)->only(self::CHAMPS_COMPTE)->all();
            $garde->user->update([...$compteGarde, 'name' => $garde->nomComplet()]);

            $anomalie?->marquerTraitee('fusion', $par, $instantane);

            return $garde->refresh();
        });
    }

    /**
     * Un dossier « engagé » (paiements ou actes délivrés) ne peut pas être absorbé.
     */
    public function estEngage(Doctorant $doctorant): bool
    {
        return Paiement::query()->where('doctorant_id', $doctorant->id)->exists()
            || Acte::query()->where('doctorant_id', $doctorant->id)->exists();
    }

    private function refus(Doctorant $a, Doctorant $b): ?string
    {
        if ($this->estEngage($a) && $this->estEngage($b)) {
            return 'Les deux dossiers ont des paiements ou des actes délivrés : la fusion n\'est pas possible.';
        }

        $seancesA = Passage::query()->where('doctorant_id', $a->id)->pluck('seance_id');
        if (Passage::query()->where('doctorant_id', $b->id)->whereIn('seance_id', $seancesA)->exists()) {
            return 'Les deux dossiers sont programmés dans la même séance : retirez l\'un des passages avant de fusionner.';
        }

        return null;
    }

    /**
     * Inscriptions des années où le dossier gardé n'en a pas : déplacées avec leurs frais ; les autres sont supprimées
     * avec leurs frais (non payés, puisque le dossier absorbé n'a aucun paiement).
     */
    private function deplacerInscriptions(Doctorant $garde, Doctorant $absorbe): void
    {
        $anneesGardees = Inscription::query()->where('doctorant_id', $garde->id)->pluck('annee_universitaire_id')->all();

        foreach ($absorbe->inscriptions as $inscription) {
            if (in_array($inscription->annee_universitaire_id, $anneesGardees, true)) {
                FraisDoctorant::query()->where('inscription_id', $inscription->id)->delete();
                $inscription->delete();

                continue;
            }
            $inscription->update(['doctorant_id' => $garde->id]);
        }

        FraisDoctorant::query()->where('doctorant_id', $absorbe->id)->update(['doctorant_id' => $garde->id]);
    }

    private function fusionnerCommission(Doctorant $garde, Doctorant $absorbe): void
    {
        $dejaLa = $garde->commissionLecture()->pluck('membres_equipe.id')->all();

        foreach ($absorbe->commissionLecture()->get() as $membre) {
            if (! in_array($membre->id, $dejaLa, true)) {
                $garde->commissionLecture()->attach($membre->id, ['informe_le' => $membre->pivot->informe_le]);
            }
        }
        $absorbe->commissionLecture()->detach();
    }

    /** Les personnalités du dossier gardé d'abord, complétées par celles de l'autre, deux au plus. */
    private function fusionnerComite(Doctorant $garde, Doctorant $absorbe): void
    {
        $ids = $garde->comiteSuivi()->get()->concat($absorbe->comiteSuivi()->get())->pluck('id')->unique()->take(2)->values();
        $garde->comiteSuivi()->sync($ids->mapWithKeys(fn (int $id, int $i): array => [$id => ['ordre' => $i + 1]])->all());
        $absorbe->comiteSuivi()->detach();
    }

    /**
     * @return array<string, mixed>
     */
    private function instantane(Doctorant $absorbe): array
    {
        return [
            'uuid' => $absorbe->uuid,
            'nom' => $absorbe->nom,
            'prenoms' => $absorbe->prenoms,
            'matricule' => $absorbe->matricule,
            'email' => $absorbe->user->email,
            'telephone' => $absorbe->user->telephone,
            'inscriptions' => $absorbe->inscriptions->count(),
            'passages' => Passage::query()->where('doctorant_id', $absorbe->id)->count(),
            'pieces' => PieceJointe::query()->where('doctorant_id', $absorbe->id)->count(),
        ];
    }

    private static function valeur(Doctorant $doctorant, string $champ): ?string
    {
        $valeur = self::valeurBrute($doctorant, $champ);

        return match (true) {
            $valeur === null || $valeur === '' => null,
            $valeur instanceof \DateTimeInterface => $valeur->format('Y-m-d'),
            default => (string) $valeur,
        };
    }

    private static function valeurBrute(Doctorant $doctorant, string $champ): mixed
    {
        return in_array($champ, self::CHAMPS_COMPTE, true) ? $doctorant->user->getAttribute($champ) : $doctorant->getAttribute($champ);
    }
}
