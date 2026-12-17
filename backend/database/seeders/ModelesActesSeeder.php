<?php

namespace Database\Seeders;

use App\Models\ModeleActe;
use Illuminate\Database\Seeder;

/**
 * Modèles de départ, repris des lettres de l'École. Ils restent modifiables dans l'interface ;
 * relancer le seeder ne remplace pas un modèle déjà modifié.
 */
class ModelesActesSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::modeles() as $modele) {
            ModeleActe::query()->firstOrCreate(['code' => $modele['code']], $modele);
        }
    }

    /**
     * Modèles de départ, indexés par code.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function modeles(): array
    {
        $modeles = [
            [
                'code' => 'attestation-inscription',
                'nom' => "Attestation d'inscription",
                'titre' => "ATTESTATION D'INSCRIPTION",
                'exige_inscription' => true,
                'ordre' => 1,
                'champs' => [],
                'corps' => <<<'HTML'
<p style="text-align: justify">Le Directeur de l'École Doctorale Génie du Vivant et Modélisation de l'Université de Mahajanga certifie que :</p>
<p style="text-align: justify"><strong>{{civilite}} {{nom_complet}}</strong>, {{ne}} le {{date_naissance}} est régulièrement {{inscrit}} en thèse, niveau {{niveau}} pour l'année universitaire {{annee_universitaire}}.</p>
<p style="text-align: justify">Titre de la thèse : <strong>« {{sujet_these}} »</strong></p>
<p>Équipe d'Accueil Doctorale : {{equipe}}</p>
<p>Directeur de thèse : <strong>{{directeur_these}}</strong></p>
<p>Co-Directeur : <strong>{{co_directeur}}</strong></p>
HTML,
            ],
            [
                'code' => 'admission-doctorat',
                'nom' => 'Admission en doctorat',
                'titre' => 'ADMISSION EN DOCTORAT',
                'exige_inscription' => false,
                'ordre' => 2,
                'champs' => [
                    ['cle' => 'date_presentation', 'libelle' => 'Date de présentation du projet de thèse', 'type' => 'date', 'obligatoire' => true],
                ],
                'corps' => <<<'HTML'
<p style="text-align: justify"><strong>{{civilite}} {{nom_complet}}</strong>, à la suite de votre présentation du projet de thèse en date du {{date_presentation}}, l'École Doctorale Génie du Vivant et Modélisation a le plaisir de vous informer que votre candidature en doctorat a été retenue et vous êtes bien {{admis}} au sein de notre École Doctorale pour suivre une formation doctorale de trois ans qui se déroulera de {{annee_debut}} à {{annee_fin}}.</p>
<p style="text-align: justify">À ce titre, vous êtes autorisés à vous inscrire en D1 et invités à régler vos droits d'inscription. Nous vous remercions de bien vouloir prendre contact avec notre secrétariat principal le plus rapidement possible afin de procéder à votre inscription.</p>
<p style="text-align: justify">Une attestation d'inscription vous sera délivrée dès la fin du processus de votre admission.</p>
<p style="text-align: justify">L'École Doctorale Génie du Vivant et Modélisation vous souhaite la bienvenue et une belle réussite pour votre projet de thèse.</p>
HTML,
            ],
            [
                'code' => 'fiche-evaluation-candidature',
                'nom' => "Fiche d'évaluation de candidature",
                'titre' => "FICHE D'EVALUATION POUR CANDIDATURE EN DOCTORAT",
                'exige_inscription' => false,
                /* Délivrée automatiquement à l'admission (jury et décision de la séance de présentation). */
                'ordre' => 3,
                'champs' => [
                    ['cle' => 'date_audition', 'libelle' => "Date d'audition", 'type' => 'date', 'obligatoire' => true],
                    ['cle' => 'heure_audition', 'libelle' => "Heure d'audition", 'type' => 'heure', 'obligatoire' => true],
                    ['cle' => 'modalite_audition', 'libelle' => "Modalité de l'audition", 'type' => 'choix', 'options' => ['PRESENTIEL', 'VISIOCONFÉRENCE'], 'obligatoire' => true],
                    ['cle' => 'examinateur_1', 'libelle' => 'Examinateur 1', 'type' => 'membre', 'obligatoire' => true],
                    ['cle' => 'examinateur_2', 'libelle' => 'Examinateur 2', 'type' => 'membre', 'obligatoire' => false],
                    ['cle' => 'examinateur_3', 'libelle' => 'Examinateur 3', 'type' => 'membre', 'obligatoire' => false],
                    ['cle' => 'examinateur_4', 'libelle' => 'Examinateur 4', 'type' => 'membre', 'obligatoire' => false],
                    ['cle' => 'examinateur_5', 'libelle' => 'Examinateur 5', 'type' => 'membre', 'obligatoire' => false],
                    ['cle' => 'decision_examinateurs', 'libelle' => 'Décision des examinateurs', 'type' => 'texte_long', 'obligatoire' => true],
                    ['cle' => 'decision_conseil', 'libelle' => "Décision du Conseil de l'École Doctorale", 'type' => 'choix', 'options' => ['Admission', 'Admission sous réserve', 'Ajournement', 'Refus'], 'obligatoire' => true],
                ],
                'corps' => <<<'HTML'
