<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Document de l'École (charte de thèse, fiche d'inscription, formulaire du comité de suivi...) déposé par la scolarité.
 */
#[Table('documents_ecole')]
#[Fillable(['titre', 'description', 'chemin', 'nom_original', 'type_mime', 'taille', 'joindre_admission', 'visible_doctorants', 'ordre', 'ajoute_par'])]
class DocumentEcole extends Model
{
    public const DISQUE = 'local';

    /** PDF, documents Word et images, 10 Mo au plus */
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];

    public const TAILLE_MAX_KO = 10240;

    protected static function booted(): void
    {
        static::deleted(fn (DocumentEcole $document) => Storage::disk(self::DISQUE)->delete($document->chemin));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'taille' => 'integer',
            'joindre_admission' => 'boolean',
            'visible_doctorants' => 'boolean',
            'ordre' => 'integer',
        ];
    }

    /**
     * @param  Builder<DocumentEcole>  $requete
     */
    public function scopeDansLOrdre(Builder $requete): void
    {
        $requete->orderBy('ordre')->orderBy('titre');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ajoute_par');
    }

    /** Les PDF et images s'ouvrent dans le navigateur ; les autres se téléchargent. */
    public function peutSAfficher(): bool
    {
        return $this->type_mime === 'application/pdf' || str_starts_with($this->type_mime, 'image/');
    }
}
