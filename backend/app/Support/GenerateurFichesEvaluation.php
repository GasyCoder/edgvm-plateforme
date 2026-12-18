<?php

namespace App\Support;

use App\Enums\NiveauDoctorat;
use App\Enums\RoleIntervenant;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\Passage;
use App\Models\ProcesVerbal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;

/**
 * Fiches d'évaluation (une par page A4), identiques à la fiche papier de l'École :
 * vierges (seuls le doctorant, son niveau, son équipe, le titre de la thèse, le directeur et le co-directeur sont imprimés) pour que le comité
 * les remplisse et les signe à la main ; ou remplies d'après un PV saisi, pour imprimer le PV.
 * Chaque fiche porte en bas un QR code vers la plateforme, pour l'authenticité.
 * La fiche d'un passage porte son N° au programme, la date et l'heure de la séance (demandé par l'utilisateur).
 * Un candidat (présentation de projet de thèse) a la même fiche, avec la décision du jury (admis, ajourné, non admis).
 */
class GenerateurFichesEvaluation
{
    /**
     * @param  Collection<int, Passage|Doctorant|ProcesVerbal>  $sources  passages d'une séance, doctorants choisis dans la liste, ou PV saisis
     * @param  bool  $remarquesEcole  imprimer les remarques réservées à l'École doctorale (jamais pour le doctorant)
     */
    public static function generer(Collection $sources, bool $remarquesEcole = true): string
    {
        return self::pdf(self::html($sources, $remarquesEcole));
    }

    /**
     * PDF A4 des fiches déjà mises en page (voir html()).
     */
    public static function pdf(string $html): string
    {
        return Pdf::loadHTML($html)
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
        $plateforme = rtrim((string) config('app.url'), '/');
        $membres = MembreEquipe::query()->orderBy('id')->get();

        return view('proces-verbaux.fiche', [
            'fiches' => $sources->map(fn (Passage|Doctorant|ProcesVerbal $source) => self::fiche($source, $remarquesEcole, $membres))->values(),
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
            'qr' => CodeQr::image($plateforme),
            'plateforme' => preg_replace('#^https?://#', '', $plateforme),
        ])->render();
    }

    /**
     * Ce que la fiche papier demande et que la plateforme connaît déjà.
     * Depuis une séance, les modérateurs et le jury du passage sont imprimés avant leurs signatures.
     * Directeur et co-directeur sont écrits comme dans le répertoire des membres d'équipe (`DirecteurThese::nomOfficiel`).
     *
     * @param  Collection<int, MembreEquipe>|null  $membres  répertoire déjà lu, pour plusieurs fiches
     * @return array{serree: bool, numero_programme: ?int, horaire: ?string, candidature: bool, doctorant: string, niveau: ?string, equipe: ?array{sigle: string, nom: string}, these: ?string, directeur: ?string, co_directeur: ?string, comite: array<int, string>, libelles: array<string, string>, pv: ?array<string, mixed>}
     */
    public static function fiche(Passage|Doctorant|ProcesVerbal $source, bool $remarquesEcole = true, ?Collection $membres = null): array
    {
        $pv = $source instanceof ProcesVerbal ? $source : null;
        $passage = $pv ? $pv->passage : ($source instanceof Passage ? $source : null);
        $doctorant = $pv?->doctorant ?? $passage?->doctorant ?? $source;
        $inscription = $pv ? null : ($passage ? ProcesVerbal::inscriptionPour($passage) : $doctorant->inscriptionConnue());
        $version = $pv?->version ?? ProcesVerbal::versionPour($inscription);
        $equipe = $doctorant->equipeAccueil;
        $candidature = ! $pv && ($passage ? $passage->estCandidature() : $doctorant->estCandidat());
        $membres ??= MembreEquipe::query()->orderBy('id')->get();
        $these = $doctorant->sujet_these ?: $passage?->sujet;
        $coDirecteur = DirecteurThese::nomOfficiel($doctorant->co_directeur, $membres);
        $comite = $passage ? self::comite($passage) : [];

        return [
            'serree' => self::estChargee(! $candidature, (string) $these, (string) $equipe?->nom, $coDirecteur, $comite),
            'numero_programme' => $passage?->seance->numeroDe($passage),
            'horaire' => $passage?->debut->format('d/m/Y à H:i'),
            'candidature' => $candidature,
            'doctorant' => $doctorant->nomComplet(),
            'niveau' => $candidature ? 'Candidature en première année (D1)' : ($pv
                ? self::niveauEnLettres(NiveauDoctorat::tryFrom((string) $pv->niveau), $pv->est_derogation)
                : self::niveauEnLettres($inscription?->niveau, (bool) $inscription?->est_derogation)),
            'equipe' => $equipe ? ['sigle' => $equipe->sigle, 'nom' => $equipe->nom] : null,
            'these' => $these,
            'directeur' => DirecteurThese::nomOfficiel($doctorant->directeur_these, $membres),
            'co_directeur' => $coDirecteur,
            'comite' => $comite,
            'libelles' => $version->libelles(),
            'pv' => $pv ? self::valeurs($pv, $remarquesEcole) : null,
        ];
    }

