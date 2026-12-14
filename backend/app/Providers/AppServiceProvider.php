<?php

namespace App\Providers;

use App\Http\Controllers\Api\AuthentificationController;
use App\Models\Doctorant;
use App\Models\EquipeAccueil;
use App\Models\Inscription;
use App\Models\MembreEquipe;
use App\Models\ProgrammeDoctoral;
use App\Models\Reglage;
use App\Models\User;
use App\Notifications\Canaux\Contrats\EnvoiSms;
use App\Notifications\Canaux\Contrats\EnvoiWhatsApp;
use App\Notifications\Canaux\Pilotes\SmsJournal;
use App\Notifications\Canaux\Pilotes\SmsMapi;
use App\Notifications\Canaux\Pilotes\WhatsAppJournal;
use App\Notifications\Canaux\Pilotes\WhatsAppMeta;
use App\Support\Courriel;
use App\Support\SiteVitrine;
use App\Support\Sms;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Reglage::MEMOIRE, fn (): array => Reglage::query()->pluck('valeur', 'cle')->all());
        $this->app->bind(EnvoiSms::class, fn () => Sms::configure() ? new SmsMapi : new SmsJournal);
        $this->app->bind(EnvoiWhatsApp::class, fn () => config('services.whatsapp.pilote') === 'meta' ? new WhatsAppMeta : new WhatsAppJournal);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        $this->limiterDebits();

        // Les liens de mot de passe ouvrent l'interface Nuxt, pas une page Laravel.
        ResetPassword::createUrlUsing(fn ($user, string $token): string => config('app.frontend_url')
            .'/mot-de-passe/'.$token.'?email='.urlencode($user->getEmailForPasswordReset()));

        ResetPassword::toMailUsing(function (User $user, string $jeton): MailMessage {
            return Courriel::message('Nouveau mot de passe', 'Bonjour '.$user->name.',')
                ->line('Vous avez demandé un nouveau mot de passe pour votre compte '.$user->email.'.')
                ->action('Choisir un nouveau mot de passe', call_user_func(ResetPassword::$createUrlCallback, $user, $jeton))
                ->line('Ce lien est valable '.config('auth.passwords.users.expire').' minutes et ne sert qu\'une fois.')
                ->line('Si vous n\'avez rien demandé, ignorez ce message : votre mot de passe actuel reste valable.');
        });

        // Ce que le site vitrine publie (équipes, programmes, membres, annuaire, effectifs) : il est prévenu à chaque changement.
        foreach ([EquipeAccueil::class, ProgrammeDoctoral::class, MembreEquipe::class, Doctorant::class, Inscription::class] as $modele) {
            $modele::saved(fn () => SiteVitrine::signalerChangement());
            $modele::deleted(fn () => SiteVitrine::signalerChangement());
        }
    }

    /**
     * Limites de débit. Par adresse IP, elles restent larges : tout un campus peut sortir par la même adresse.
     * La protection d'un compte vient des limites par adresse e-mail ou par compte, qui ne comptent que les échecs.
     */
    private function limiterDebits(): void
    {
        $echec = fn (Response $reponse): bool => $reponse->getStatusCode() === 422;
        $saisie = fn (Request $request, string $champ): string => is_string($request->input($champ)) ? hash('sha256', mb_strtolower(trim($request->input($champ)))) : '-';

        RateLimiter::for('connexion', fn (Request $request): array => [
            Limit::perMinute(6)->by('saisie|'.$saisie($request, 'email').'|'.$request->ip()),
            Limit::perMinute(40)->by('ip|'.$request->ip()),
            Limit::perHour(100)->by('compte|'.$saisie($request, 'email'))->after($echec),
        ]);

        RateLimiter::for('deux-facteurs', fn (Request $request): array => [
            Limit::perMinute(30)->by('ip|'.$request->ip()),
            Limit::perHour(20)->by('compte|'.(($request->hasSession() ? $request->session()->get(AuthentificationController::DEUX_FACTEURS) : null)['id'] ?? $request->ip()))->after($echec),
        ]);

        RateLimiter::for('mot-de-passe', fn (Request $request): array => [
            Limit::perMinute(6)->by('saisie|'.$saisie($request, 'email').'|'.$request->ip()),
            Limit::perMinute(20)->by('ip|'.$request->ip()),
            Limit::perHour(10)->by('compte|'.$saisie($request, 'email')),
        ]);

        RateLimiter::for('activation-demande', fn (Request $request): array => [
            Limit::perMinute(15)->by('minute|'.$request->ip()),
            Limit::perHour(150)->by('heure|'.$request->ip()),
        ]);

        RateLimiter::for('activation-code', fn (Request $request): Limit => Limit::perMinute(60)->by($request->ip()));

        // Utilisateur connecté : usage normal jamais gêné, aspiration automatique des dossiers ou des PDF freinée
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(300)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('documents', fn (Request $request): Limit => Limit::perMinute(90)->by($request->user()?->id ?: $request->ip()));
        // Envoi d'un reçu de versement (fichier jusqu'à 10 Mo) : large pour un doctorant, fermé à un envoi en boucle
        RateLimiter::for('versements', fn (Request $request): Limit => Limit::perHour(30)->by($request->user()?->id ?: $request->ip()));
        // Programme d'une séance envoyé à une adresse saisie : toute une séance à la suite, jamais un envoi en boucle
        RateLimiter::for('envoi-programme', fn (Request $request): Limit => Limit::perHour(150)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('mot-de-passe-actuel', fn (Request $request): Limit => Limit::perMinute(6)->by($request->user()?->id ?: $request->ip()));
    }
}
