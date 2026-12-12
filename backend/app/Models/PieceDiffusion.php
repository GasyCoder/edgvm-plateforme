<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Pièce jointe d'un e-mail de l'École.
 */
#[Table('diffusion_pieces')]
#[Fillable(['diffusion_id', 'chemin', 'nom_original', 'type_mime', 'taille'])]
class PieceDiffusion extends Model
{
    public const DISQUE = 'local';

    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png'];

    public const NOMBRE_MAX = 5;

    /** Pour toutes les pièces d'un e-mail : au delà, beaucoup de messageries refusent le message */
    public const TAILLE_TOTALE_KO = 10240;

    protected static function booted(): void
    {
        static::deleted(fn (PieceDiffusion $piece) => Storage::disk(self::DISQUE)->delete($piece->chemin));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['taille' => 'integer'];
    }

    /**
     * @return BelongsTo<Diffusion, $this>
     */
    public function diffusion(): BelongsTo
    {
        return $this->belongsTo(Diffusion::class);
    }

    /** Les PDF et images s'ouvrent dans le navigateur ; les autres se téléchargent. */
    public function peutSAfficher(): bool
    {
        return $this->type_mime === 'application/pdf' || str_starts_with($this->type_mime, 'image/');
    }
}