    /**
     * Fiche de doctorant dont les textes prennent trop de lignes pour la présentation aérée (elle passerait sur deux pages).
     *
     * @param  array<int, string>  $comite
     */
    private static function estChargee(bool $doctorant, string $these, string $equipe, ?string $coDirecteur, array $comite): bool
    {
        $lignes = ceil((mb_strlen($these) + 20) / 60) + ceil((mb_strlen($equipe) + 8) / 80) + ($coDirecteur ? 1 : 0)
            + array_sum(array_map(fn (array $rangee): float => 1 + ceil(max(array_map(mb_strlen(...), $rangee)) / 34), array_chunk($comite, 2)));

        return $doctorant && $lignes >= 9;
    }

    /**
     * Ce que la scolarité a saisi, placé dans les cases de la fiche comme le comité l'aurait écrit à la main.
     *
     * @return array{avis_rapport: ?string, avis_document: ?string, avis_comite: string, credits: ?int, remarques_rapport: array<int, string>, formations: ?string, remarques_ecole: ?string, remarques_generales: array<int, string>, observation: ?string, sans_decision: bool, admis: ?bool, decision: ?string, date: array{0: string, 1: string, 2: string}}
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
            'sans_decision' => $pv->concerneDerogation(),
            'admis' => $pv->ajourne ? null : $pv->admis,
            'decision' => $pv->decision_texte ?: ($pv->ajourne ? $pv->decisionConseil() : null),
            'date' => [$pv->evalue_le->format('d'), $pv->evalue_le->format('m'), $pv->evalue_le->format('Y')],
        ];
    }

    /**
     * Niveau en toutes lettres : « Doctorant en deuxième année (D2) », ou la dérogation.
     */
    public static function niveauEnLettres(?NiveauDoctorat $niveau, bool $derogation): ?string
    {
        if ($niveau === null) {
            return null;
        }

        if ($derogation) {
            return 'Doctorant en dérogation (au-delà de la troisième année)';
        }

        $annee = match ($niveau) {
            NiveauDoctorat::D1 => 'première',
            NiveauDoctorat::D2 => 'deuxième',
            NiveauDoctorat::D3 => 'troisième',
        };

        return "Doctorant en {$annee} année ({$niveau->value})";
    }

    /**
     * @return array<int, string>
     */
    private static function comite(Passage $passage): array
    {
        $roles = RoleIntervenant::lisibles($passage->seance->type);

        return $passage->intervenants
            ->filter(fn (MembreEquipe $membre) => in_array(RoleIntervenant::from($membre->pivot->role), $roles, true))
            ->map(fn (MembreEquipe $membre) => $membre->nomAvecTitre().' ('.RoleIntervenant::from($membre->pivot->role)->libelle().')')
            ->values()
            ->all();
    }
}
