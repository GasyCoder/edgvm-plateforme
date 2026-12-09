<?php

namespace App\Support;

use App\Enums\RoleIntervenant;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;

/**
 * Fiches d'évaluation (une par page A4), identiques à la fiche papier de l'École :
 * vierges (seuls le nom du doctorant, le titre de la thèse et le directeur sont imprimés) pour que le comité
 * les remplisse et les signe à la main ; ou remplies d'après un PV saisi, pour imprimer le PV.
 */
class GenerateurFichesEvaluation
{
    /**
     * @param  Collection<int, Passage|Doctorant|ProcesVerbal>  $sources  passages d'une séance, doctorants choisis dans la liste, ou PV saisis
     * @param  bool  $remarquesEcole  imprimer les remarques réservées à l'École doctorale (jamais pour le doctorant)
     */
    public static function generer(Collection $sources, bool $remarquesEcole = true): string
    {
        return Pdf::loadHTML(self::html($sources, $remarquesEcole))
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Times-Roman'])
            ->output();
    }

    /**
     * @param  Collection<int, Passage|Doctorant|ProcesVerbal>  $sources
     */
    public static function html(Collection $sources, bool $remarquesEcole = true): string
    {
        @set_time_limit(300);

        return view('proces-verbaux.fiche', [
            'fiches' => $sources->map(fn (Passage|Doctorant|ProcesVerbal $source) => self::fiche($source, $remarquesEcole))->values(),
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
        ])->render();
    }

    /**
     * Ce que la fiche papier demande et que la plateforme connaît déjà.
     * Depuis une séance, les modérateurs et le jury du passage sont imprimés avant leurs signatures.
     *
     * @return array{doctorant: string, these: ?string, directeur: ?string, comite: array<int, string>, libelles: array<string, string>, pv: ?array<string, mixed>}
     */
    public static function fiche(Passage|Doctorant|ProcesVerbal $source, bool $remarquesEcole = true): array
    {
        $pv = $source instanceof ProcesVerbal ? $source : null;
        $passage = $pv ? $pv->passage : ($source instanceof Passage ? $source : null);
        $doctorant = $pv?->doctorant ?? $passage?->doctorant ?? $source;
        $version = $pv?->version ?? ProcesVerbal::versionPour($passage ? ProcesVerbal::inscriptionPour($passage) : $doctorant->inscriptionCourante);

        return [
            'doctorant' => $doctorant->nomComplet(),
            'these' => $doctorant->sujet_these ?: $passage?->sujet,
            'directeur' => $doctorant->directeur_these,
            'comite' => $passage ? self::comite($passage) : [],
            'libelles' => $version->libelles(),
            'pv' => $pv ? self::valeurs($pv, $remarquesEcole) : null,
        ];
    }

    /**
     * Ce que la scolarité a saisi, placé dans les cases de la fiche comme le comité l'aurait écrit à la main.
     *
     * @return array{avis_rapport: ?string, avis_document: ?string, avis_comite: string, credits: ?int, remarques_rapport: array<int, string>, formations: ?string, remarques_ecole: ?string, remarques_generales: array<int, string>, observation: ?string, date: array{0: string, 1: string, 2: string}}
     */
    private static function valeurs(ProcesVerbal $pv, bool $remarquesEcole): array
    {
        $pluriel = fn (int $nombre, string $mot) => str_pad((string) $nombre, 2, '0', STR_PAD_LEFT).' '.$mot.($nombre > 1 ? 's' : '');

        return [
            'avis_rapport' => $pv->avis_rapport?->value,
            'avis_document' => $pv->avis_document?->value,
            'avis_comite' => $pv->avis_comite->value,
            'credits' => $pv->credits_accordes,
            'remarques_rapport' => array_values(array_filter([
                $pv->articles_publies !== null ? $pluriel($pv->articles_publies, 'article').' publié'.($pv->articles_publies > 1 ? 's' : '') : null,
                $pv->remarques_rapport,
            ])),
            'formations' => $pv->formations_suivies !== null ? $pluriel($pv->formations_suivies, 'formation') : null,
            'remarques_ecole' => $remarquesEcole ? $pv->remarques_ecole : null,
            'remarques_generales' => array_values(array_filter([
                $pv->remarques_generales,
                $pv->derogation_a_deposer ? 'Demande de dérogation à déposer.' : null,
            ])),
            'observation' => $pv->observation_comite,
            'date' => [$pv->evalue_le->format('d'), $pv->evalue_le->format('m'), $pv->evalue_le->format('Y')],
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function comite(Passage $passage): array
    {
        $roles = RoleIntervenant::pour($passage->seance->type);

        return $passage->intervenants
            ->filter(fn (MembreEquipe $membre) => in_array(RoleIntervenant::from($membre->pivot->role), $roles, true))
            ->map(fn (MembreEquipe $membre) => $membre->nomAvecTitre().' ('.RoleIntervenant::from($membre->pivot->role)->libelle().')')
            ->values()
            ->all();
    }
}
