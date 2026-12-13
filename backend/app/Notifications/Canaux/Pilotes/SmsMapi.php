<?php

namespace App\Notifications\Canaux\Pilotes;

use App\Notifications\Canaux\Contrats\EnvoiSms;
use App\Notifications\Canaux\SmsImpossible;
use App\Support\Telephone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * SMS par mAPI (https://mapi.mg/documentation), vers tous les opérateurs de Madagascar.
 * Réglages : SMS_PILOTE=mapi et MAPI_CLE (msk_...), envoyée dans l'en-tête « Token » seul. On se fie au statut HTTP
 * et à « status », jamais au texte des réponses.
 */
class SmsMapi implements EnvoiSms
{
    public function envoyer(string $numeroE164, string $texte): void
    {
        $numero = Telephone::mobileLocal($numeroE164) ?? throw new SmsImpossible('Numéro hors de Madagascar ou incomplet.');

        try {
            $reponse = $this->requete()->asMultipart()->post('/msg/send', ['Recipient' => $numero, 'Message' => $texte, 'Channel' => 'sms']);
        } catch (ConnectionException) {
            /* Peut-être parti malgré tout : on ne réessaie pas seul, pour ne pas payer deux fois. */
            throw new SmsImpossible('Pas de réponse de mAPI : le SMS est peut-être parti, à vérifier avant de relancer.');
        }

        if ($reponse->successful() && $reponse->json('status') === true) {
            return;
        }

        throw new SmsImpossible(match ($reponse->status()) {
            401 => 'Clé mAPI refusée : vérifiez-la sur le serveur.',
            403 => 'Compte mAPI désactivé : contactez leur support.',
            /* Un même 409 dit « numéro mal formé » ou « plus de SMS » : le solde tranche. */
            409 => $this->solde() === 0 ? 'Solde de SMS épuisé : rechargez le compte mAPI.' : 'Numéro refusé par mAPI.',
            default => 'SMS refusé par mAPI, à relancer plus tard.',
        });
    }

    public function solde(): ?int
    {
        try {
            $reponse = $this->requete()->get('/smsoffer/available');
        } catch (ConnectionException) {
            return null;
        }

        return $reponse->successful() && $reponse->json('status') === true ? (int) $reponse->json('available_sms') : null;
    }

    private function requete(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.sms.url'), '/'))
            ->withHeaders(['Token' => (string) config('services.sms.cle')])
            ->acceptJson()->connectTimeout(5)->timeout(20);
    }
}
