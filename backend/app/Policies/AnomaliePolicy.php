<?php

namespace App\Policies;

use App\Models\User;

/**
 * Les anomalies des dossiers ne concernent que la scolarité.
 */
class AnomaliePolicy
{
    public function gerer(User $user): bool
    {
        return $user->estSuperAdmin();
    }
}
