<?php

namespace App\Actions;

use App\Anomalies\Controles\MiseEnForme;
use App\Enums\StatutAnomalie;
use App\Enums\TypeAnomalie;
use App\Enums\TypeInscription;
use App\Models\Anomalie;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\User;
use App\Support\ValeursCanevas;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Règle une anomalie : réparation automatique, choix guidé ou mise de côté avec un motif.
 * Chaque traitement garde l'ancienne valeur, l'auteur et la date.
 */
class TraiterAnomalie
{
    /** Valeurs reprises d'une ligne d'import quand on la rattache à un dossier */
    public const CHAMPS_RATTACHEMENT = AnalyserMiseAJourDoctorants::CHAMPS;

    public function reparer(Anomalie $anomalie, User $par): Anomalie
    {
        $this->verifierATraiter($anomalie);

        if (! $anomalie->type->estAutomatique()) {
            throw ValidationException::withMessages(['anomalie' => 'Cette anomalie demande un choix : elle ne se répare pas automatiquement.']);
        }

        DB::transaction(function () use ($anomalie, $par): void {
            $avant = match ($anomalie->type) {
                TypeAnomalie::ValeurTableur => $this->viderChamp($anomalie),
                TypeAnomalie::MiseEnForme => $this->nettoyerChamp($anomalie),
                TypeAnomalie::TypeInscription => $this->corrigerTypeInscription($anomalie),
            };
            $anomalie->marquerTraitee('automatique', $par, $avant);
        });

        return $anomalie->refresh();
    }

    /**
     * Répare toutes les anomalies automatiques à traiter ; renvoie leur nombre (celles qui refusent sont laissées).
     */
    public function reparerTout(User $par): int
    {
        $reparees = 0;

        Anomalie::query()->aTraiter()->whereIn('type', TypeAnomalie::automatiques())->with('doctorant')->get()
            ->each(function (Anomalie $anomalie) use ($par, &$reparees): void {
                try {
                    $this->reparer($anomalie->refresh(), $par);
                    $reparees++;
                } catch (ValidationException) {
                    /* Un nom à vider, ou une anomalie déjà close par une réparation voisine : laissée telle quelle. */
                }
            });

        return $reparees;
    }

    public function choisir(Anomalie $anomalie, string $valeur, User $par): Anomalie
    {
        $this->verifierATraiter($anomalie);

        DB::transaction(function () use ($anomalie, $valeur, $par): void {
            match ($anomalie->type) {
                TypeAnomalie::EcartImport => $this->choisirOrthographe($anomalie, $valeur, $par),
                TypeAnomalie::CarteEnDoubleImport => $this->choisirTitulaire($anomalie, $valeur, $par),
                TypeAnomalie::IntrouvableImport => $this->rattacher($anomalie, $valeur, $par),
                default => throw ValidationException::withMessages(['valeur' => 'Cette anomalie ne se règle pas par un choix.']),
            };
        });

        return $anomalie->refresh();
    }

    public function ignorer(Anomalie $anomalie, string $motif, User $par): Anomalie
    {
        $this->verifierATraiter($anomalie);

        $anomalie->update([
            'statut' => StatutAnomalie::Ignoree,
            'motif' => $motif,
            'action' => 'ignoree',
            'traitee_par' => $par->id,
            'traitee_le' => now(),
        ]);

        return $anomalie->refresh();
    }

    private function verifierATraiter(Anomalie $anomalie): void
    {
        if ($anomalie->statut !== StatutAnomalie::ATraiter) {
            throw ValidationException::withMessages(['anomalie' => 'Cette anomalie est déjà traitée.']);
        }
    }

    /**
     * @return array{champ: string, valeur: mixed}
     */
    private function viderChamp(Anomalie $anomalie): array
    {
        $champ = $anomalie->details['champ'];
        if ($champ === 'nom') {
            throw ValidationException::withMessages(['anomalie' => 'Le nom ne peut pas rester vide : corrigez-le dans le dossier.']);
        }
        $avant = ['champ' => $champ, 'valeur' => $anomalie->doctorant->getAttribute($champ)];
        $anomalie->doctorant->update([$champ => null]);

        return $avant;
    }

    /**
     * @return array{champ: string, valeur: mixed}
     */
    private function nettoyerChamp(Anomalie $anomalie): array
    {
        $champ = $anomalie->details['champ'];
        $valeur = (string) $anomalie->doctorant->getAttribute($champ);
        $anomalie->doctorant->update([$champ => MiseEnForme::nettoyer($valeur)]);
        $this->renommerCompte($anomalie->doctorant, $champ);

        return ['champ' => $champ, 'valeur' => $valeur];
    }

