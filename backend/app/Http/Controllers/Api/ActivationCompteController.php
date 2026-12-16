<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleUtilisateur;
use App\Http\Controllers\Controller;
use App\Http\Resources\UtilisateurResource;
use App\Models\CodeVerification;
use App\Models\User;
use App\Notifications\CodeActivation;
use App\Support\JournalSecurite;
use App\Support\Telephone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Throwable;

/**
 * « Créer mon accès » : un doctorant ou un membre d'équipe, déjà enregistré par la scolarité, active son compte
 * avec son e-mail ou son numéro : code à 4 chiffres envoyé à son adresse e-mail, puis choix du mot de passe.
 */
class ActivationCompteController extends Controller
{
    public function demander(Request $request): JsonResponse
    {
        $request->validate(['identifiant' => ['required', 'string', 'max:190']], ['identifiant.required' => 'Indiquez votre adresse e-mail ou votre numéro de téléphone.']);
        $identifiant = trim($request->string('identifiant')->toString());
        $parEmail = str_contains($identifiant, '@');

        $comptes = User::query()
            ->whereIn('role', [RoleUtilisateur::Doctorant->value, RoleUtilisateur::MembreEad->value])
            ->where('actif', true)
            ->when(
                $parEmail,
                fn ($q) => $q->where('email', mb_strtolower($identifiant)),
                fn ($q) => $q->where('telephone', Telephone::normaliser($identifiant) ?? '-'),
            )
            ->limit(2)
            ->get();

        if ($comptes->isEmpty()) {
            return $this->refus('identifiant', $parEmail
                ? 'Aucun compte ne correspond à cette adresse. Vérifiez-la, ou adressez-vous à la scolarité de l\'École.'
                : 'Aucun compte ne correspond à ce numéro. Essayez avec votre adresse e-mail, ou adressez-vous à la scolarité.');
        }

        if ($comptes->count() > 1) {
            return $this->refus('identifiant', 'Plusieurs comptes ont ce numéro : utilisez votre adresse e-mail.');
        }

        /** @var User $user */
        $user = $comptes->first();

        if ($user->derniere_connexion_le !== null) {
            return response()->json([
                'message' => 'Ce compte est déjà activé : connectez-vous, ou utilisez « Mot de passe oublié ».',
                'code' => 'deja_active',
            ], 409);
        }

        if (RateLimiter::tooManyAttempts(self::cleDemandes($user), CodeVerification::DEMANDES_MAX_PAR_HEURE) || self::tropEchecs($user)) {
            return self::compteBloque($user);
        }

        $code = self::codeEnCours($user);
        if (! $this->envoyer($user, $code)) {
            return self::messagerieEnPanne();
        }

        RateLimiter::hit(self::cleDemandes($user), 3600);
        CodeVerification::query()->where('user_id', $user->id)->whereNull('utilise_le')->delete();
        $demande = CodeVerification::query()->create([
            'user_id' => $user->id,
            /* Toujours par e-mail, même si la personne s'est identifiée par son numéro de téléphone. */
            'canal' => 'email',
            'code_hash' => self::empreinte($code),
            'expire_le' => now()->addMinutes(CodeVerification::DUREE_MINUTES),
            'dernier_envoi_le' => now(),
        ]);

        return response()->json(['data' => $this->etat($demande, $user)], 201);
    }

