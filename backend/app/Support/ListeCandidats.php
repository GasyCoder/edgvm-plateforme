<?php

namespace App\Support;

use App\Enums\DecisionCandidature;
use App\Models\AnneeUniversitaire;
use App\Models\Doctorant;
use App\Models\Passage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Liste des candidats d'Évaluations > Candidats (demandée par l'utilisateur) : N°, nom et prénom(s), université ou diplôme,
 * par ordre alphabétique, en A4 portrait, avec l'en-tête de l'École, un QR code (`ListeDoctorants::adresseSignee`) et la signature.
 * Référence du dossier (« D001/26 ») en colonne dès qu'un candidat en a une ; jamais de matricule, de coordonnées ni de décision du jury.
 */
class ListeCandidats
{
    /**
     * @param  Collection<int, array{numero: int, nom: string, reference: ?string, diplome: string, universite: string}>  $lignes
     */
    private function __construct(private readonly Collection $lignes, private readonly string $titre) {}

    /**
     * Une ligne par candidat (une personne présentée deux fois n'est écrite qu'une fois), par ordre alphabétique.
     * Titre « Liste des candidats admis au doctorat » quand tous sont admis.
     *
     * @param  Collection<int, Passage>  $passages
     */
    public static function pour(Collection $passages): self
    {
        $passages = $passages->toBase();
        $tousAdmis = $passages->isNotEmpty() && $passages->every(fn (Passage $passage): bool => $passage->decision === DecisionCandidature::Admis);
        $lignes = $passages->pluck('doctorant')->unique('id')
            ->map(fn (Doctorant $doctorant): array => ['nom' => $doctorant->nomComplet(), 'reference' => $doctorant->reference_dossier, ...self::diplome($doctorant)])
            ->sortBy(fn (array $ligne): string => Str::lower(Str::ascii($ligne['nom'])), SORT_NATURAL)
            ->values()->map(fn (array $ligne, int $index): array => ['numero' => $index + 1, ...$ligne]);

        return new self($lignes, $tousAdmis ? 'Liste des candidats admis au doctorat' : 'Liste des candidats au doctorat');
    }

    /**
     * Diplôme et université du dossier ; à défaut, la ligne « Diplôme : » des observations (candidatures importées).
     *
     * @return array{diplome: string, universite: string}
     */
    public static function diplome(Doctorant $doctorant): array
    {
        $diplome = trim((string) $doctorant->diplome);
        $universite = trim((string) $doctorant->universite_diplome);
        if ($diplome === '' && $universite === '' && preg_match('/^\s*Dipl[oô]me\s*:\s*(.+)$/miu', (string) $doctorant->observation, $morceaux)) {
            $diplome = trim($morceaux[1]);
        }

        return ['diplome' => $diplome, 'universite' => $universite];
    }

    /**
     * @return Collection<int, array{numero: int, nom: string, reference: ?string, diplome: string, universite: string}>
     */
    public function lignes(): Collection
    {
        return $this->lignes;
    }

    public function titre(): string
    {
        return $this->titre;
    }

    public function nomFichier(): string
    {
        return Str::slug($this->titre).'-'.now()->toDateString().'.pdf';
    }

    public function html(): string
    {
        $annee = AnneeUniversitaire::courante()?->libelle;
        $nombre = $this->lignes->count();

        return view('evaluations.liste-candidats', [
            'titre' => Str::upper($this->titre),
            'precisions' => ($annee ? "Année universitaire {$annee} : " : '').$nombre.' candidat'.($nombre > 1 ? 's' : '').' au '.GabaritActe::dateLongue(now()),
            'lignes' => $this->lignes,
            'references' => $this->lignes->contains(fn (array $ligne): bool => filled($ligne['reference'])),
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
            'qr' => CodeQr::image(ListeDoctorants::adresseSignee($this->titre, $nombre, 'c')),
            'ville' => ReglagesActes::texte('ville'),
            'fait_le' => GabaritActe::dateLongue(now()),
            'fonction' => ReglagesActes::texte('signataire_fonction'),
            'directeur' => ReglagesApplication::directeurAvecGrade(),
        ])->render();
    }

    /** A4 portrait ; l'en-tête, le titre et le QR code sont sur chaque feuille. */
    public function pdf(): string
    {
        $pdf = Pdf::loadHTML($this->html())
            ->setPaper('a4', 'portrait')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica']);
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_text(505, 815, 'Page {PAGE_NUM} sur {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('Helvetica'), 7.5, [0.35, 0.35, 0.35]);

        return $pdf->output();
    }
}
