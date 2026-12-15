<?php

namespace App\Jobs;

use App\Enums\StatutEnvoi;
use App\Models\DestinataireDiffusion;
use App\Notifications\InformationEcole;
use App\Support\RythmeEnvoi;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Envoie un e-mail de l'École à une personne et note le résultat. Relancé, il n'écrit jamais deux fois à la même.
 */
class EnvoyerDiffusion implements ShouldQueue
{
    use Queueable;

    /** Un e-mail toutes les 3 secondes pour toute la plateforme (`RythmeEnvoi`) : un envoi en rafale fait suspendre le compte d'envoi */
    public const INTERVALLE_SECONDES = RythmeEnvoi::INTERVALLE_SECONDES;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public function __construct(public int $destinataireId) {}

    /**
     * @param  iterable<int>  $destinataires
     */
    public static function etaler(iterable $destinataires): void
    {
        foreach ($destinataires as $id) {
            self::dispatch($id)->delay(now()->addSeconds(RythmeEnvoi::prochain()));
        }
    }

    public function handle(): void
    {
        $destinataire = DestinataireDiffusion::query()->with(['diffusion.pieces', 'diffusion.seance', 'user'])->find($this->destinataireId);

        if ($destinataire === null || $destinataire->statut === StatutEnvoi::Envoye) {
            return;
        }

        Notification::route('mail', $destinataire->email)
            ->notifyNow(new InformationEcole($destinataire->diffusion, $destinataire->nom, avecBouton: (bool) $destinataire->user?->actif));

        $destinataire->update(['statut' => StatutEnvoi::Envoye, 'envoye_le' => now(), 'erreur' => null]);
    }

    public function failed(?Throwable $exception): void
    {
        DestinataireDiffusion::query()->whereKey($this->destinataireId)->where('statut', '!=', StatutEnvoi::Envoye->value)->update([
            'statut' => StatutEnvoi::Echec->value,
            'erreur' => match (true) {
                RythmeEnvoi::messagerieIndisponible($exception) => "Messagerie de l'École indisponible, à relancer",
                in_array($exception?->getCode(), [550, 551, 552, 553, 554], true) => 'Adresse refusée par la messagerie',
                default => 'Envoi impossible, à relancer',
            },
        ]);
    }
}
