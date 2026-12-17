<?php

use App\Models\ModeleActe;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Les fiches d'évaluation délivrées (doctorant et candidature) suivent le modèle de l'École, comme la fiche exportée
     * (demandé par l'utilisateur) : encadrants et examinateurs en listes à puces, date, heure et modalité de l'audition
     * sur une ligne, valeurs en gras. Seul un texte jamais retouché par l'École est remplacé ; les actes délivrés ne changent pas.
     */
    public function up(): void
    {
        $this->remplacer('fiche-evaluation-doctorant', self::ANCIEN_DOCTORANT, self::NOUVEAU_DOCTORANT, self::champsDoctorant());
        $this->remplacer('fiche-evaluation-candidature', self::ANCIEN_CANDIDATURE, self::NOUVEAU_CANDIDATURE, self::champsCandidature());
    }

    public function down(): void
    {
        $this->remplacer('fiche-evaluation-doctorant', self::NOUVEAU_DOCTORANT, self::ANCIEN_DOCTORANT, self::ANCIENS_CHAMPS_DOCTORANT);
        $this->remplacer('fiche-evaluation-candidature', self::NOUVEAU_CANDIDATURE, self::ANCIEN_CANDIDATURE, self::ANCIENS_CHAMPS_CANDIDATURE);
    }

    /**
     * @param  array<int, array<string, mixed>>  $champs
     */
    private function remplacer(string $code, string $avant, string $apres, array $champs): void
    {
        $modele = ModeleActe::query()->where('code', $code)->first();
        $comparable = fn (string $texte): string => (string) preg_replace('/\s+/', ' ', trim($texte));

        if ($modele !== null && $comparable($modele->corps) === $comparable($avant)) {
            $modele->update(['corps' => $apres, 'champs' => $champs]);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function champsDoctorant(): array
    {
        return [
            ['cle' => 'niveau_evalue', 'libelle' => 'Niveau', 'type' => 'texte', 'obligatoire' => true],
            ['cle' => 'audition', 'libelle' => "Date d'audition (avec l'heure et la modalité)", 'type' => 'texte', 'obligatoire' => true],
            ['cle' => 'examinateur_1', 'libelle' => 'Examinateur 1', 'type' => 'membre', 'obligatoire' => false],
            ['cle' => 'examinateur_2', 'libelle' => 'Examinateur 2', 'type' => 'membre', 'obligatoire' => false],
            ['cle' => 'examinateur_3', 'libelle' => 'Examinateur 3', 'type' => 'membre', 'obligatoire' => false],
            ['cle' => 'examinateur_4', 'libelle' => 'Examinateur 4', 'type' => 'membre', 'obligatoire' => false],
            ['cle' => 'examinateur_5', 'libelle' => 'Examinateur 5', 'type' => 'membre', 'obligatoire' => false],
            ['cle' => 'evaluation_rapport', 'libelle' => "Évaluation du rapport d'avancement", 'type' => 'texte_long', 'obligatoire' => false],
            ['cle' => 'avis_comite', 'libelle' => 'Avis du comité de suivi', 'type' => 'choix', 'options' => ['Validé', 'Validé sous réserve', 'Non validé'], 'obligatoire' => true],
            ['cle' => 'remarques_comite', 'libelle' => 'Remarques et recommandations', 'type' => 'texte_long', 'obligatoire' => false],
            ['cle' => 'decision_comite', 'libelle' => "Décision du Conseil de l'École Doctorale", 'type' => 'texte', 'obligatoire' => true],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function champsCandidature(): array
    {
        return [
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
        ];
    }

    private const ANCIENS_CHAMPS_DOCTORANT = [
        ['cle' => 'niveau_evalue', 'libelle' => 'Niveau', 'type' => 'texte', 'obligatoire' => true],
        ['cle' => 'seance_evaluation', 'libelle' => 'Séance', 'type' => 'texte', 'obligatoire' => false],
        ['cle' => 'date_evaluation', 'libelle' => "Date de l'évaluation", 'type' => 'date', 'obligatoire' => true],
        ['cle' => 'examinateurs_comite', 'libelle' => 'Examinateurs', 'type' => 'texte_long', 'obligatoire' => false],
        ['cle' => 'evaluation_rapport', 'libelle' => "Évaluation du rapport d'avancement", 'type' => 'texte_long', 'obligatoire' => false],
        ['cle' => 'credits_accordes', 'libelle' => 'Crédits accordés', 'type' => 'texte', 'obligatoire' => false],
        ['cle' => 'avis_comite', 'libelle' => 'Avis du comité de suivi', 'type' => 'choix', 'options' => ['Validé', 'Validé sous réserve', 'Non validé'], 'obligatoire' => true],
        ['cle' => 'remarques_comite', 'libelle' => 'Remarques et recommandations', 'type' => 'texte_long', 'obligatoire' => false],
        ['cle' => 'decision_comite', 'libelle' => 'Décision', 'type' => 'texte', 'obligatoire' => true],
    ];

    private const ANCIENS_CHAMPS_CANDIDATURE = [
        ['cle' => 'date_audition', 'libelle' => "Date d'audition", 'type' => 'date', 'obligatoire' => true],
        ['cle' => 'heure_audition', 'libelle' => "Heure d'audition", 'type' => 'heure', 'obligatoire' => false],
        ['cle' => 'examinateur_1', 'libelle' => 'Examinateur 1', 'type' => 'membre', 'obligatoire' => true],
        ['cle' => 'examinateur_2', 'libelle' => 'Examinateur 2', 'type' => 'membre', 'obligatoire' => false],
        ['cle' => 'examinateur_3', 'libelle' => 'Examinateur 3', 'type' => 'membre', 'obligatoire' => false],
        ['cle' => 'decision_examinateurs', 'libelle' => 'Décision des examinateurs', 'type' => 'texte_long', 'obligatoire' => true],
        ['cle' => 'decision_conseil', 'libelle' => "Décision du Conseil de l'École Doctorale", 'type' => 'choix', 'options' => ['Admission', 'Admission sous réserve', 'Ajournement', 'Refus'], 'obligatoire' => true],
        ['cle' => 'modalite_audition', 'libelle' => "Modalité de l'audition", 'type' => 'choix', 'options' => ['PRESENTIEL', 'EN LIGNE'], 'obligatoire' => true],
    ];

    private const ANCIEN_DOCTORANT = <<<'HTML'
<p style="text-align: center">(Cette fiche sera jointe au dossier du Doctorant)</p>
<p>Doctorant : <strong>{{nom_complet}}</strong></p>
<p>Niveau : {{niveau_evalue}}</p>
<p>Titre de la thèse : {{sujet_these}}</p>
<p>Nom du directeur de thèse : <strong>{{directeur_these}}</strong></p>
<p>Nom du co-directeur (éventuel) : <strong>{{co_directeur}}</strong></p>
<p>Équipe d'Accueil Doctorale : {{equipe}}</p>
<p>Séance : {{seance_evaluation}}</p>
<p>Date de l'évaluation : {{date_evaluation}}</p>
<p>Examinateurs : {{examinateurs_comite}}</p>
<p>Évaluation du rapport d'avancement : {{evaluation_rapport}}</p>
<p>Crédits accordés : {{credits_accordes}}</p>
<p>Avis du comité de suivi : <strong>{{avis_comite}}</strong></p>
<p>Remarques et recommandations : {{remarques_comite}}</p>
<p>Décision : <strong>{{decision_comite}}</strong></p>
HTML;

    private const NOUVEAU_DOCTORANT = <<<'HTML'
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
<p>Date d'audition : {{audition}}</p>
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
HTML;

    private const ANCIEN_CANDIDATURE = <<<'HTML'
<p style="text-align: center">(Cette fiche sera jointe au dossier du Doctorant)</p>
<p>Candidat : <strong>{{nom_complet}}</strong></p>
<p>Titre de la thèse : {{sujet_these}}</p>
<p>Nom du directeur de thèse : <strong>{{directeur_these}}</strong></p>
<p>Nom du co-directeur (éventuel) : <strong>{{co_directeur}}</strong></p>
<p>Nom du co-encadrant (éventuel) : {{co_encadrant}}</p>
<p>Équipe d'Accueil Doctorale : {{equipe}}</p>
<p>Date d'audition : {{date_audition}}</p>
<p>Heure d'audition : {{heure_audition}}</p>
<p>Examinateur 1 : {{examinateur_1}}</p>
<p>Examinateur 2 : {{examinateur_2}}</p>
<p>Examinateur 3 : {{examinateur_3}}</p>
<p>Décision des examinateurs : <strong>{{decision_examinateurs}}</strong></p>
<p>Décision du Conseil de l'École Doctorale : <strong>{{decision_conseil}}</strong></p>
<p>Modalité de l'audition : {{modalite_audition}}</p>
HTML;

    private const NOUVEAU_CANDIDATURE = <<<'HTML'
<p style="text-align: center">(Cette fiche sera jointe au dossier du Doctorant)</p>
<p>Candidat(e) : <strong>{{nom_complet}}</strong></p>
<p>Titre de la thèse : «&nbsp;<strong>{{sujet_these}}</strong>&nbsp;»</p>
<ul>
<li>Nom du directeur de thèse : <strong>{{directeur_these}}</strong></li>
<li>Nom du co-directeur : <strong>{{co_directeur}}</strong></li>
<li>Nom du co-encadrant : <strong>{{co_encadrant}}</strong></li>
</ul>
<p>Équipe d'Accueil : {{equipe}}</p>
<p>Date d'audition : {{date_audition}}, heure d'audition : {{heure_audition}} et l'audition s'est déroulée en {{modalite_audition}}</p>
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
HTML;
};
