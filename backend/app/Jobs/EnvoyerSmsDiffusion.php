<?php

namespace App\Jobs;

use App\Enums\StatutEnvoi;
use App\Models\DestinataireDiffusion;
use App\Notifications\Canaux\Contrats\EnvoiSms;
use App\Notifications\Canaux\SmsImpossible;
use App\Support\TexteSms;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Envoie le SMS d'un message de l'École à une personne et note le résultat. Un seul essai : chaque SMS est payant,
 * la scolarité relance elle-même les échecs.
 */
class EnvoyerSmsDiffusion implements ShouldQueue
{
    use Queueable;

    public const INTERVALLE_SECONDES = 1;

    public int $tries = 1;

    public function __construct(public int $destinataireId) {}

    /**
     * @param  iterable<int>  $destinataires
     */
    public static function etaler(iterable $destinataires): void
    {
        $rang = 0;

        foreach ($destinataires as $id) {
            self::dispatch($id)->delay(now()->addSeconds($rang++ * self::INTERVALLE_SECONDES));
        }
    }

    public function handle(EnvoiSms $envoi): void
    {
        $destinataire = DestinataireDiffusion::query()->with('diffusion')->find($this->destinataireId);

        if ($destinataire === null || $destinataire->telephone === null || $destinataire->statut_sms !== StatutEnvoi::EnAttente) {
            return;
        }

        try {
            $envoi->envoyer($destinataire->telephone, TexteSms::preparer((string) $destinataire->diffusion->texte_sms));
        } catch (SmsImpossible $exception) {
            $destinataire->update(['statut_sms' => StatutEnvoi::Echec, 'erreur_sms' => $exception->getMessage()]);

            return;
        }

        $destinataire->update(['statut_sms' => StatutEnvoi::Envoye, 'sms_envoye_le' => now(), 'erreur_sms' => null]);
    }

    public function failed(?Throwable $exception): void
    {
        DestinataireDiffusion::query()->whereKey($this->destinataireId)->where('statut_sms', StatutEnvoi::EnAttente->value)
            ->update(['statut_sms' => StatutEnvoi::Echec->value, 'erreur_sms' => 'Envoi interrompu : le SMS est peut-être parti, à vérifier avant de relancer.']);
    }
}
