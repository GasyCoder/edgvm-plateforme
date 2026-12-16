<?php

namespace App\Policies;

use App\Models\ProcesVerbal;
use App\Models\User;

/**
 * La scolarité saisit les PV ; un membre d'équipe lit ceux des doctorants de ses équipes,
 * un doctorant les siens, une fois le résultat notifié (sans les remarques réservées à l'École doctorale).
 */
class ProcesVerbalPolicy
{
    public function view(User $user, ProcesVerbal $procesVerbal): bool
    {
        return $user->can('view', $procesVerbal->doctorant) && (! $user->estDoctorant() || $procesVerbal->resultatAnnonce());
    }

    /**
     * Remarques et recommandations réservées à l'École doctorale.
     */
    public function viewRemarquesEcole(User $user, ProcesVerbal $procesVerbal): bool
    {
        return ! $user->estDoctorant();
    }

    public function create(User $user): bool
    {
        return $user->estSuperAdmin();
    }

    public function update(User $user, ProcesVerbal $procesVerbal): bool
    {
        return $user->estSuperAdmin();
    }

    public function delete(User $user, ProcesVerbal $procesVerbal): bool
    {
        return $user->estSuperAdmin();
    }
}