    public function renvoyer(Request $request): JsonResponse
    {
        $demande = $this->demande($request);

        if (! $demande || $demande->verifie_le) {
            return $this->refus('code', 'Cette demande n\'est plus valable : recommencez.');
        }

        if ($attente = $demande->attenteRenvoi()) {
            return response()->json(['message' => "Patientez {$attente} secondes avant de demander un nouveau code.", 'renvoyer_dans' => $attente], 429);
        }

        if ($demande->envois >= CodeVerification::ENVOIS_MAX) {
            return response()->json(['message' => 'Trop de codes envoyés. Réessayez dans une heure, ou adressez-vous à la scolarité.'], 429);
        }

        if (self::tropEchecs($demande->user)) {
            return self::compteBloque($demande->user);
        }

        $code = self::codeEnCours($demande->user);
        if (! $this->envoyer($demande->user, $code)) {
            return self::messagerieEnPanne();
        }

        $demande->update([
            'code_hash' => self::empreinte($code),
            'expire_le' => now()->addMinutes(CodeVerification::DUREE_MINUTES),
            'essais' => 0,
            'envois' => $demande->envois + 1,
            'dernier_envoi_le' => now(),
        ]);

        return response()->json(['data' => $this->etat($demande, $demande->user), 'message' => 'Code renvoyé.']);
    }

