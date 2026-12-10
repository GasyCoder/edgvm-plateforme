<?php

namespace App\Anomalies\Controles;

use App\Anomalies\AnomalieDetectee;
use App\Anomalies\Controle;
use App\Enums\TypeAnomalie;
use App\Models\Doctorant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Deux dossiers qui semblent être la même personne : même CIN, même téléphone,
 * ou même date de naissance avec un nom proche. Une seule anomalie par paire.
 */
class DoublonProbable implements Controle
{
    /** Écart toléré entre deux noms complets (lettres changées, ajoutées ou retirées) */
    public const DISTANCE_MAX = 2;

    public function detecter(Doctorant $doctorant): array
    {
        $piece = self::piece($doctorant->numero_piece);
        $telephone = $doctorant->user?->telephone;
        $naissance = $doctorant->date_naissance?->toDateString();

        if ($piece === '' && blank($telephone) && $naissance === null) {
            return [];
        }

        $candidats = Doctorant::query()
            ->with('user')
            ->whereKeyNot($doctorant->id)
            ->where(function (Builder $requete) use ($piece, $telephone, $naissance): void {
                if ($piece !== '') {
                    $requete->orWhereRaw("REPLACE(numero_piece, ' ', '') = ?", [$piece]);
                }
                if (filled($telephone)) {
                    $requete->orWhereHas('user', fn (Builder $user) => $user->where('telephone', $telephone));
                }
                if ($naissance !== null) {
                    $requete->orWhereDate('date_naissance', $naissance);
                }
            })
            ->get();

        $trouvees = [];

        foreach ($candidats as $autre) {
            $raisons = [];
            if ($piece !== '' && self::piece($autre->numero_piece) === $piece) {
                $raisons[] = 'numero_piece';
            }
            if (filled($telephone) && $autre->user?->telephone === $telephone) {
                $raisons[] = 'telephone';
            }
            if ($naissance !== null && $autre->date_naissance?->toDateString() === $naissance && self::nomsProches($doctorant, $autre)) {
                $raisons[] = 'naissance_et_nom';
            }
            if ($raisons === []) {
                continue;
            }

            [$premier, $second] = $doctorant->id < $autre->id ? [$doctorant->id, $autre->id] : [$autre->id, $doctorant->id];
            $trouvees[] = new AnomalieDetectee(
                TypeAnomalie::DoublonProbable,
                "doublon_probable:{$premier}:{$second}",
                ['raisons' => $raisons],
                doctorantLieId: $second,
                doctorantId: $premier,
            );
        }

        return $trouvees;
    }

    public static function nomsProches(Doctorant $a, Doctorant $b): bool
    {
        if (self::normaliser($a->nom) !== '' && self::normaliser($a->nom) === self::normaliser($b->nom)) {
            return true;
        }

        return levenshtein(self::normaliser($a->nom.$a->prenoms), self::normaliser($b->nom.$b->prenoms)) <= self::DISTANCE_MAX;
    }

    private static function normaliser(?string $texte): string
    {
        return Str::of((string) $texte)->ascii()->upper()->replaceMatches('/[^A-Z]/', '')->toString();
    }

    /**
     * Numéro de pièce comparable, ou chaîne vide pour une valeur de remplissage
     * (« 0 », « - », erreur de tableur) que plusieurs dossiers partagent sans être la même personne.
     */
    private static function piece(?string $numero): string
    {
        $piece = str_replace(' ', '', (string) $numero);

        if (ValeurTableur::estErreur($piece) || ! preg_match('/[1-9]/', $piece)) {
            return '';
        }

        return $piece;
    }
}
