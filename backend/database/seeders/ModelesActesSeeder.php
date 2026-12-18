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
    /**
     * Lettre d'admission en D1, à l'identique de la lettre de l'École (demandé par l'utilisateur), avec la date limite
     * des inscriptions écrite dans le texte : à changer dans Actes > Modèles pour une nouvelle campagne.
     */
    public const LETTRE_ADMISSION = <<<'HTML'
<p style="text-align: center">Le Directeur de l'École Doctorale Génie du Vivant et Modélisation<br>À<br>{{madame_monsieur}} {{nom_complet}}</p>
<p style="text-align: justify"><strong><u>Objet</u></strong>&nbsp;: Admission en 1ère année de Doctorat, École Doctorale Génie du Vivant et Modélisation (EDGVM)</p>
<p>{{madame_monsieur}},</p>
<p style="text-align: justify">Nous avons le plaisir de vous informer que votre candidature a été retenue pour une admission en première année de Doctorat au sein de l'École Doctorale Génie du Vivant et Modélisation au titre de l'année universitaire {{annee_universitaire}}.</p>
<p style="text-align: justify">Afin de finaliser votre admission, nous vous invitons à procéder à votre inscription définitive auprès de la scolarité de l'École Doctorale. Les inscriptions sont ouvertes dès à présent et se clôtureront impérativement le vendredi 15 janvier 2027 à 16h00.</p>
<p style="text-align: justify">Votre dossier d'inscription définitive devra comporter les pièces suivantes&nbsp;:</p>
<ul>
<li>Le formulaire d'inscription administrative dûment rempli et signé&nbsp;;</li>
<li>La charte des thèses signée par le doctorant, le directeur de thèse et le directeur de l'École Doctorale&nbsp;;</li>
<li>Une copie légalisée du diplôme de Master (ou d'un diplôme équivalent) ainsi que les relevés de notes correspondants&nbsp;;</li>
<li>Une copie de la Carte Nationale d'Identité (ou du passeport) en cours de validité&nbsp;;</li>
<li>Un extrait d'acte de naissance récent (datant de moins de trois mois)&nbsp;;</li>
<li>Deux (02) photos d'identité récentes&nbsp;;</li>
<li>Une lettre d'engagement dûment signée&nbsp;;</li>
<li>Le justificatif d'acquittement des droits d'inscription.</li>
</ul>
<p style="text-align: justify"><strong>NB&nbsp;:</strong> Tout dossier incomplet ou déposé après la date limite du 15 janvier 2027 à 16h00 ne pourra être pris en compte, entraînant l'annulation du bénéfice de l'admission.</p>
<p style="text-align: justify">Une attestation d'inscription vous sera délivrée dès la fin du processus de votre admission. L'École Doctorale Génie du Vivant et Modélisation vous adresse ses chaleureuses félicitations, vous souhaite la bienvenue et une belle réussite pour votre projet de thèse.</p>
HTML;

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
                'nom' => "Lettre d'admission en doctorat",
                'titre' => "LETTRE D'ADMISSION EN PREMIÈRE ANNÉE DE DOCTORAT",
                'exige_inscription' => false,
                /* Délivrée au candidat admis (AdmettreCandidat), jointe à l'e-mail avec la fiche d'évaluation de candidature.
                   Une lettre (titre « LETTRE ») n'imprime pas son titre : elle suit la lettre de l'École. */
                'ordre' => 2,
                'champs' => [],
                'corps' => self::LETTRE_ADMISSION,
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
                    ['cle' => 'evaluation_document', 'libelle' => 'Évaluation du document de la thèse', 'type' => 'texte_long', 'obligatoire' => false],
                    ['cle' => 'avis_comite', 'libelle' => 'Avis du comité de suivi', 'type' => 'choix', 'options' => ['Validé', 'Validé sous réserve', 'Non validé', 'Ajourné(e)'], 'obligatoire' => true],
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
<p>Évaluation du document de la thèse : <strong>{{evaluation_document}}</strong></p>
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
