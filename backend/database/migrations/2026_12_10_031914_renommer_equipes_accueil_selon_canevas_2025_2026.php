<?php

use App\Models\EquipeAccueil;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Noms officiels des équipes d'accueil, repris de la ligne « Parcours » du canevas EDGVM 2025-2026.
     *
     * @var array<string, string>
     */
    private const NOMS = [
        'EAD 1' => "Biotechnologie Analytique et Impacts Physiopathologiques des Déchets, de l'environnement et de l'eau",
        'EAD 2' => 'Valorisation Pharmacologique et Cosmétique de la Biodiversité Végétale et des ressources Marines',
        'EAD 3' => "Conception et Développement de Modèles Biologiques in vitro et in Vivo pour découvrir des Médicaments d'origine Naturelle",
        'EAD 4' => 'Géoressources et Développement Durable',
        'EAD 5' => 'Physiologie, Hygiène et Alimentation Animale',
        'EAD 6' => 'Aliments, Nutrition et Sécurité Alimentaire',
        'EAD 7' => "Sciences des Sociétés et Sciences de l'Homme",
    ];

    /**
     * Anciens noms, remis en place par down().
     *
     * @var array<string, string>
     */
    private const ANCIENS_NOMS = [
        'EAD 1' => "Biotechnologies analytiques et impacts physiopathologiques des déchets, de l'environnement et de l'eau",
        'EAD 2' => 'Valorisation pharmacologique et cosmétique de la biodiversité végétale et des ressources marines',
        'EAD 3' => "Conception et développement de modèles biologiques in vitro et in vivo pour découvrir des médicaments d'origine naturelle",
        'EAD 4' => 'Géosciences et Développement Durable',
        'EAD 5' => 'Physiologie, Hygiène et Alimentation Animale',
        'EAD 6' => 'Aliments, Nutrition et Sécurité alimentaire',
        'EAD 7' => "Sciences des Sociétés et Sciences de l'homme (3SH)",
    ];

    public function up(): void
    {
        $this->renommer(self::NOMS);
    }

    public function down(): void
    {
        $this->renommer(self::ANCIENS_NOMS);
    }

    /**
     * @param  array<string, string>  $noms
     */
    private function renommer(array $noms): void
    {
        foreach ($noms as $sigle => $nom) {
            EquipeAccueil::query()->where('sigle', $sigle)->update(['nom' => $nom]);
        }
    }
};