    public function verifier(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'digits:4']], ['code.required' => 'Saisissez le code à 4 chiffres.', 'code.digits' => 'Le code a 4 chiffres.']);
        $demande = $this->demande($request);

        if (! $demande || $demande->verifie_le) {
            return $this->refus('code', 'Cette demande n\'est plus valable : recommencez.');
        }

        if ($demande->estExpire()) {
            return $this->refus('code', 'Ce code a expiré : demandez-en un nouveau.');
        }

        if ($demande->essais >= CodeVerification::ESSAIS_MAX) {
            return $this->refus('code', 'Trop d\'essais : demandez un nouveau code.');
        }

        if (self::tropEchecs($demande->user)) {
            return self::compteBloque($demande->user);
        }

        if (! hash_equals($demande->code_hash, self::empreinte($request->string('code')->toString()))) {
            $demande->increment('essais');
            RateLimiter::hit(self::cleEchecs($demande->user), 86400);
            JournalSecurite::noter('activation_code_refuse', ['compte' => $demande->user_id], 'warning');
            $reste = CodeVerification::ESSAIS_MAX - $demande->essais;
            if ($reste <= 0) {
                Cache::forget(self::cleCode($demande->user));
            }

            return $this->refus('code', $reste > 0 ? "Code incorrect. Il reste {$reste} essai".($reste > 1 ? 's' : '').'.' : 'Trop d\'essais : demandez un nouveau code.');
        }

        Cache::forget(self::cleCode($demande->user));
        $jeton = Str::random(48);
        $demande->update(['verifie_le' => now(), 'jeton_hash' => hash('sha256', $jeton)]);

        return response()->json(['data' => ['jeton' => $jeton, 'nom' => $demande->user->name]]);
    }

    /**
     * Mot de passe choisi : le compte est activé et la personne est connectée.
     */
    public function terminer(Request $request): JsonResponse|UtilisateurResource
    {
        $request->validate(
            ['jeton' => ['required', 'string'], 'password' => ['required', 'string', 'confirmed', Password::defaults()]],
            ['password.confirmed' => 'Les deux mots de passe ne sont pas identiques.'],
            ['password' => 'mot de passe'],
        );
        $demande = $this->demande($request);

        if (! $demande || ! $demande->verifie_le || $demande->utilise_le
            || $demande->verifie_le->addMinutes(CodeVerification::DUREE_JETON_MINUTES)->isPast()
            || ! hash_equals((string) $demande->jeton_hash, hash('sha256', $request->string('jeton')->toString()))) {
            return $this->refus('password', 'Le délai est dépassé : recommencez la création de votre accès.');
        }

        $user = $demande->user;
        $user->forceFill(['password' => $request->string('password')->toString(), 'remember_token' => Str::random(60), 'email_verified_at' => $user->email_verified_at ?? now()])->save();
        $demande->update(['utilise_le' => now()]);
        CodeVerification::query()->where('user_id', $user->id)->whereKeyNot($demande->id)->delete();

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $user->forceFill(['derniere_connexion_le' => now()])->save();
        RateLimiter::clear(self::cleEchecs($user));
        JournalSecurite::noter('compte_active', ['utilisateur' => $user->id]);

        return new UtilisateurResource($user->load(['doctorant', 'equipesAccueil']));
    }

    /**
     * Codes faux sur un même compte en 24 heures, toutes demandes confondues : sans ce plafond, recommencer une demande
     * permettrait d'essayer les 10 000 codes possibles.
     */
    private static function tropEchecs(User $user): bool
    {
        return RateLimiter::tooManyAttempts(self::cleEchecs($user), CodeVerification::ECHECS_MAX_PAR_JOUR);
    }

    private static function compteBloque(User $user): JsonResponse
    {
        JournalSecurite::noter('activation_bloquee', ['compte' => $user->id], 'warning');

        return response()->json(['message' => 'Trop d\'essais pour ce compte. Réessayez plus tard, ou adressez-vous à la scolarité de l\'École.'], 429);
    }

    private static function cleEchecs(User $user): string
    {
        return 'activation-echecs:'.$user->id;
    }

    private static function cleDemandes(User $user): string
    {
        return 'activation-demandes:'.$user->id;
    }

    private function demande(Request $request): ?CodeVerification
    {
        $id = $request->string('demande')->toString();

        return Str::isUuid($id) ? CodeVerification::query()->with('user')->find($id) : null;
    }

    private static function cleCode(User $user): string
    {
        return 'activation-code:'.$user->id;
    }

    /**
     * Le code déjà envoyé tant qu'il est valable, sinon un nouveau. Un e-mail met parfois une minute à arriver : la personne en
     * redemande un, puis saisit le premier reçu. Tous ses e-mails portent donc le même code (gardé chiffré, le temps de sa validité).
     */
    private static function codeEnCours(User $user): string
    {
        $garde = Cache::get(self::cleCode($user));
        $code = is_string($garde) ? (string) rescue(fn () => Crypt::decryptString($garde), '', report: false) : '';
        $code = $code !== '' ? $code : self::nouveauCode();
        Cache::put(self::cleCode($user), Crypt::encryptString($code), now()->addMinutes(CodeVerification::DUREE_MINUTES));

        return $code;
    }

    /**
     * Envoyé avant de répondre : la page n'annonce un code que si la messagerie l'a accepté.
     */
    private function envoyer(User $user, string $code): bool
    {
        try {
            $user->notifyNow(new CodeActivation($code, 'email'));

            return true;
        } catch (Throwable $exception) {
            Log::error('Envoi du code d\'activation par e-mail impossible', ['compte' => $user->id, 'message' => $exception->getMessage()]);

            return false;
        }
    }

    private static function messagerieEnPanne(): JsonResponse
    {
        return response()->json(['message' => 'Le code n\'a pas pu être envoyé : la messagerie de l\'École ne répond pas pour le moment. Réessayez dans quelques minutes.'], 503);
    }

    /**
     * @return array{demande: string, canal: string, destination: string, renvoyer_dans: int, expire_dans: int}
     */
    private function etat(CodeVerification $demande, User $user): array
    {
        return [
            'demande' => $demande->id,
            'canal' => $demande->canal,
            'destination' => self::masquerEmail($user->email),
            'renvoyer_dans' => $demande->attenteRenvoi(),
            'expire_dans' => (int) max(0, now()->diffInSeconds($demande->expire_le, false)),
        ];
    }

    private function refus(string $champ, string $message, int $statut = 422): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => [$champ => [$message]]], $statut);
    }

    /**
     * Empreinte du code (HMAC avec la clé de l'application) : instantanée, et le code n'est jamais stocké en clair.
     */
    private static function empreinte(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private static function nouveauCode(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    /** « fanja.rabe@gmail.com » devient « f•••••••e@gmail.com » */
    public static function masquerEmail(string $email): string
    {
        [$nom, $domaine] = explode('@', $email, 2) + [1 => ''];

        return mb_substr($nom, 0, 1).str_repeat('•', max(2, mb_strlen($nom) - 2)).(mb_strlen($nom) > 2 ? mb_substr($nom, -1) : '').'@'.$domaine;
    }
}
