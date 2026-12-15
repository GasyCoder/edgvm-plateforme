<?php

namespace App\Actions;

use App\Models\Doctorant;
use App\Notifications\RappelDepotLivre;
use App\Support\RythmeEnvoi;

/**
 * Rappelle à un doctorant de déposer son livre de thèse : seulement si son compte est actif
 * et qu'aucun rappel n'est parti depuis 7 jours (commande quotidienne ou bouton de sa fiche).
 */
class RappelerDepotLivre
{
    public function __invoke(Doctorant $doctorant): bool
    {
        $user = $doctorant->user;

        if (! $user?->actif || $user->notifications()->where('type', RappelDepotLivre::class)->where('created_at', '>=', now()->subDays(7))->exists()) {
            return false;
        }

        $user->notify((new RappelDepotLivre)->delay(['mail' => RythmeEnvoi::prochain()]));

        return true;
    }
}
