<?php

namespace App\Support;

use App\Enums\TypeFormulaireComite;
use Illuminate\Support\Collection;

/**
 * Formulaires du comité de suivi de thèse en Word : mêmes textes, même ordre et même nombre de pages que le PDF
 * (vue comite.formulaire, à garder identique) et que les deux modèles de l'École. Les cases se cochent d'un clic.
 */
class FormulaireComiteWord
{
    /** Largeur du texte, en centimètres (A4 moins les marges) */
    private const LARGEUR = 17.4;

    private const MARGES = ['haut' => 1.0, 'bas' => 2.4, 'cotes' => 1.8];

    private const GRIS = 'D9D9D9';

    /**
     * @param  Collection<int, array<string, mixed>>  $formulaires  voir FormulaireComite::contenu()
     * @param  list<TypeFormulaireComite>  $rendez_vous
     * @param  list<string>  $criteres
     * @param  array{nom: string, titre: string}  $president
     */
    public static function ecrire(Collection $formulaires, array $rendez_vous, array $criteres, array $president): string
    {
        [$entete, $images] = FichesResultat::enteteWord(compact: true);

        $sections = $formulaires->flatMap(function (array $f) use ($rendez_vous, $criteres, $president): array {
            $pied = FichesResultat::piedWord($f['adresse'], 'Formulaire vérifiable en scannant le code.', 1.4);
            $pages = $f['type']->estRapport() ? self::rapport($f, $rendez_vous, $criteres, $president) : self::proposition($f);

            return array_map(fn (string $corps, int $rang): array => ['corps' => $corps, 'marges' => self::MARGES, 'sans_entete' => $rang > 0, ...$pied], $pages, array_keys($pages));
        });

        return FichierWord::ecrire($sections->all(), $entete, $images, $formulaires->count() > 1 ? 'Comité de suivi de thèse' : $formulaires->first()['type']->document());
    }

