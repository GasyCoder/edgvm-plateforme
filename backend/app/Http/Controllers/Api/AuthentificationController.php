<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleUtilisateur;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConnexionRequest;
use App\Http\Requests\ModifierMotDePasseRequest;
use App\Http\Requests\MotDePasseOublieRequest;
use App\Http\Requests\ReinitialiserMotDePasseRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\User;
use App\Support\DeuxFacteurs;
use App\Support\JournalSecurite;
use App\Support\SessionsCompte;
use App\Support\Telephone;
use App\Support\Turnstile;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

use function Illuminate\Support\defer;

class AuthentificationController extends Controller
{
    public const DEUX_FACTEURS = 'connexion.deux_facteurs';

    /** Posé après un lien de mot de passe refusé par la messagerie */
    private const MESSAGERIE_EN_PANNE = 'mot-de-passe.messagerie-en-panne';

    /**
     * Connexion par adresse e-mail ou numéro de téléphone. Un refus dit pourquoi, comme « Créer mon accès » le dit déjà
     * (adresse inconnue, accès jamais créé, mot de passe faux) : c'était la principale difficulté des doctorants.
     * Si la double authentification est active, le mot de passe ne suffit pas : la réponse demande le code
     * de l'appli (étape suivante : deuxFacteurs), sans ouvrir de session.
     */
    public function connexion(ConnexionRequest $request): UtilisateurResource|JsonResponse
    {
        $saisie = trim($request->string('email')->toString());
        $parEmail = str_contains($saisie, '@');
        $numero = $parEmail ? null : Telephone::normaliser($saisie);
        $comptes = match (true) {
            $parEmail => User::query()->where('email', mb_strtolower($saisie))->limit(2)->get(),
            $numero !== null && strlen($numero) >= 8 => User::query()->where('telephone', $numero)->limit(2)->get(),
            default => collect(),
        };

        if ($comptes->count() > 1) {
            return $this->refuser($request, 'plusieurs', 'Plusieurs comptes ont ce numéro : utilisez votre adresse e-mail.', $saisie);
        }

        /** @var User|null $user */
        $user = $comptes->first();
        if ($user === null) {
            return $this->refuser($request, 'inconnu', $parEmail
                ? 'Aucun compte ne correspond à cette adresse. Utilisez l\'adresse donnée à la scolarité, ou votre numéro de téléphone.'
                : 'Aucun compte ne correspond à ce numéro. Essayez avec votre adresse e-mail.', $saisie);
        }

        if (! Auth::guard('web')->validate(['email' => $user->email, 'password' => $request->string('password')->toString()])) {
            $aActiver = $user->actif && $user->derniere_connexion_le === null && in_array($user->role, [RoleUtilisateur::Doctorant, RoleUtilisateur::MembreEad], true);

            return $aActiver
                ? $this->refuser($request, 'a_activer', 'Votre accès n\'est pas encore créé : cliquez sur « Créer mon accès » ci-dessous, un code vous sera envoyé par e-mail.', $saisie)
                : $this->refuser($request, 'mot_de_passe', 'Mot de passe incorrect. Réessayez, ou cliquez sur « Mot de passe oublié ? ».', $saisie);
        }

        if (! $user->actif) {
            JournalSecurite::noter('connexion_refusee', ['raison' => 'compte_desactive', 'compte' => $user->id], 'warning');

            throw ValidationException::withMessages(['email' => 'Ce compte est désactivé. Contactez la scolarité de l\'École.']);
        }

        Turnstile::oublierEchecsConnexion($request);

        if ($user->deuxFacteursActive()) {
            $request->session()->put(self::DEUX_FACTEURS, ['id' => $user->id, 'remember' => $request->boolean('remember'), 'expire' => now()->addMinutes(5)->getTimestamp(), 'essais' => 0]);

            return response()->json(['deux_facteurs' => true, 'message' => 'Saisissez le code de votre appli d\'authentification.']);
        }

        return $this->ouvrirSession($request, $user, $request->boolean('remember'));
    }

    /**
     * Refus de connexion : la raison va au journal (e-mail masqué) et à la page, qui propose la bonne suite.
     * Après plusieurs échecs, la réponse annonce que la vérification anti-robot sera demandée.
     */
    private function refuser(Request $request, string $raison, string $message, string $saisie): JsonResponse
    {
        Turnstile::noterEchecConnexion($request);
        JournalSecurite::noter('connexion_refusee', ['raison' => $raison, 'email' => JournalSecurite::masquer(mb_strtolower($saisie))], 'warning');

        return response()->json([
            'message' => $message,
            'errors' => ['email' => [$message]],
            'raison' => $raison,
            'turnstile_requis' => Turnstile::actif() && Turnstile::exigePourConnexion($request),
        ], 422);
    }

    /**
     * Deuxième étape : code de l'appli (ou code de secours), dans les 5 minutes, 5 essais au plus.
     */
    public function deuxFacteurs(Request $request): UtilisateurResource|JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Saisissez le code de votre appli, ou un code de secours.']);
        $attente = $request->session()->get(self::DEUX_FACTEURS);

