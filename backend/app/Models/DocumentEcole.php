<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Document de l'École (charte de thèse, fiche d'inscription, formulaire du comité de suivi...) déposé par la scolarité.
 */
#[Table('documents_ecole')]
#[Fillable(['titre', 'description', 'niveaux', 'chemin', 'nom_original', 'type_mime', 'taille', 'joindre_admission', 'visible_doctorants', 'ordre', 'ajoute_par'])]
class DocumentEcole extends Model
{
    public const DISQUE = 'local';

    /** PDF, documents Word et images, 10 Mo au plus */
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];

    public const TAILLE_MAX_KO = 10240;

    /** Pièces d'inscription par niveau : « D1 » pour les nouveaux doctorants, puis « D2 » et « D3 ». */
    public const NIVEAUX = ['D1', 'D2', 'D3'];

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
            'niveaux' => 'array',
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

    /** Document pour tous (aucun niveau coché), ou pour l'un des niveaux donnés. */
    public function concerne(array $niveaux): bool
    {
        return $this->niveaux === null || $this->niveaux === [] || array_intersect($this->niveaux, $niveaux) !== [];
    }

    /**
     * Niveaux dont un doctorant voit les pièces d'inscription : celui de son inscription connue et celui de la suivante
     * déjà annoncée (admis en D2, il voit les pièces de D2 avant de se réinscrire).
     *
     * @return list<string>
     */
    public static function niveauxDe(Doctorant $doctorant): array
    {
        return collect([$doctorant->inscriptionConnue(), $doctorant->loadMissing('derniereInscription')->derniereInscription])
            ->filter()->map(fn (Inscription $inscription): string => $inscription->niveau->value)
            ->unique()->sort()->values()->all();
    }

    /**
     * Documents visibles qu'un doctorant reçoit : ceux pour tous et les pièces de ses niveaux.
     *
     * @return Collection<int, DocumentEcole>
     */
    public static function pourDoctorant(Doctorant $doctorant): Collection
    {
        $niveaux = self::niveauxDe($doctorant);

        return self::query()->where('visible_doctorants', true)->dansLOrdre()->get()
            ->filter(fn (DocumentEcole $document): bool => $document->concerne($niveaux))->values();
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