    /**
     * @param  array<string, mixed>  $f
     * @param  list<TypeFormulaireComite>  $rendezVous
     * @param  list<string>  $criteres
     * @param  array{nom: string, titre: string}  $president
     * @return list<string>
     */
    private static function rapport(array $f, array $rendezVous, array $criteres, array $president): array
    {
        $v = $f['v'];
        $gras = ['gras' => true];
        $centre = ['alignement' => 'center'];
        $demi = self::LARGEUR / 2;
        $tiers = self::LARGEUR / 3;
        $signataire = self::ligne($president['nom'], $gras).self::ligne($president['titre'], [...$gras, 'italique' => true]);
        $encadrement = [
            'Nom et prénom du directeur de thèse' => $v['directeur'],
            'Nom et prénom du co-directeur' => $v['co_directeur'],
            'Nom et prénom du co-encadrant' => $v['co_encadrant'],
            'Nom et prénom de la première personnalité extérieure' => $f['personnalites'][0]['nom_avec_titre'] ?? '',
            'Nom et prénom de la deuxième personnalité extérieure' => $f['personnalites'][1]['nom_avec_titre'] ?? '',
        ];

        return [
            self::ligne('RAPPORT DU COMITÉ DE THÈSE', [...$gras, 'souligne' => true, 'taille' => 15], $centre)
            .self::ligne("Ce formulaire constitue une aide à l'évaluation du doctorant par rapport à ses propres performances et à sa capacité à s'améliorer.\nCette évaluation vise à susciter une discussion constructive.\n"
                ."L'original est à adresser au secrétariat de l'école doctorale et des copies sont données au doctorant, au directeur de thèse et au directeur du laboratoire d'accueil.", ['italique' => true, 'taille' => 8.5], [...$centre, 'avant' => 4, 'apres' => 8])
            .FichierWord::grille([$tiers, $tiers, $tiers], [['cellules' => array_map(fn (TypeFormulaireComite $rdv): array => ['haut' => true, 'contenu' => self::ligne(($rdv === $f['type'] ? '☒' : '☐').$rdv->court(), [...$gras, 'taille' => 12], $centre)
                .self::ligne("({$rdv->moment()})", ['italique' => true, 'taille' => 9], $centre)], $rendezVous)]], 'FFFFFF')
            .self::ligne('', ['taille' => 6])
            .FichierWord::grille([8, self::LARGEUR - 8], [
                ['cellules' => [['colonnes' => 2, 'contenu' => self::ligne("RAPPORT SUR L'AVANCEMENT DES TRAVAUX", $gras, [...$centre, 'avant' => 3]).self::ligne('transmis aux membres du comité le ........ / ........ / ............', $gras, [...$centre, 'avant' => 3, 'apres' => 3])]]],
                ['cellules' => [['colonnes' => 2, 'contenu' => FichierWord::champs([['NOM DU DOCTORANT :', $v['nom'], 16.8]], self::style($gras), ['avant' => 6])
                    .self::ligne('DATE DU COMITÉ : ........ / ........ / 20......', $gras, ['avant' => 8, 'apres' => 6])]]],
                ...array_map(fn (string $libelle, string $nom): array => ['hauteur' => 0.95, 'cellules' => [['contenu' => self::ligne($libelle, $gras)], ['contenu' => self::ligne($nom)]]], array_keys($encadrement), $encadrement),
            ])
            .self::ligne('', ['taille' => 8])
            .self::cadre('Rapport circonstancié pour inscription supplémentaire, financement prévu (information obligatoire)', 8.5),

            self::rappel($f)
            .self::ligne('Avis du Comité de thèse :', [...$gras, 'taille' => 13])
            .implode('', array_map(fn (string $avis): string => self::ligne($avis, ['taille' => 11], ['avant' => 9, 'retrait' => 0.5]), [
                '☐DÉFAVORABLE à la poursuite de la thèse', '☐FAVORABLE à la soutenance avant le ........ / ........ / ............', '☐FAVORABLE à la poursuite de la thèse',
            ]))
            .self::ligne('', options: ['avant' => 10])
            .FichierWord::grille([$demi, $demi], [
                ['hauteur' => 3.4, 'cellules' => [['haut' => true, 'contenu' => self::ligne('Signature du Président du Comité de thèse', $gras, $centre)], ['haut' => true, 'contenu' => self::ligne('Signature du Doctorant', $gras, $centre)]]],
                ['cellules' => [
                    ['haut' => true, 'contenu' => self::ligne($president['nom'], $gras, $centre).self::ligne($president['titre'], [...$gras, 'italique' => true], $centre)],
                    ['haut' => true, 'contenu' => self::ligne($v['nom'] !== '' ? $v['nom'] : str_repeat('.', 50), $gras, $centre)],
                ]],
            ], 'FFFFFF')
            .self::ligne('', ['taille' => 12])
            .FichierWord::grille([self::LARGEUR], [['hauteur' => 15.6, 'cellules' => [['haut' => true, 'contenu' => self::ligne('Remarques du Doctorant', [...$gras, 'taille' => 13], [...$centre, 'avant' => 4])
                .self::ligne('(Ci-dessous), daté et signé, signature précédée du nom et prénom', $gras, ['avant' => 3])]]]]),

            self::rappel($f)
            .self::ligne("FICHE D'ÉVALUATION", [...$gras, 'taille' => 12], [...$centre, 'apres' => 8])
            .FichierWord::grille([0.8, 7.6, 1, 1, 7], [
                ['cellules' => array_map(fn (array $cellule): array => [...$cellule, 'contenu' => self::ligne($cellule['contenu'], $gras, $centre)], [
                    ['contenu' => '', 'fusion' => 'restart'], ['contenu' => 'CRITÈRES', 'fusion' => 'restart'], ['contenu' => 'AVIS*', 'colonnes' => 2], ['contenu' => 'Commentaires', 'fusion' => 'restart'],
                ])],
                ['cellules' => array_map(fn (array $cellule): array => [...$cellule, 'contenu' => self::ligne($cellule['contenu'], $gras, $centre)], [
                    ['contenu' => '', 'fusion' => 'continue'], ['contenu' => '', 'fusion' => 'continue'], ['contenu' => '-'], ['contenu' => '+'], ['contenu' => '', 'fusion' => 'continue'],
                ])],
                ...array_map(fn (string $critere, int $rang): array => ['hauteur' => 0.68, 'cellules' => [
                    ['contenu' => self::ligne((string) ($rang + 1), options: $centre)], ['contenu' => self::ligne($critere)], ['contenu' => self::ligne('')], ['contenu' => self::ligne('')], ['contenu' => self::ligne('')],
                ]], $criteres, array_keys($criteres)),
            ])
            .self::ligne('*(-) : point faible du doctorant ; (+) : point fort du doctorant', [...$gras, 'taille' => 9], ['avant' => 3, 'apres' => 12])
            .self::cadre('Progression du projet et appréciation générale', 12.4),

            self::rappel($f)
            .self::cadre("Objectifs à réaliser dans l'année", 13.2)
            .self::ligne('', ['taille' => 10])
            .FichierWord::grille([$tiers, $tiers, $tiers], array_map(fn (array $titres): array => ['hauteur' => 4.5, 'cellules' => array_map(fn (string $titre): array => ['haut' => true, 'contenu' => self::ligne($titre, $gras, ['avant' => 3])
                .($titre === 'Signature du président du comité de thèse' ? self::ligne('', options: ['avant' => 55]).$signataire : '')], $titres)], [
                    ['Signature du président du comité de thèse', 'Signature du directeur de thèse', 'Signature du codirecteur ou du co-encadrant de la thèse'],
                    ['Signature du co-encadrant de la thèse', 'Signature du doctorant', 'Signature de la personnalité extérieure (comité de suivi)'],
                ])),
        ];
    }