        if (! is_array($attente) || $attente['expire'] < now()->getTimestamp() || $attente['essais'] >= 5) {
            $request->session()->forget(self::DEUX_FACTEURS);

            return response()->json(['message' => 'Délai dépassé : reconnectez-vous avec votre mot de passe.', 'recommencer' => true], 422);
        }

        $user = User::query()->where('actif', true)->find($attente['id']);
        if (! $user || ! DeuxFacteurs::verifier($user, $request->string('code')->toString())) {
            $request->session()->put(self::DEUX_FACTEURS, [...$attente, 'essais' => $attente['essais'] + 1]);
            JournalSecurite::noter('connexion_refusee', ['raison' => 'deux_facteurs', 'compte' => $attente['id']], 'warning');
            $reste = 4 - $attente['essais'];

            return response()->json(['message' => 'Code incorrect.', 'errors' => ['code' => [$reste > 0 ? "Code incorrect. Il reste {$reste} essai".($reste > 1 ? 's' : '').'.' : 'Code incorrect.']]], 422);
        }

        $request->session()->forget(self::DEUX_FACTEURS);

        return $this->ouvrirSession($request, $user, (bool) $attente['remember']);
    }

    private function ouvrirSession(Request $request, User $user, bool $souvenir): UtilisateurResource
    {
        Auth::guard('web')->login($user, $souvenir);
        $request->session()->regenerate();
        $user->forceFill(['derniere_connexion_le' => now()])->save();
        JournalSecurite::noter('connexion_reussie', ['utilisateur' => $user->id, 'role' => $user->role->value, 'deux_facteurs' => $user->deuxFacteursActive()]);

        return new UtilisateurResource($user->load(['doctorant', 'equipesAccueil']));
    }

    public function deconnexion(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function moi(Request $request): UtilisateurResource
    {
        return new UtilisateurResource($request->user()->load(['doctorant', 'equipesAccueil']));
    }

    /**
     * Toujours la même réponse, que l'adresse existe ou non (pas de fuite de comptes). L'e-mail part après la réponse :
     * le temps de réponse ne dit pas non plus si le compte existe. Après un envoi refusé par la messagerie, tout le monde est
     * prévenu quelques minutes, compte connu ou non, au lieu d'attendre un lien qui ne viendra pas.
     */
    public function motDePasseOublie(MotDePasseOublieRequest $request): JsonResponse
    {
        if (Cache::has(self::MESSAGERIE_EN_PANNE)) {
            return response()->json(['message' => 'La messagerie de l\'École ne répond pas pour le moment : aucun lien ne peut être envoyé. Réessayez dans quelques minutes.'], 503);
        }

        $user = User::query()->where('email', mb_strtolower(trim($request->string('email'))))->where('actif', true)->first();

        if ($user) {
            defer(function () use ($user): void {
                try {
                    Password::broker('users')->sendResetLink(['email' => $user->email]);
                } catch (Throwable $exception) {
                    Cache::put(self::MESSAGERIE_EN_PANNE, true, now()->addMinutes(3));
                    Log::error('Envoi du lien de mot de passe oublié impossible', ['message' => $exception->getMessage()]);
                }
            });
        }

        return response()->json(['message' => 'Si un compte correspond à cette adresse, un lien vient de lui être envoyé.']);
    }

    /**
     * Le lien de premier accès (7 jours) et celui de « mot de passe oublié » (1 heure) passent ici.
     */
    public function reinitialiserMotDePasse(ReinitialiserMotDePasseRequest $request): JsonResponse
    {
        $email = mb_strtolower(trim($request->string('email')));
        $user = User::query()->where('email', $email)->first();
        $broker = $user && $user->derniere_connexion_le === null ? 'invitations' : 'users';

        $statut = Password::broker($broker)->reset(
            ['email' => $email, 'password' => $request->string('password')->toString(), 'password_confirmation' => $request->string('password_confirmation')->toString(), 'token' => $request->string('token')->toString()],
            function (User $compte, string $motDePasse): void {
                $compte->forceFill(['password' => $motDePasse, 'remember_token' => Str::random(60)])->save();
                SessionsCompte::fermer($compte);
                event(new PasswordReset($compte));
                JournalSecurite::noter('mot_de_passe_reinitialise', ['compte' => $compte->id]);
            },
        );

        if ($statut !== Password::PASSWORD_RESET) {
            /* Adresse inconnue et lien périmé : même réponse, pour ne pas dire quels comptes existent */
            throw ValidationException::withMessages(['email' => __($statut === Password::INVALID_USER ? Password::INVALID_TOKEN : $statut)]);
        }

        return response()->json(['message' => 'Votre mot de passe est enregistré. Vous pouvez vous connecter.']);
    }

    public function modifierMotDePasse(ModifierMotDePasseRequest $request): JsonResponse
    {
        $request->user()->update(['password' => $request->string('password')->toString()]);
        SessionsCompte::fermer($request->user(), $request->hasSession() ? $request->session()->getId() : null);
        JournalSecurite::noter('mot_de_passe_modifie');

        return response()->json(['message' => 'Mot de passe modifié.']);
    }
}
