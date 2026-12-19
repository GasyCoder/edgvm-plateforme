<?php

namespace App\Support;

/**
 * Demande de dérogation en Word : mêmes textes et même page que le PDF (vue derogations.demande). Les motifs s'écrivent dans des cadres,
 * les cases se cochent d'un clic.
 */
class DemandeDerogationWord
{
    private const VERT = '14563F';

    private const FILETS = '8D9992';

    /** Largeur du texte, en centimètres (A4 moins les marges) */
    private const LARGEUR = 17.4;

    private const MARGES = ['haut' => 1.0, 'bas' => 1.9, 'cotes' => 1.8];

    /**
     * @param  array<string, float|int>  $p  voir DemandeDerogation::PRESENTATIONS
     */
    private function __construct(private readonly array $p) {}

    /**
     * @param  array<string, mixed>  $contenu  voir DemandeDerogation::contenu()
     * @param  array<string, float|int>  $presentation
     */
    public static function ecrire(array $contenu, array $presentation): string
    {
        [$entete, $images] = FichesResultat::enteteWord(compact: true);

        return FichierWord::ecrire([
            ['corps' => (new self($presentation))->page($contenu), 'marges' => self::MARGES, ...FichesResultat::piedWord(null)],
        ], $entete, $images, 'Demande de dérogation');
    }

    /**
     * @param  array<string, mixed>  $c
     */
    private function page(array $c): string
    {
        $demi = self::LARGEUR / 2;
        $cadre = fn (string $titre, float $hauteur): string => $this->ligne("{$titre} :", ['gras' => true], ['avant' => 6, 'apres' => 2, 'solidaire' => true])
            .FichierWord::grille([self::LARGEUR], [['hauteur' => $hauteur, 'cellules' => [['haut' => true, 'contenu' => $this->ligne('', options: ['avant' => 2])]]]], self::FILETS);
        $signatures = [];
        foreach ($c['signatures'] as $titre => $mention) {
            $signatures[] = ['haut' => true, 'contenu' => $this->ligne($titre, ['gras' => true, 'couleur' => self::VERT], ['avant' => 3]).($mention === '' ? '' : $this->ligne($mention, options: ['avant' => 2])).$this->ligne('Date et signature :', options: ['avant' => 2])];
        }

        return $this->ligne('DEMANDE DE DÉROGATION', ['gras' => true, 'taille' => 14, 'couleur' => self::VERT], ['alignement' => 'center'])
            .$this->ligne("Année universitaire {$c['annee']}", options: ['alignement' => 'center', 'apres' => 6])

            .FichierWord::grille([9.6, 7.8], [['cellules' => [
                ['haut' => true, 'contenu' => implode('', array_map(fn (string $libelle, string $valeur): string => FichierWord::champs([["{$libelle} :", $valeur, 9.1]], $this->style(), ['avant' => $this->p['espace'] - 1.5]), array_keys($c['identite']), $c['identite']))],
                ['haut' => true, 'contenu' => FichierWord::champs([["{$c['ville']}, le", '', 7.3]], $this->style(), ['avant' => 2.5, 'apres' => 10])
                    .implode('', array_map(fn (string $texte, int $rang): string => $this->ligne($texte, ['gras' => $rang === 1], ['avant' => 1]), $c['destinataire'], array_keys($c['destinataire'])))],
            ]]], 'FFFFFF')

            .$this->paragraphe([['Objet : ', true], [$c['objet'], false]], ['avant' => 8])
            .$this->ligne($c['appel'], options: ['avant' => 7])
            .$this->ligne($c['demande'], options: ['avant' => 5, 'alignement' => 'both'])
            .implode('', array_map(fn (string $libelle, string $valeur): string => FichierWord::champs([["{$libelle} :", $valeur, self::LARGEUR]], $this->style(), ['avant' => $this->p['espace'] - 0.5]), array_keys($c['these']), $c['these']))
            .$cadre($c['motif'], $this->p['motif'])
            .$cadre($c['avancement'], $this->p['avancement'])
            .$this->paragraphe([['Durée demandée : ', true], [implode('   ', array_map(fn (int $mois): string => "☐{$mois} mois", $c['durees'])), false]], ['avant' => 7])
            .FichierWord::champs([['Soutenance prévue en (mois et année) :', '', 11]], $this->style(), ['avant' => 5])
            .$this->ligne($c['politesse'], options: ['avant' => 7, 'apres' => 6])
            .FichierWord::grille([$demi, $demi], [['hauteur' => $this->p['signatures'], 'cellules' => $signatures]], self::FILETS);
    }

    /**
     * @param  list<array{0: string, 1: bool}>  $morceaux  texte, en gras ou non
     * @param  array<string, mixed>  $options
     */
    private function paragraphe(array $morceaux, array $options): string
    {
        return FichierWord::paragraphe(implode('', array_map(fn (array $m): string => FichierWord::morceauAvecCases($m[0], $this->style(['gras' => $m[1]])), $morceaux)), $options);
    }

    /**
     * @param  array<string, mixed>  $style
     * @param  array<string, mixed>  $options
     */
    private function ligne(string $texte, array $style = [], array $options = []): string
    {
        return FichierWord::paragraphe(FichierWord::morceau($texte, $this->style($style)), $options);
    }

    /**
     * @param  array<string, mixed>  $style
     * @return array<string, mixed>
     */
    private function style(array $style = []): array
    {
        return ['taille' => $this->p['taille'], 'police' => 'Arial', ...$style];
    }
}
