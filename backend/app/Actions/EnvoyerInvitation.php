<?php

namespace App\Actions;

use App\Models\User;
use App\Notifications\InvitationPlateforme;
use App\Support\RythmeEnvoi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

/**
 * Envoie (ou renvoie) le lien qui permet de choisir son mot de passe et d'accéder à la plateforme.
 */
class EnvoyerInvitation
{
    /**
     * En nombre (admission de plusieurs candidats), l'e-mail prend sa place dans le rythme commun ; isolé, il part aussitôt.
     */
    public function __invoke(User $user, bool $enNombre = false): void
    {
        $jeton = Password::broker('invitations')->createToken($user);

        $invitation = new InvitationPlateforme($jeton);
        $user->notify($enNombre ? $invitation->delay(['mail' => RythmeEnvoi::prochain()]) : $invitation);
    }

    /**
     * Date d'envoi du dernier lien encore valable (7 jours), ou null s'il n'y en a pas ou s'il a expiré.
     */
    public function lienValableDepuis(User $user): ?CarbonImmutable
    {
        $envoi = DB::table((string) config('auth.passwords.invitations.table'))->where('email', $user->email)->value('created_at');
        if ($envoi === null) {
            return null;
        }

        $envoi = CarbonImmutable::parse($envoi);

        return $envoi->addMinutes((int) config('auth.passwords.invitations.expire'))->isFuture() ? $envoi : null;
    }
}
