<?php

namespace Database\Seeders;

use App\Models\EquipeAccueil;
use Illuminate\Database\Seeder;

/**
 * Les huit équipes d'accueil de l'EDGVM, avec les mêmes sigles que le site vitrine.
 */
class EquipesAccueilSeeder extends Seeder
{
    public const EQUIPES = [
        'EAD 1' => "Biotechnologie Analytique et Impacts Physiopathologiques des Déchets, de l'environnement et de l'eau",
        'EAD 2' => 'Valorisation Pharmacologique et Cosmétique de la Biodiversité Végétale et des ressources Marines',
        'EAD 3' => "Conception et Développement de Modèles Biologiques in vitro et in Vivo pour découvrir des Médicaments d'origine Naturelle",
        'EAD 4' => 'Géoressources et Développement Durable',
        'EAD 5' => 'Physiologie, Hygiène et Alimentation Animale',
        'EAD 6' => 'Aliments, Nutrition et Sécurité Alimentaire',
        'EAD 7' => "Sciences des Sociétés et Sciences de l'Homme",
        'EAD 8' => 'Science de la Structure de la Société et de la Matière',
    ];

    public function run(): void
    {
        foreach (self::EQUIPES as $sigle => $nom) {
            EquipeAccueil::query()->firstOrCreate(['sigle' => $sigle], ['nom' => $nom]);
        }
    }
}
