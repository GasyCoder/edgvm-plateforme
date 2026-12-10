<?php

namespace App\Console\Commands;

use App\Anomalies\ControleAnomalies;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('anomalies:controler')]
#[Description('Contrôle tous les dossiers doctorants et met à jour la liste des anomalies')]
class ControlerAnomalies extends Command
{
    public function handle(ControleAnomalies $controle): int
    {
        $nombre = $controle->controlerTout();
        $this->info("{$nombre} dossiers contrôlés.");

        return self::SUCCESS;
    }
}