    /**
     * @param  array<string, mixed>  $f
     * @return list<string>
     */
    private static function proposition(array $f): array
    {
        $v = $f['v'];
        $gras = ['gras' => true];
        $tiers = self::LARGEUR / 3;
        $champ = fn (string $libelle, string $valeur): string => FichierWord::champs([[$libelle, $valeur, 16.8]], self::style(), ['avant' => 7]);
        $vides = fn (int $nombre, float $fin = 16.8): string => str_repeat(FichierWord::champs([['', '', $fin]], self::style(), ['avant' => 6]), $nombre);
        $titres = fn (array $libelles): array => ['cellules' => array_map(fn (string $titre): array => ['fond' => self::GRIS, 'contenu' => self::ligne($titre, $gras, ['alignement' => 'center', 'avant' => 3, 'apres' => 3])], $libelles)];
        $personnalites = ['nom' => ['Nom et prénoms', 2], 'grade' => ['Grade', 1], 'etablissement' => ["Établissement d'affectation", 2], 'adresse' => ['Adresse complète', 2], 'contact' => ['Contact (tél. et e-mail)', 2]];
        $visa = fn (string $haut, string $signature): array => ['haut' => true, 'contenu' => $haut.self::ligne($signature, $gras, ['avant' => 12]).self::ligne('', options: ['avant' => 95]).self::ligne('Date : .................................', options: ['apres' => 4])];

        return [
            self::ligne('Composition du Comité de Suivi de Thèse', [...$gras, 'souligne' => true, 'taille' => 15], ['alignement' => 'center', 'avant' => 8])
            .self::ligne("Document à remettre au directeur de thèse et à retourner au secrétariat de l'École doctorale", ['italique' => true, 'taille' => 9.5], ['alignement' => 'center', 'avant' => 6, 'apres' => 10])
            .FichierWord::grille([self::LARGEUR], [['cellules' => [['haut' => true, 'contenu' => $champ('NOM et PRÉNOMS du doctorant :', $v['nom'])
                .$champ('Date de 1ère inscription en doctorat :', $v['premiere_inscription'])
                .$champ('Sujet de la thèse :', $v['sujet']).($v['sujet'] === '' ? $vides(3) : '')
                .$champ("Laboratoire d'accueil :", '').$vides(1).self::ligne('', ['taille' => 6])]]]])
            .self::ligne("Il est constitué pour chaque étudiant un comité de suivi de thèse, proposé par le directeur de thèse, le co-directeur et le(s) co-encadrant(s), soumis à la validation du conseil de l'ED. Le comité est composé du directeur de thèse, des co-directeur et co-encadrant(s) s'il y a lieu et de deux chercheurs ou enseignants-chercheurs non impliqués dans le travail de thèse, dont l'un au moins est extérieur au laboratoire accueillant le doctorant et si possible extérieur à l'établissement, l'objectif étant de suivre le bon déroulement du travail de thèse et de lever tout dysfonctionnement. L'inscription est renouvelée au début de chaque année universitaire, après examen de l'avis écrit du comité de suivi de thèse, faisant suite à l'évaluation de l'évolution du projet.",
                options: ['alignement' => 'both', 'interligne' => 1.15, 'avant' => 12, 'apres' => 12])
            .FichierWord::grille([self::LARGEUR], [['cellules' => [['haut' => true, 'contenu' => $champ('Directeur de thèse :', $v['directeur'])
                .$champ("Co-directeur ou co-encadrant (s'il y a lieu) :", $v['co_directeur']).$champ("Co-encadrant (s'il y a lieu) :", $v['co_encadrant']).self::ligne('', ['taille' => 6])]]]]),

            self::rappel($f)
            .self::ligne('Le(s) soussigné(s), directeur(s) et co-encadrant(s) de thèse de l\'étudiant sus-désigné, propose(nt) comme membres du Comité de Suivi de Thèse (CST) les deux personnalités suivantes :', options: ['alignement' => 'both', 'interligne' => 1.15, 'apres' => 12])
            .FichierWord::grille([4.6, 6.4, 6.4], [
                $titres(['Identification', '1ère personnalité', '2nde personnalité']),
                ...array_map(fn (string $cle, array $ligne): array => ['cellules' => [
                    ['haut' => true, 'contenu' => self::ligne($ligne[0], options: ['avant' => 4])],
                    ...array_map(fn (int $rang): array => ['haut' => true, 'contenu' => (($f['personnalites'][$rang][$cle] ?? '') !== '' ? self::ligne($f['personnalites'][$rang][$cle], options: ['avant' => 4]) : $vides($ligne[1], 6)).self::ligne('', ['taille' => 4])], [0, 1]),
                ]], array_keys($personnalites), $personnalites),
            ])
            .self::ligne('', ['taille' => 14])
            .FichierWord::grille([$tiers, $tiers, $tiers], [
                $titres(['Proposition de(s) encadrant(s)', 'Visa du laboratoire', 'Validation']),
                ['cellules' => [
                    $visa(self::ligne("Directeur de thèse\nCo-directeur ou co-encadrant\nCo-encadrant", options: ['alignement' => 'center', 'avant' => 4]), 'Signatures :'),
                    $visa(self::ligne('Nom et prénoms :', options: ['avant' => 4]).$vides(1, 5.4), 'Signature :'),
                    $visa(self::ligne("Conseil de l'ED en date du", options: ['avant' => 4]).$vides(1, 5.4), "Le Directeur de l'ED"),
                ]],
            ]),
        ];
    }

