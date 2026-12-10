<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rappels de paiement et récapitulatif des retards, chaque matin
Schedule::command('paiements:rappels')->dailyAt('08:00')->withoutOverlapping();

// Rappel du dépôt du livre de thèse aux doctorants en dérogation (une fois par semaine au plus chacun)
Schedule::command('theses:rappels-livre')->dailyAt('08:15')->withoutOverlapping();

// Contrôle de tous les dossiers doctorants (liste des anomalies), chaque nuit
Schedule::command('anomalies:controler')->dailyAt('02:00')->withoutOverlapping();
