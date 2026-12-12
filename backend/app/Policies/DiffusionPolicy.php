<?php

namespace App\Policies;

use App\Models\Diffusion;
use App\Models\User;

/**
 * L'administration écrit et envoie ; une personne ne lit que les messages qui lui ont été envoyés.
 */
class DiffusionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->estSuperAdmin();
    }

    public function view(User $user, Diffusion $diffusion): bool
    {
        return $user->estSuperAdmin()
            || (! $diffusion->estBrouillon() && $diffusion->destinataires()->where('user_id', $user->id)->exists());
    }

    public function create(User $user): bool
    {
        return $user->estSuperAdmin();
    }

    public function update(User $user, Diffusion $diffusion): bool
    {
        return $user->estSuperAdmin();
    }

    public function delete(User $user, Diffusion $diffusion): bool
    {
        return $user->estSuperAdmin();
    }
}
