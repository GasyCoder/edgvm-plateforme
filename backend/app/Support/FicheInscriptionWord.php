<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Fiche d'inscription en Word : mêmes rubriques et mêmes deux pages que le PDF (vue inscriptions.fiche, à garder identique), à remplir
 * à l'écran ou à la main. Les cases se cochent d'un clic.
 */
class FicheInscriptionWord
{
    private const VERT = '14563F';

    private const FILETS = '8D9992';

    /** Largeur du texte, en centimètres (A4 moins les marges) */
    private const LARGEUR = 18.2;

    private const MARGES = ['haut' => 0.8, 'bas' => 2.3, 'cotes' => 1.4];

    /** Cellules du tableau d'encadrement : celles que le dossier connaît, et celles à écrire */
    private const ENCADREMENT = ['nom' => 'Nom et prénom(s)', 'grade' => 'Grade', 'part' => "Part de l'encadrement", 'telephone' => 'Téléphone', 'email' => 'E-mail',
        'laboratoire' => "Laboratoire d'accueil", 'responsable' => 'Responsable du laboratoire', 'etablissement' => 'Établissement'];

    private function __construct(private readonly float $taille, private readonly float $avant) {}

    /**
     * @param  Collection<int, array<string, mixed>>  $fiches  voir FicheInscription::contenu()
     * @param  Collection<int, string>  $sigles
     * @param  ?array<string, string>  $compte
     */
    public static function ecrire(Collection $fiches, Collection $sigles, ?array $compte, ?Carbon $date_limite): string
    {
        [$entete, $images] = FichesResultat::enteteWord(compact: true);

        $sections = $fiches->flatMap(function (array $fiche) use ($sigles, $compte, $date_limite): array {
            $pied = FichesResultat::piedWord($fiche['adresse'], hauteurQr: 1.35);

            return [
                ['corps' => (new self($fiche['serre'] ? 9 : 9.5, $fiche['serre'] ? 3 : 5))->premierePage($fiche, $sigles), 'marges' => self::MARGES, ...$pied],
                ['corps' => (new self($fiche['charge'] ? 8.5 : 9.5, $fiche['charge'] ? 3 : 5))->deuxiemePage($fiche, $compte, $date_limite), 'marges' => self::MARGES, 'sans_entete' => true, ...$pied],
            ];
        });

        return FichierWord::ecrire($sections->all(), $entete, $images, $fiches->count() > 1 ? "Fiches d'inscription" : "Fiche d'inscription");
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  Collection<int, string>  $sigles
     */
    private function premierePage(array $fiche, Collection $sigles): string
    {
        $v = $fiche['v'];
        $coche = fn (bool $oui): string => $oui ? '☒' : '☐';

        return $this->ligne("FICHE D'INSCRIPTION EN DOCTORAT", ['gras' => true, 'taille' => 14, 'couleur' => self::VERT], ['alignement' => 'center'])
            .$this->ligne($fiche['titre_niveau'].($fiche['derogation'] ? ', avec dérogation' : ''), ['gras' => true, 'taille' => 11], ['alignement' => 'center'])
            .$this->ligne('Année universitaire '.$fiche['annee'], ['taille' => 9.5], ['alignement' => 'center'])

            .$this->rubrique('1. Inscription')
            .(! $fiche['premiere'] || $v['matricule'] !== '' ? $this->champs([["N° d'inscription :", $v['matricule'], self::LARGEUR]]) : '')
            .$this->champs([["Transfert : ☐Non   ☐Oui, établissement d'origine :", '', self::LARGEUR]])
            .$this->champs([['☐Cotutelle internationale (joindre la proposition de convention), pays :', '', 13], ['établissement :', '', self::LARGEUR]])
            .$this->champs([['☐Dérogation de diplôme', ' ', self::LARGEUR]])

            .$this->rubrique('2. État civil')
            .$this->champs([['Nom et prénom(s) :', $v['nom'], self::LARGEUR]])
            .$this->champs([['Né(e) le :', $v['ne_le'], 4.6], ['à :', $v['ne_a'], 11.6], ['Nationalité :', $v['nationalite'], self::LARGEUR]])
            .$this->champs([['Adresse :', $v['adresse'], self::LARGEUR]])
            .$this->champs([['Téléphone :', $v['telephone'], 6.6], ['E-mail :', $v['email'], self::LARGEUR]])

            .$this->rubrique("3. Titre d'accès au doctorat")
            .$this->champs([[$coche($v['est_master']).'Master   '.$coche($v['diplome'] !== '' && ! $v['est_master']).'Autre diplôme, intitulé :', $v['diplome'], self::LARGEUR]])
            .$this->champs([["Année d'obtention :", '', 5.5], ['Établissement :', $v['universite_diplome'], self::LARGEUR]])
            .($fiche['premiere']
                ? $this->champs([['Déjà inscrit(e) en doctorat : ☐Non   ☐Oui, établissement :', '', 13.2], ['première année :', '', self::LARGEUR]])
                    .$this->champs([["Nombre d'inscriptions :", '', 5.5], ['Motif : ☐Abandon   ☐Autre :', '', self::LARGEUR]])
                : $this->champs([['Année de première inscription en doctorat :', '', 9.2], ["Nombre d'inscriptions en doctorat :", '', self::LARGEUR]]))

            .$this->rubrique('4. Thèse')
            .$this->champs([['Sujet :', $v['sujet'], self::LARGEUR]])
            .($v['sujet'] === '' ? $this->champs([['', '', self::LARGEUR]]) : '')
            .($v['equipe'] !== ''
                ? $this->champs([["Équipe d'accueil :", $v['equipe'], self::LARGEUR]])
                : $this->ligne("Équipe d'accueil : ".$sigles->map(fn (string $sigle): string => "☐{$sigle}")->implode('   '), options: ['avant' => $this->avant]))

            .$this->rubrique('5. Encadrement')
            .$this->encadrement($v['encadrement'])
            .$this->ligne("Trois personnes au plus : un directeur, un co-directeur et un co-encadrant, ou un directeur et deux co-encadrants. Directeur : au moins 40 % de l'encadrement, sauf conditions dûment motivées. "
                ."Grades : professeur d'université, PU-PH, directeur de recherche, maître de conférences, chargé de recherche ou praticien hospitalier (titulaires de l'HDR ou d'un doctorat d'État pour diriger la thèse), autre sur avis du conseil scientifique de l'établissement.",
                ['taille' => 7.5, 'couleur' => '444444'], ['avant' => 3]);
    }

    /**
     * @param  array<string, array<string, string>>  $encadrement
     */
    private function encadrement(array $encadrement): string
    {
        $cellule = fn (string $texte, array $style = [], array $options = []): string => $this->ligne($texte, ['taille' => 8.5, ...$style], $options);
        $lignes = [['hauteur' => 0.5, 'cellules' => array_map(
            fn (string $titre): array => ['contenu' => $cellule($titre, ['gras' => true]), 'fond' => 'F3F6F4'],
            ['', ...array_keys($encadrement)],
        )]];
        foreach (self::ENCADREMENT as $cle => $libelle) {
            $lignes[] = ['hauteur' => $cle === 'nom' ? 0.85 : 0.6, 'cellules' => [
                ['contenu' => $cellule($libelle, ['gras' => true]), 'fond' => 'F3F6F4'],
                ...array_values(array_map(fn (array $personne): array => ['contenu' => $cle === 'part'
                    ? $cellule('%', options: ['alignement' => 'right'])
                    : $cellule($personne[$cle] ?? '', ['gras' => true, ...($cle === 'email' ? ['taille' => 7.5] : [])])], $encadrement)),
            ]];
        }

        return FichierWord::grille([4.7, 4.5, 4.5, 4.5], $lignes, self::FILETS);
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  ?array<string, string>  $compte
     */
    private function deuxiemePage(array $fiche, ?array $compte, ?Carbon $dateLimite): string
    {
        $v = $fiche['v'];
        $moitie = self::LARGEUR / 2;
        $avis = fn (string $titre, array $lignes): array => ['haut' => true, 'contenu' => $this->ligne($titre, ['gras' => true, 'couleur' => self::VERT], ['avant' => 3])
            .implode('', array_map(fn (string $texte): string => $this->ligne($texte, options: ['avant' => 2]), $lignes))];
        $motif = ['☐Favorable   ☐Défavorable', 'Motif (obligatoire pour une dérogation) :', '', '', '', 'Date et signature :'];
        $hauteur = $fiche['charge'] ? 3.8 : 4.9;
        $pieces = array_chunk($fiche['pieces'], max(1, (int) ceil(count($fiche['pieces']) / 2)));

        return ($v['nom'] !== '' ? $this->ligne($v['nom'], ['gras' => true, 'taille' => 10.5]) : $this->champs([['Nom et prénom(s) :', '', 12]]))
            .$this->ligne("Fiche d'inscription, ".Str::lcfirst($fiche['titre_niveau']).", {$fiche['annee']}".($v['matricule'] === '' ? '' : ", n° {$v['matricule']}"))

            .$this->rubrique('6. Financement de la thèse et situation professionnelle')
            .$this->champs([[($v['est_boursier'] ? '☒' : '☐').'Financement spécifique, source et montant :'.($v['est_boursier'] ? ' Bourse' : ''), '', self::LARGEUR]])
            .implode('', array_map(fn (string $texte): string => $this->ligne($texte, options: ['avant' => $this->avant]), [
                '☐Activité professionnelle hors préparation de la thèse',
                "☐Majoration de durée demandée pour activité professionnelle (formulaire à remplir au secrétariat de l'École)",
                "☐Aucun financement (joindre l'engagement écrit à terminer la thèse en trois ans, signé par le doctorant et son directeur)",
            ]))

            .$this->rubrique('7. Signatures et avis')
            .FichierWord::grille([$moitie, $moitie], [
                ['hauteur' => $hauteur, 'cellules' => [
                    $avis('Doctorant(e)', ["Écrire à la main : « Je certifie l'exactitude des renseignements ci-dessus ».", '', '', '', 'Date et signature :']),
                    $avis('Directeur de thèse', $motif),
                ]],
                ['hauteur' => $hauteur, 'cellules' => [
                    $avis("Directeur du laboratoire d'accueil", $motif),
                    $avis('École doctorale', ["☐Autorise   ☐N'autorise pas l'inscription", "☐avec titre d'accès requis", '☐avec dérogation de diplôme', 'Motif :', '', 'Mahajanga, le']),
                ]],
            ], self::FILETS)

            .$this->rubrique('8. Pièces à fournir')
            .FichierWord::grille([$moitie, $moitie], [['cellules' => array_map(fn (int $colonne): array => ['haut' => true, 'contenu' => implode('', array_map(
                fn (string $piece): string => FichierWord::paragraphe(FichierWord::morceauAvecCases("☐{$piece}", $this->style($fiche['charge'] ? ['taille' => 7.5] : [])), ['avant' => 1.5, 'retrait' => 0.5, 'suspendu' => 0.5]),
                $pieces[$colonne] ?? [],
            )) ?: FichierWord::paragraphe('')], [0, 1])]], 'FFFFFF')
            .$this->ligne('', ['taille' => 4])

            .FichierWord::grille([10.6, 7.6], [['cellules' => [
                ['haut' => true, 'contenu' => $this->ligne($fiche['premiere'] ? "Droit d'inscription" : 'Droit de réinscription', ['gras' => true], ['avant' => 3])
                    .collect($fiche['droits'])->map(fn (int $montant, string $libelle): string => $this->ligne(number_format($montant, 0, ',', ' ').' Ar'.($libelle === '' ? '' : ', '.$libelle), ['gras' => true]))->implode('')
                    .($compte ? $this->ligne($compte['banque']).$this->ligne("Compte : {$compte['numero']}", ['gras' => true]).$this->ligne($compte['titulaire'], options: ['apres' => 3]) : '')],
                ['haut' => true, 'contenu' => $this->ligne('Dossier à déposer à la scolarité', ['gras' => true], ['avant' => 3])
                    .($dateLimite ? $this->ligne('Avant le '.GabaritActe::dateLongue($dateLimite), ['gras' => true]) : '')
                    .$this->ligne(ReglagesApplication::texte('ecole.contact_telephone'))
                    .$this->ligne(ReglagesApplication::texte('ecole.contact_email'), options: ['apres' => 3])],
            ]]], self::VERT);
    }

    private function rubrique(string $titre): string
    {
        return $this->ligne($titre, ['gras' => true, 'couleur' => self::VERT, 'taille' => 9.5], ['fond' => 'E6EFEA', 'avant' => $this->avant + 2.5, 'apres' => 2, 'solidaire' => true]);
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: float}>  $champs
     */
    private function champs(array $champs): string
    {
        return FichierWord::champs($champs, $this->style(), ['avant' => $this->avant]);
    }

    /**
     * @param  array<string, mixed>  $style
     * @param  array<string, mixed>  $options
     */
    private function ligne(string $texte, array $style = [], array $options = []): string
    {
        return FichierWord::paragraphe(FichierWord::morceauAvecCases($texte, $this->style($style)), $options);
    }

    /**
     * @param  array<string, mixed>  $style
     * @return array<string, mixed>
     */
    private function style(array $style = []): array
    {
        return ['taille' => $this->taille, 'police' => 'Arial', ...$style];
    }
}
