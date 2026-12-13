<?php

namespace App\Models;

use App\Enums\StatutEnvoi;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une personne à qui un message de l'École est envoyé, et le résultat par e-mail (« statut ») et par SMS (« statut_sms ») ; vide : pas d'envoi par ce canal.
 */
#[Table('diffusion_destinataires')]
#[Fillable(['diffusion_id', 'user_id', 'type', 'nom', 'email', 'telephone', 'statut', 'erreur', 'envoye_le', 'statut_sms', 'erreur_sms', 'sms_envoye_le'])]
class DestinataireDiffusion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['statut' => StatutEnvoi::class, 'envoye_le' => 'datetime', 'statut_sms' => StatutEnvoi::class, 'sms_envoye_le' => 'datetime'];
    }

    /**
     * @return BelongsTo<Diffusion, $this>
     */
    public function diffusion(): BelongsTo
    {
        return $this->belongsTo(Diffusion::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