<p style="text-align: center">(Cette fiche sera jointe au dossier du Doctorant)</p>
<p>Candidat(e) : <strong>{{nom_complet}}</strong></p>
<p>Titre de la thèse : «&nbsp;<strong>{{sujet_these}}</strong>&nbsp;»</p>
<ul>
<li>Nom du directeur de thèse : <strong>{{directeur_these}}</strong></li>
<li>Nom du co-directeur : <strong>{{co_directeur}}</strong></li>
<li>Nom du co-encadrant : <strong>{{co_encadrant}}</strong></li>
</ul>
<p>Équipe d'Accueil : {{equipe}}</p>
<p>Date d'audition : {{date_audition}}</p>
<p>Heure d'audition : {{heure_audition}}</p>
<p>L'audition s'est déroulée en {{modalite_audition}}</p>
<p><strong>Examinateurs :</strong></p>
<ul>
<li>Examinateur 1 : {{examinateur_1}}</li>
<li>Examinateur 2 : {{examinateur_2}}</li>
<li>Examinateur 3 : {{examinateur_3}}</li>
<li>Examinateur 4 : {{examinateur_4}}</li>
<li>Examinateur 5 : {{examinateur_5}}</li>
</ul>
<p>Décision des examinateurs : <strong>{{decision_examinateurs}}</strong></p>
<p>Décision du Conseil de l'École Doctorale : <strong>{{decision_conseil}}</strong></p>
HTML,
            ],
            [
                'code' => 'attestation-soutenance',
                'nom' => 'Attestation de soutenance',
                'titre' => 'ATTESTATION DE SOUTENANCE DE THÈSE',
                'exige_inscription' => false,
                'ordre' => 4,
                'champs' => [],
                'corps' => <<<'HTML'
<p style="text-align: justify">Le Directeur de l'École Doctorale Génie du Vivant et Modélisation de l'Université de Mahajanga atteste que :</p>
<p style="text-align: justify"><strong>{{civilite}} {{nom_complet}}</strong>, {{ne}} le {{date_naissance}} à {{lieu_naissance}}, a soutenu publiquement sa thèse de doctorat le {{date_soutenance}}, intitulée :</p>
<p style="text-align: justify"><strong>« {{sujet_these}} »</strong></p>
<p>Équipe d'Accueil Doctorale : {{equipe}}</p>
<p style="text-align: justify">Jury : {{jury_soutenance}}.</p>
<p style="text-align: justify">Le jury lui a décerné la mention <strong>{{mention_soutenance}}</strong>.</p>
HTML,
            ],
            [
                'code' => 'attestation-correction',
                'nom' => 'Attestation de correction',
                'titre' => 'ATTESTATION DE CORRECTION',
                'exige_inscription' => false,
                'ordre' => 5,
                'champs' => [],
                'corps' => <<<'HTML'
<p style="text-align: justify">Le Directeur de l'École Doctorale Génie du Vivant et Modélisation de l'Université de Mahajanga atteste que :</p>
<p style="text-align: justify"><strong>{{civilite}} {{nom_complet}}</strong>, {{ne}} le {{date_naissance}} à {{lieu_naissance}}, doctorant(e) de l'Équipe d'Accueil Doctorale {{equipe_sigle}}, a présenté son livre de thèse intitulé <strong>« {{sujet_these}} »</strong> à la commission de lecture le {{date_commission_lecture}}.</p>
<p style="text-align: justify">Les corrections demandées par la commission ({{corrections_demandees}}) ont été effectuées et validées le {{date_validation_corrections}}.</p>
<p style="text-align: justify">{{civilite}} {{nom_complet}} est {{autorise}} à déposer la version finale de son livre de thèse en vue de la soutenance.</p>
HTML,
            ],
            [
                'code' => 'fiche-evaluation-doctorant',
                'nom' => "Fiche d'évaluation du doctorant",
                'titre' => "FICHE D'ÉVALUATION DU RAPPORT DE L'ÉTAT D'AVANCEMENT",
                'exige_inscription' => false,
                /* Délivrée automatiquement à l'envoi du résultat d'une évaluation (Évaluations > Doctorants), d'après le PV. */
                'ordre' => 6,
                'champs' => [
                    ['cle' => 'niveau_evalue', 'libelle' => 'Niveau', 'type' => 'texte', 'obligatoire' => true],
                    ['cle' => 'date_audition', 'libelle' => "Date d'audition", 'type' => 'date', 'obligatoire' => true],
                    ['cle' => 'heure_audition', 'libelle' => "Heure d'audition", 'type' => 'heure', 'obligatoire' => false],
                    ['cle' => 'modalite_audition', 'libelle' => "Modalité de l'audition", 'type' => 'choix', 'options' => ['PRESENTIEL', 'VISIOCONFÉRENCE'], 'obligatoire' => false],
                    ['cle' => 'examinateur_1', 'libelle' => 'Examinateur 1', 'type' => 'membre', 'obligatoire' => false],
                    ['cle' => 'examinateur_2', 'libelle' => 'Examinateur 2', 'type' => 'membre', 'obligatoire' => false],
                    ['cle' => 'examinateur_3', 'libelle' => 'Examinateur 3', 'type' => 'membre', 'obligatoire' => false],
                    ['cle' => 'examinateur_4', 'libelle' => 'Examinateur 4', 'type' => 'membre', 'obligatoire' => false],
                    ['cle' => 'examinateur_5', 'libelle' => 'Examinateur 5', 'type' => 'membre', 'obligatoire' => false],
                    ['cle' => 'evaluation_rapport', 'libelle' => "Évaluation du rapport d'avancement", 'type' => 'texte_long', 'obligatoire' => false],
                    ['cle' => 'avis_comite', 'libelle' => 'Avis du comité de suivi', 'type' => 'choix', 'options' => ['Validé', 'Validé sous réserve', 'Non validé'], 'obligatoire' => true],
                    ['cle' => 'remarques_comite', 'libelle' => 'Remarques et recommandations', 'type' => 'texte_long', 'obligatoire' => false],
                    ['cle' => 'decision_comite', 'libelle' => "Décision du Conseil de l'École Doctorale", 'type' => 'texte', 'obligatoire' => true],
                ],
                'corps' => <<<'HTML'
<p style="text-align: center">(Cette fiche sera jointe au dossier du Doctorant)</p>
<p>Doctorant(e) : <strong>{{nom_complet}}</strong></p>
<p>Niveau : {{niveau_evalue}}</p>
<p>Titre de la thèse : «&nbsp;<strong>{{sujet_these}}</strong>&nbsp;»</p>
<ul>
<li>Nom du directeur de thèse : <strong>{{directeur_these}}</strong></li>
<li>Nom du co-directeur : <strong>{{co_directeur}}</strong></li>
<li>Nom du co-encadrant : <strong>{{co_encadrant}}</strong></li>
</ul>
<p>Équipe d'Accueil : {{equipe}}</p>
<p>Date d'audition : {{date_audition}}</p>
<p>Heure d'audition : {{heure_audition}}</p>
<p>L'audition s'est déroulée en {{modalite_audition}}</p>
<p><strong>Examinateurs :</strong></p>
<ul>
<li>Examinateur 1 : {{examinateur_1}}</li>
<li>Examinateur 2 : {{examinateur_2}}</li>
<li>Examinateur 3 : {{examinateur_3}}</li>
<li>Examinateur 4 : {{examinateur_4}}</li>
<li>Examinateur 5 : {{examinateur_5}}</li>
</ul>
<p>Évaluation du rapport d'avancement : <strong>{{evaluation_rapport}}</strong></p>
<p>Avis du comité de suivi : <strong>{{avis_comite}}</strong></p>
<p>Remarques et recommandations : <strong>{{remarques_comite}}</strong></p>
<p>Décision du Conseil de l'École Doctorale : <strong>{{decision_comite}}</strong></p>
HTML,
            ],
            [
                'code' => 'admission-niveau-superieur',
                'nom' => 'Admission en année supérieure',
                'titre' => 'ADMISSION EN ANNÉE SUPÉRIEURE',
                'exige_inscription' => false,
                /* Délivrée avec la fiche d'évaluation quand le PV dit « Admis : oui » et que l'inscription de l'année suivante existe. */
                'ordre' => 7,
                'champs' => [
                    ['cle' => 'passage_evaluation', 'libelle' => 'Lors de (« la séance … »)', 'type' => 'texte', 'obligatoire' => true],
                    ['cle' => 'date_evaluation', 'libelle' => "Date de l'évaluation", 'type' => 'date', 'obligatoire' => true],
                    ['cle' => 'niveau_admis', 'libelle' => 'Admis en', 'type' => 'texte', 'obligatoire' => true],
                    ['cle' => 'annee_admission', 'libelle' => 'Année universitaire', 'type' => 'texte', 'obligatoire' => true],
                ],
                'corps' => <<<'HTML'
<p style="text-align: justify"><strong>{{civilite}} {{nom_complet}}</strong>, à la suite de votre passage devant le comité de suivi de thèse lors de {{passage_evaluation}} du {{date_evaluation}}, l'École Doctorale Génie du Vivant et Modélisation a le plaisir de vous informer que vos travaux ont été validés et que vous êtes {{admis}} en {{niveau_admis}} pour l'année universitaire {{annee_admission}}.</p>
<p style="text-align: justify">À ce titre, vous êtes {{autorise}} à vous réinscrire ; nous vous invitons à régler vos droits d'inscription auprès de la scolarité.</p>
<p style="text-align: justify">L'École Doctorale Génie du Vivant et Modélisation vous adresse ses félicitations et vous souhaite une bonne continuation dans vos travaux de thèse.</p>
HTML,
            ],
        ];

        return array_column($modeles, null, 'code');
    }
}
