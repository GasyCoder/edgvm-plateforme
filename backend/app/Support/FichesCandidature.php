<?php

namespace App\Support;

use App\Actions\AdmettreCandidat;
use App\Enums\RoleIntervenant;
use App\Models\Acte;
use App\Models\MembreEquipe;
use App\Models\ModeleActe;
use App\Models\Passage;
use App\Models\Seance;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Fiches d'évaluation de candidature à remettre au jury d'une présentation de projet, une par passage :
 * modèle « fiche-evaluation-candidature » pré-rempli (candidat, sujet, encadrants, équipe, date et heure, examinateurs),
 * décisions laissées en pointillés. Rien n'est délivré ni numéroté : la fiche officielle l'est à l'admission.
 */
class FichesCandidature
{
    public const POINTILLES = '..............................................................';

    public const POINTILLES_DATE = '..............................';

    /**
     * @param  Collection<int, Passage>  $passages
     */
    public static function generer(Collection $passages): string
    {
        return GenerateurPdfActes::generer(self::actes($passages), vierge: true);
    }

    /**
     * @param  Collection<int, Passage>  $passages
     */
    public static function html(Collection $passages): string
    {
        return GenerateurPdfActes::html(self::actes($passages), vierge: true);
    }

    /**
     * Modalité de l'audition d'après le lieu de la séance.
     */
    public static function modalite(?Seance $seance): string
    {
        $lieu = Str::lower(Str::ascii((string) $seance?->lieu));

        return Str::contains($lieu, ['en ligne', 'visio', 'distance']) ? 'EN LIGNE' : 'PRESENTIEL';
    }

    /**
     * Les trois premiers membres du jury du passage, dans l'ordre d'affectation, nom précédé du grade.
     *
     * @return Collection<int, string>
     */
    public static function examinateurs(Passage $passage): Collection
    {
        return $passage->intervenants()->wherePivot('role', RoleIntervenant::Jury->value)->orderBy('intervenants_passage.id')->get()
            ->map(fn (MembreEquipe $membre) => $membre->nomAvecTitre())->take(3)->values();
    }

    /**
     * @param  Collection<int, Passage>  $passages
     * @return Collection<int, Acte>
     */
    private static function actes(Collection $passages): Collection
    {
        $modele = ModeleActe::query()->where('code', AdmettreCandidat::MODELE_FICHE)->first()
            ?? throw new HttpException(422, 'Le modèle « Fiche d\'évaluation de candidature » n\'existe plus dans les modèles d\'actes.');
        $ville = ReglagesActes::texte('ville');
        $signataire = ReglagesActes::instantane(false);

        return $passages->map(function (Passage $passage) use ($modele, $ville, $signataire): Acte {
            $jury = self::examinateurs($passage);
            $valeurs = GabaritActe::valeurs($passage->doctorant, null, null, $modele, [
                'date_audition' => $passage->debut->toDateString(),
                'heure_audition' => $passage->debut->format('H:i'),
                'examinateur_1' => $jury[0] ?? self::POINTILLES,
                'examinateur_2' => $jury[1] ?? self::POINTILLES,
                'examinateur_3' => $jury[2] ?? self::POINTILLES,
                'decision_examinateurs' => self::POINTILLES,
                'decision_conseil' => self::POINTILLES,
                'modalite_audition' => self::modalite($passage->seance),
            ], '', now(), $ville);

            return new Acte([
                'numero' => '',
                'code_verification' => 'fiche-jury',
                'titre' => GabaritActe::remplir($modele->titre, $valeurs, html: false),
                'contenu' => NettoyeurHtml::nettoyer(GabaritActe::remplir($modele->corps, $valeurs)),
                'signataire' => $signataire,
                'delivre_le' => now(),
            ]);
        });
    }
}