    /**
     * Nom du document et du doctorant, en haut des pages suivantes.
     *
     * @param  array<string, mixed>  $f
     */
    private static function rappel(array $f): string
    {
        $v = $f['v'];

        return self::ligne($f['type']->document().($f['type']->estRapport() ? ', '.$f['type']->court() : '').' : '
            .($v['nom'] !== '' ? $v['nom'].($v['matricule'] !== '' ? ', n° '.$v['matricule'] : '') : str_repeat('.', 64)), ['taille' => 8.5, 'couleur' => '444444'], ['apres' => 12]);
    }

    /** Grand cadre vide où écrire, avec son titre. */
    private static function cadre(string $titre, float $hauteur): string
    {
        return FichierWord::grille([self::LARGEUR], [['hauteur' => $hauteur, 'cellules' => [['haut' => true, 'contenu' => self::ligne($titre, ['gras' => true], ['avant' => 4])]]]]);
    }

    /**
     * @param  array<string, mixed>  $style
     * @param  array<string, mixed>  $options
     */
    private static function ligne(string $texte, array $style = [], array $options = []): string
    {
        return FichierWord::paragraphe(FichierWord::morceauAvecCases($texte, self::style($style)), $options);
    }

    /**
     * @param  array<string, mixed>  $style
     * @return array<string, mixed>
     */
    private static function style(array $style = []): array
    {
        return ['taille' => 10, 'police' => 'Arial', ...$style];
    }
}
