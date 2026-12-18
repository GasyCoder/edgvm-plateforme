<?php

namespace App\Support;

use App\Enums\DecisionCandidature;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\Passage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Liste des candidats (Évaluations > Candidats, demandée par l'utilisateur), sur le modèle de l'École : N° et nom et prénom(s),
 * par ordre alphabétique, en A4 portrait, sans référence de dossier, université ni diplôme (retirés à la demande de l'utilisateur).
 * Tous admis : « Liste des candidats autorisés à s'inscrire en première année de thèse (D1) », avec la signature et le cachet du directeur ;
 * celle de l'année (`admisDeLAnnee`) est jointe à l'e-mail d'admission.
 */
class ListeCandidats
{
    /** Hauteur des lignes et texte, de la plus aérée à la plus serrée : la première qui tient sur une page est gardée. */
    private const PRESENTATIONS = ['aere', 'moyen', 'serre', 'dense'];

    /**
     * @param  Collection<int, array{numero: int, nom: string}>  $lignes
     */
    private function __construct(private readonly Collection $lignes, private readonly bool $admis) {}

    /**
     * Une ligne par candidat (une personne présentée deux fois n'est écrite qu'une fois), par ordre alphabétique.
     *
     * @param  Collection<int, Passage>  $passages
     */
    public static function pour(Collection $passages): self
    {
        $passages = $passages->toBase();
        $lignes = $passages->pluck('doctorant')->unique('id')
            ->map(fn (Doctorant $doctorant): string => $doctorant->nomComplet())
            ->sortBy(fn (string $nom): string => Str::lower(Str::ascii($nom)), SORT_NATURAL)
            ->values()->map(fn (string $nom, int $index): array => ['numero' => $index + 1, 'nom' => $nom]);

        return new self($lignes, $passages->isNotEmpty() && $passages->every(fn (Passage $passage): bool => $passage->decision === DecisionCandidature::Admis));
    }

    /**
     * Tous les candidats déclarés admis par le jury pour l'année en cours, déjà devenus doctorants ou non :
     * la même liste pour chacun, quel que soit l'ordre des admissions. Null si ce doctorant n'y figure pas.
     */
    public static function admisDeLAnnee(Doctorant $doctorant): ?self
    {
        $annee = AnneeUniversitaire::courante();
        if ($annee === null) {
            return null;
        }

        $passages = Passage::query()->candidatures()
            ->where('decision', DecisionCandidature::Admis->value)
            ->whereHas('seance', fn (Builder $seance) => $seance->where(fn (Builder $q) => $q
                ->where('annee_universitaire_id', $annee->id)
                ->orWhere(fn (Builder $sansAnnee) => $sansAnnee->whereNull('annee_universitaire_id')->whereDate('date', '>=', $annee->debut))))
            ->with('doctorant')->get();

        return $passages->contains('doctorant_id', $doctorant->id) ? self::pour($passages) : null;
    }

    /**
     * @return Collection<int, array{numero: int, nom: string}>
     */
    public function lignes(): Collection
    {
        return $this->lignes;
    }

    public function titre(): string
    {
        return $this->admis ? "Liste des candidats autorisés à s'inscrire en première année de thèse (D1)" : 'Liste des candidats au doctorat';
    }

    public function nomFichier(): string
    {
        return ($this->admis ? 'liste-des-candidats-admis' : 'liste-des-candidats').'-'.now()->toDateString().'.pdf';
    }

    public function html(string $presentation = self::PRESENTATIONS[0]): string
    {
        $annee = AnneeUniversitaire::courante()?->libelle;
        $titre = $this->titre().($annee ? " pour l'année universitaire {$annee}" : '');

        return view('evaluations.liste-candidats', [
            'titre' => array_map(Str::upper(...), array_filter([
                ...($this->admis ? ["Liste des candidats autorisés à s'inscrire", 'en première année de thèse (D1)'] : [$this->titre()]),
                $annee ? "pour l'année universitaire {$annee}" : null,
            ])),
            'lignes' => $this->lignes,
            'arrete' => $this->arrete(),
            'presentation' => $presentation,
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
            'qr' => CodeQr::image(ListeDoctorants::adresseSignee($titre, $this->lignes->count(), 'c')),
            'ville' => ReglagesActes::texte('ville'),
            'fait_le' => GabaritActe::dateLongue(now()),
            'fonction' => ReglagesActes::texte('signataire_fonction'),
            'signature' => $this->admis ? ReglagesActes::dataUri(ReglagesActes::image('signature'), 'signature') : null,
            'nom' => ReglagesActes::texte('signataire_nom'),
            'grade' => ReglagesActes::texte('signataire_titre'),
            'afficher_nom' => ReglagesActes::afficherNom(),
        ])->render();
    }

    /** « Arrêté la présente liste au nombre de trente-neuf (39) candidats. », comme sur la liste de l'École. */
    private function arrete(): string
    {
        $nombre = $this->lignes->count();
        $lettres = class_exists(\NumberFormatter::class) ? (string) (new \NumberFormatter('fr', \NumberFormatter::SPELLOUT))->format($nombre) : '';

        return 'Arrêté la présente liste au nombre de '.($lettres === '' ? $nombre : "{$lettres} ({$nombre})").' candidat'.($nombre > 1 ? 's' : '').'.';
    }

    /** Une seule page si possible ; sinon la présentation aérée, l'en-tête et le titre étant répétés sur chaque feuille. */
    public function pdf(): string
    {
        foreach (self::PRESENTATIONS as $presentation) {
            $pdf = $this->dessiner($presentation);
            if ($pdf->getDomPDF()->getCanvas()->get_page_count() === 1) {
                return $pdf->output();
            }
        }

        $pdf = $this->dessiner(self::PRESENTATIONS[0]);
        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(505, 822, 'Page {PAGE_NUM} sur {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('Times-Roman'), 8, [0.35, 0.35, 0.35]);

        return $pdf->output();
    }

    /** Dessinée une fois pour tous les e-mails d'admission, tant que la liste, la date et la signature ne changent pas. */
    public function pdfEnMemoire(): string
    {
        return (string) base64_decode(Cache::remember('liste-candidats:'.hash('sha256', $this->html()), now()->addDay(), fn (): string => base64_encode($this->pdf())));
    }

    private function dessiner(string $presentation): \Barryvdh\DomPDF\PDF
    {
        $pdf = Pdf::loadHTML($this->html($presentation))
            ->setPaper('a4', 'portrait')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Times-Roman']);
        $pdf->render();

        return $pdf;
    }
}
