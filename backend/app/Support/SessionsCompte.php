<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ferme les sessions ouvertes d'un compte (autres appareils) et annule ses « Rester connecté » :
 * mot de passe changé, compte désactivé, rôle modifié.
 */
class SessionsCompte
{
    /**
     * @param  string|null  $sauf  session à garder (celle de la personne qui change son mot de passe)
     */
    public static function fermer(User $user, ?string $sauf = null): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))->table(config('session.table'))
            ->where('user_id', $user->getKey())
            ->when($sauf, fn ($requete) => $requete->where('id', '!=', $sauf))
            ->delete();
    }
}
