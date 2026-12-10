<?php

namespace App\Policies;

use App\Models\DemandeDocument;
use App\Models\User;

/**
 * Le doctorant demande et suit ses propres demandes ; la scolarité les traite ; un membre d'équipe n'y a pas accès.
 */
class DemandeDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->estSuperAdmin() || ($user->estDoctorant() && $user->doctorant !== null);
    }

    public function view(User $user, DemandeDocument $demande): bool
    {
        return $user->estSuperAdmin() || $this->estLaSienne($user, $demande);
    }

    public function create(User $user): bool
    {
        return $user->estDoctorant() && $user->doctorant !== null;
    }

    public function annuler(User $user, DemandeDocument $demande): bool
    {
        return $this->estLaSienne($user, $demande);
    }

    public function traiter(User $user, DemandeDocument $demande): bool
    {
        return $user->estSuperAdmin();
    }

    private function estLaSienne(User $user, DemandeDocument $demande): bool
    {
        return $user->estDoctorant() && $user->doctorant?->id === $demande->doctorant_id;
    }
}
