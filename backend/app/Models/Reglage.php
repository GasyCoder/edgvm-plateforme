<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Réglage clé/valeur modifiable depuis l'interface.
 */
#[Table('reglages')]
#[Fillable(['cle', 'valeur'])]
class Reglage extends Model
{
    /** Tous les réglages, lus une fois par requête ou par tâche (voir AppServiceProvider) */
    public const MEMOIRE = 'reglages.valeurs';

    protected static function booted(): void
    {
        static::saved(fn () => app()->forgetInstance(self::MEMOIRE));
        static::deleted(fn () => app()->forgetInstance(self::MEMOIRE));
    }

    public static function valeur(string $cle, ?string $defaut = null): ?string
    {
        return app(self::MEMOIRE)[$cle] ?? $defaut;
    }

    public static function definir(string $cle, ?string $valeur): void
    {
        static::query()->updateOrCreate(['cle' => $cle], ['valeur' => $valeur]);
    }
}
