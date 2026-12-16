<?php

namespace App\Anomalies;

use App\Anomalies\Controles\DerogationProbable;
use App\Anomalies\Controles\DoublonProbable;
use App\Anomalies\Controles\MiseEnForme;
use App\Anomalies\Controles\PrenomManquant;
use App\Anomalies\Controles\TheseIncomplete;
use App\Anomalies\Controles\TypeInscription;
use App\Anomalies\Controles\ValeurTableur;
use App\Enums\StatutAnomalie;
use App\Models\Anomalie;
use App\Models\Doctorant;
use App\Support\ResultatsEnAttente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Tient la table des anomalies à jour pour un dossier ou pour tous : nouvelles anomalies créées,
 * anomalies réparées rouvertes si le problème revient, anomalies disparues closes. Une anomalie ignorée n'est jamais rouverte.
 */
class ControleAnomalies
{
    /** @var array<int, class-string<Controle>> */
    public const CONTROLES = [
        ValeurTableur::class, MiseEnForme::class, TypeInscription::class, PrenomManquant::class,
        TheseIncomplete::class, DoublonProbable::class, DerogationProbable::class,
    ];

    private static int $suspensions = 0;

    /** @var array<int, true> dossiers déjà prévus pour un recontrôle à la fin de la transaction */
    private static array $prevus = [];

    /**
     * Recontrôle un dossier une fois la transaction validée (une seule fois même si plusieurs enregistrements le touchent),
     * sauf pendant un traitement de masse.
     */
    public static function apresEnregistrement(?Doctorant $doctorant): void
    {
        if ($doctorant === null || ! $doctorant->exists || self::estSuspendu() || isset(self::$prevus[$doctorant->id])) {
            return;
        }

        $id = $doctorant->id;
        self::$prevus[$id] = true;
        DB::afterCommit(function () use ($id): void {
            unset(self::$prevus[$id]);
            $doctorant = Doctorant::query()->find($id);
            if ($doctorant) {
                /* Toujours d'après le dossier réel, même si le doctorant modifie lui-même le sien */
                ResultatsEnAttente::masquer(fn () => app(self::class)->controler($doctorant), false);
            }
        });
    }

    public function controler(Doctorant $doctorant): void
    {
        $doctorant->loadMissing(['user', 'inscriptions.anneeUniversitaire']);
        $detectees = collect(self::CONTROLES)->flatMap(fn (string $controle) => app($controle)->detecter($doctorant));
        $existantes = Anomalie::query()->whereIn('cle', $detectees->pluck('cle')->all())->get()->keyBy('cle');

        foreach ($detectees as $detectee) {
            $this->enregistrer($detectee, $doctorant, $existantes->get($detectee->cle));
        }

        Anomalie::query()
            ->where('origine', Anomalie::ORIGINE_CONTROLE)
            ->aTraiter()
            ->where(fn (Builder $requete) => $requete->where('doctorant_id', $doctorant->id)->orWhere('doctorant_lie_id', $doctorant->id))
            ->whereNotIn('cle', $detectees->pluck('cle')->all())
            ->get()
            ->each(fn (Anomalie $anomalie) => $anomalie->marquerTraitee('disparue', null));
    }

    /**
     * Contrôle tous les dossiers ; renvoie le nombre de dossiers contrôlés.
     */
    public function controlerTout(): int
    {
        $nombre = 0;
        Doctorant::query()->with(['user', 'inscriptions.anneeUniversitaire'])->chunkById(100, function ($doctorants) use (&$nombre): void {
            foreach ($doctorants as $doctorant) {
                $this->controler($doctorant);
                $nombre++;
            }
        });

        return $nombre;
    }

    /**
     * Exécute un traitement de masse (import) sans recontrôle à chaque enregistrement.
     *
     * @template T
     *
     * @param  callable(): T  $traitement
     * @return T
     */
    public static function suspendre(callable $traitement): mixed
    {
        self::$suspensions++;

        try {
            return $traitement();
        } finally {
            self::$suspensions--;
        }
    }

    public static function estSuspendu(): bool
    {
        return self::$suspensions > 0;
    }

    private function enregistrer(AnomalieDetectee $detectee, Doctorant $doctorant, ?Anomalie $existante): void
    {
        if ($existante === null) {
            Anomalie::query()->create([
                'type' => $detectee->type,
                'doctorant_id' => $detectee->doctorantId ?? $doctorant->id,
                'doctorant_lie_id' => $detectee->doctorantLieId,
                'cle' => $detectee->cle,
                'details' => $detectee->details,
                'origine' => Anomalie::ORIGINE_CONTROLE,
                'statut' => StatutAnomalie::ATraiter,
                'detectee_le' => now(),
            ]);

            return;
        }

        if ($existante->statut === StatutAnomalie::Ignoree) {
            return;
        }

        $existante->update([
            'details' => $detectee->details,
            ...($existante->statut === StatutAnomalie::Reparee
                ? ['statut' => StatutAnomalie::ATraiter, 'action' => null, 'traitee_par' => null, 'traitee_le' => null, 'detectee_le' => now()]
                : []),
        ]);
    }
}
