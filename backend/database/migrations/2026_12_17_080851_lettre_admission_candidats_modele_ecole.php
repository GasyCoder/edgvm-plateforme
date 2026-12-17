<?php

use App\Models\ModeleActe;
use Database\Seeders\ModelesActesSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * L'admission d'un candidat devient la lettre d'admission en D1 de l'École (demandé par l'utilisateur), jointe à l'e-mail
     * avec la fiche d'évaluation de candidature. Seul un texte jamais retouché par l'École est remplacé ; les actes délivrés ne changent pas.
     */
    public function up(): void
    {
        $this->remplacer(self::ANCIEN_CORPS, [
            'nom' => "Lettre d'admission en doctorat",
            'titre' => "LETTRE D'ADMISSION EN PREMIÈRE ANNÉE DE DOCTORAT",
            'champs' => [],
            'corps' => ModelesActesSeeder::LETTRE_ADMISSION,
        ]);
    }

    public function down(): void
    {
        $this->remplacer(ModelesActesSeeder::LETTRE_ADMISSION, [
            'nom' => 'Admission en doctorat',
            'titre' => 'ADMISSION EN DOCTORAT',
            'champs' => [['cle' => 'date_presentation', 'libelle' => 'Date de présentation du projet de thèse', 'type' => 'date', 'obligatoire' => true]],
            'corps' => self::ANCIEN_CORPS,
        ]);
    }

    /**
     * @param  array<string, mixed>  $valeurs
     */
    private function remplacer(string $avant, array $valeurs): void
    {
        $modele = ModeleActe::query()->where('code', 'admission-doctorat')->first();
        $comparable = fn (string $texte): string => (string) preg_replace('/\s+/', ' ', trim($texte));

        if ($modele !== null && $comparable($modele->corps) === $comparable($avant)) {
            $modele->update($valeurs);
        }
    }

    private const ANCIEN_CORPS = <<<'HTML'
<p style="text-align: justify"><strong>{{civilite}} {{nom_complet}}</strong>, à la suite de votre présentation du projet de thèse en date du {{date_presentation}}, l'École Doctorale Génie du Vivant et Modélisation a le plaisir de vous informer que votre candidature en doctorat a été retenue et vous êtes bien {{admis}} au sein de notre École Doctorale pour suivre une formation doctorale de trois ans qui se déroulera de {{annee_debut}} à {{annee_fin}}.</p>
<p style="text-align: justify">À ce titre, vous êtes autorisés à vous inscrire en D1 et invités à régler vos droits d'inscription. Nous vous remercions de bien vouloir prendre contact avec notre secrétariat principal le plus rapidement possible afin de procéder à votre inscription.</p>
<p style="text-align: justify">Une attestation d'inscription vous sera délivrée dès la fin du processus de votre admission.</p>
<p style="text-align: justify">L'École Doctorale Génie du Vivant et Modélisation vous souhaite la bienvenue et une belle réussite pour votre projet de thèse.</p>
HTML;
};
