<?php

namespace App\Console\Commands;

use App\Actions\RappelerDepotLivre;
use App\Models\Doctorant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Chaque jour : rappel aux doctorants en dérogation qui n'ont pas déposé leur livre de thèse,
 * au plus une fois par semaine chacun. Relancer la commande le même jour n'envoie rien de plus.
 */
#[Signature('theses:rappels-livre')]
#[Description('Rappel du dépôt du livre de thèse aux doctorants en dérogation')]
class RappelsDepotLivre extends Command
{
    public function handle(RappelerDepotLivre $rappeler): int
    {
        $concernes = Doctorant::query()->derogationSansLivre()->with('user')->get();
        $rappels = 0;

        foreach ($concernes as $doctorant) {
            if ($rappeler($doctorant)) {
                $rappels++;
            }
        }

        $this->info("{$concernes->count()} doctorant(s) en dérogation sans livre, {$rappels} rappel(s) envoyé(s).");

        return self::SUCCESS;
    }
}