    /**
     * @return array{inscription_id: int, type: string}
     */
    private function corrigerTypeInscription(Anomalie $anomalie): array
    {
        $inscription = Inscription::query()->findOrFail($anomalie->details['inscription_id']);
        $avant = ['inscription_id' => $inscription->id, 'type' => $inscription->type->value];
        $inscription->update(['type' => TypeInscription::Reinscription]);

        return $avant;
    }

    private function choisirOrthographe(Anomalie $anomalie, string $valeur, User $par): void
    {
        if (! in_array($valeur, ['dossier', 'fichier'], true)) {
            throw ValidationException::withMessages(['valeur' => 'Choisissez l\'orthographe du dossier ou celle du fichier.']);
        }

        $champ = $anomalie->details['champ'];
        $avant = ['champ' => $champ, 'valeur' => $anomalie->doctorant->getAttribute($champ), 'choix' => $valeur];

        if ($valeur === 'fichier') {
            $anomalie->doctorant->update([$champ => $anomalie->details['fichier']]);
            $this->renommerCompte($anomalie->doctorant, $champ);
        }

        $anomalie->marquerTraitee('valeur_choisie', $par, $avant);
    }

    private function choisirTitulaire(Anomalie $anomalie, string $uuid, User $par): void
    {
        $candidats = collect($anomalie->details['candidats'] ?? [])->pluck('id')->all();
        $titulaire = Doctorant::query()->where('uuid', $uuid)->whereIn('id', $candidats)->first();

        if (! $titulaire) {
            throw ValidationException::withMessages(['valeur' => 'Choisissez un des dossiers qui portent cette carte dans le fichier.']);
        }

        $matricule = $anomalie->details['matricule'];
        $occupant = Doctorant::query()->where('matricule', $matricule)->whereKeyNot($titulaire->id)->first();
        if ($occupant) {
            throw ValidationException::withMessages(['valeur' => "Le matricule {$matricule} est déjà attribué à {$occupant->nomComplet()}."]);
        }

        $avant = ['doctorant_id' => $titulaire->id, 'matricule' => $titulaire->matricule];
        $titulaire->update(['matricule' => $matricule]);
        $anomalie->marquerTraitee('valeur_choisie', $par, $avant);
    }

    private function rattacher(Anomalie $anomalie, string $uuid, User $par): void
    {
        $doctorant = Doctorant::query()->where('uuid', $uuid)->first();
        if (! $doctorant) {
            throw ValidationException::withMessages(['valeur' => 'Choisissez le dossier de cette personne.']);
        }

        $brutes = collect($anomalie->details['valeurs'] ?? [])->only(self::CHAMPS_RATTACHEMENT)->filter(fn ($valeur) => $valeur !== '' && $valeur !== null)->map(fn ($valeur) => (string) $valeur)->all();
        /* Dates, taux et année du bac du canevas : convertis ; une valeur illisible n'est pas recopiée. */
        [$canevas, , $illisibles] = ValeursCanevas::convertir($brutes);
        $valeurs = [...collect($brutes)->except([...array_keys(ValeursCanevas::DATES), 'taux_bourse', 'bac_annee', 'code_redoublement', ...$illisibles])->all(), ...$canevas];
        if (isset($valeurs['matricule']) && Doctorant::query()->where('matricule', $valeurs['matricule'])->whereKeyNot($doctorant->id)->exists()) {
            throw ValidationException::withMessages(['valeur' => "Le matricule {$valeurs['matricule']} est déjà attribué à un autre dossier."]);
        }

        $avant = ['doctorant_id' => $doctorant->id, ...collect($valeurs)->map(fn ($valeur, string $champ) => $doctorant->getAttribute($champ))->all()];
        $doctorant->update($valeurs);
        $anomalie->update(['doctorant_id' => $doctorant->id]);
        $anomalie->marquerTraitee('rattachee', $par, $avant);
    }

    /** Le nom du compte suit le nom du dossier (« NOM Prénoms »), comme à la création. */
    private function renommerCompte(Doctorant $doctorant, string $champ): void
    {
        if (in_array($champ, ['nom', 'prenoms'], true)) {
            $doctorant->user()->update(['name' => $doctorant->nomComplet()]);
        }
    }
}
