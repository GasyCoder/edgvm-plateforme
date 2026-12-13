<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReglagesSmsRequest;
use App\Models\Reglage;
use App\Notifications\Canaux\Contrats\EnvoiSms;
use App\Notifications\Canaux\SmsImpossible;
use App\Support\JournalSecurite;
use App\Support\Sms;
use App\Support\Telephone;
use App\Support\TexteSms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Compte SMS de l'École (Paramètres > SMS) : état, solde, envois automatiques et essai. La clé n'est jamais montrée.
 */
class SmsController extends Controller
{
    public function show(Request $request, EnvoiSms $envoi): JsonResponse
    {
        abort_unless($request->user()->estSuperAdmin(), 403);

        return response()->json(['data' => self::etat($envoi)]);
    }

    public function update(ReglagesSmsRequest $request, EnvoiSms $envoi): JsonResponse
    {
        foreach ($request->validated() as $cle => $actif) {
            Reglage::definir("sms.auto.{$cle}", $actif ? '1' : '0');
        }
        JournalSecurite::noter('sms.reglages', $request->validated());

        return response()->json(['data' => self::etat($envoi), 'message' => 'SMS automatiques enregistrés.']);
    }

    /**
     * Un vrai SMS (un du solde) au numéro saisi, pour vérifier la configuration.
     */
    public function essai(Request $request, EnvoiSms $envoi): JsonResponse
    {
        abort_unless($request->user()->estSuperAdmin(), 403);
        $request->validate(['telephone' => ['required', 'string', 'max:30']], ['telephone.required' => 'Indiquez un numéro de mobile.']);
        $numero = Telephone::mobile($request->string('telephone')->toString())
            ?? throw ValidationException::withMessages(['telephone' => 'Numéro de mobile malgache attendu, par exemple 034 12 345 67.']);
        abort_unless(Sms::disponible(), 409, 'Les SMS ne sont pas encore configurés.');

        try {
            $envoi->envoyer($numero, TexteSms::preparer('Ceci est un essai. Les SMS de la plateforme fonctionnent.'));
        } catch (SmsImpossible $exception) {
            abort(503, $exception->getMessage());
        }

        return response()->json(['message' => Sms::simulation() ? 'Essai simulé : rien n\'est envoyé en local.' : "SMS envoyé au {$numero}."]);
    }

    /**
     * @return array{disponible: bool, simulation: bool, solde: ?int, automatiques: array<string, array{libelle: string, aide: string, actif: bool}>}
     */
    private static function etat(EnvoiSms $envoi): array
    {
        return [
            'disponible' => Sms::disponible(),
            'simulation' => Sms::simulation(),
            'solde' => Sms::configure() ? $envoi->solde() : null,
            'automatiques' => collect(Sms::AUTOMATIQUES)->map(fn (array $type, string $cle): array => [...$type, 'actif' => Reglage::valeur("sms.auto.{$cle}", '0') === '1'])->all(),
        ];
    }
}
