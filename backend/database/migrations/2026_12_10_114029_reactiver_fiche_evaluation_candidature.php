<?php

use App\Models\ModeleActe;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * La fiche d'évaluation de candidature est de nouveau délivrée : automatiquement à l'admission (jury et décision
     * de la séance de présentation), et à la main si besoin. Elle remplace le scan de la fiche signée.
     */
    public function up(): void
    {
        ModeleActe::query()->where('code', 'fiche-evaluation-candidature')->update(['actif' => true]);
    }

    public function down(): void
    {
        ModeleActe::query()->where('code', 'fiche-evaluation-candidature')->update(['actif' => false]);
    }
};
