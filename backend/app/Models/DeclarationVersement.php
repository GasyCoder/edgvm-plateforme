<?php

namespace App\Models;

use App\Enums\ModePaiement;
use App\Enums\StatutDeclaration;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Versement déclaré par un doctorant, avec la photo ou le scan de son reçu. Il ne compte dans ses paiements
 * qu'une fois validé par la scolarité.
 *
 * @property array<int, array{id: int, libelle: string}> $frais Frais réglés, tels qu'ils étaient le jour de l'envoi
 */
#[Table('declarations_versements')]
#[Fillable([
    'doctorant_id', 'frais', 'autre_motif', 'montant', 'date_versement', 'mode', 'numero_recu', 'reference', 'nom_payeur', 'message',
    'justificatif_chemin', 'justificatif_nom', 'justificatif_type', 'justificatif_taille',
    'statut', 'motif_refus', 'paiement_id', 'traitee_le', 'traitee_par',
])]
class DeclarationVersement extends Model
{
    public const DISQUE = Paiement::DISQUE;

    /** Versements en cours de vérification pour un même doctorant, au plus */
    public const EN_ATTENTE_MAX = 10;

    /** Les espèces remises à la scolarité sont enregistrées par elle : elles ne se déclarent pas */
    public const MODES = [ModePaiement::Virement, ModePaiement::MobileMoney, ModePaiement::Cheque];

    protected static function booted(): void
    {
        static::deleted(fn (DeclarationVersement $declaration) => Storage::disk(self::DISQUE)->delete($declaration->justificatif_chemin));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'frais' => 'array',
            'montant' => 'integer',
            'date_versement' => 'date',
            'mode' => ModePaiement::class,
            'justificatif_taille' => 'integer',
            'statut' => StatutDeclaration::class,
            'traitee_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Doctorant, $this>
     */
    public function doctorant(): BelongsTo
    {
        return $this->belongsTo(Doctorant::class);
    }

    /**
     * @return BelongsTo<Paiement, $this>
     */
    public function paiement(): BelongsTo
    {
        return $this->belongsTo(Paiement::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function traiteePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traitee_par');
    }

    /**
     * @param  Builder<DeclarationVersement>  $query
     */
    public function scopeEnAttente(Builder $query): void
    {
        $query->where('statut', StatutDeclaration::EnAttente);
    }

    /**
     * Par doctorant (nom, matricule, e-mail), numéro de reçu, référence ou nom du payeur.
     *
     * @param  Builder<DeclarationVersement>  $query
     */
    public function scopeRecherche(Builder $query, ?string $terme): void
    {
        if (blank($terme)) {
            return;
        }

        $query->where(fn (Builder $sous) => $sous
            ->where('numero_recu', 'like', "%{$terme}%")
            ->orWhere('reference', 'like', "%{$terme}%")
            ->orWhere('nom_payeur', 'like', "%{$terme}%")
            ->orWhereHas('doctorant', fn (Builder $doctorant) => $doctorant->recherche($terme)));
    }

    /** Ce que le versement règle : « Droits d'inscription, Tee-shirt » */
    public function objet(): string
    {
        return collect($this->frais)->pluck('libelle')->push($this->autre_motif)->filter()->implode(', ');
    }

    /** Référence reprise dans le paiement : celle du versement, et le numéro du reçu de la banque */
    public function referencePaiement(): string
    {
        return $this->reference.($this->numero_recu ? ', reçu n° '.$this->numero_recu : '');
    }

    /**
     * Reçus ou références déjà utilisés ailleurs (autre déclaration en attente ou validée, paiement enregistré),
     * pour prévenir la scolarité avant qu'elle valide.
     *
     * @param  Collection<int, DeclarationVersement>  $declarations
     * @return array<int, string> déclaration => avertissement
     */
    public static function doublons(Collection $declarations): array
    {
        $recus = $declarations->pluck('numero_recu')->filter()->values();
        $numeros = $recus->merge($declarations->pluck('reference'))->unique()->values();

        $autres = self::query()->with('doctorant')->whereIn('statut', [StatutDeclaration::EnAttente, StatutDeclaration::Validee])
            ->where(fn (Builder $q) => $q->whereIn('numero_recu', $recus)->orWhereIn('reference', $declarations->pluck('reference')))->get();
        $paiements = Paiement::query()->with('doctorant')->valides()->whereIn('reference', $numeros)->get();

        return $declarations->mapWithKeys(function (DeclarationVersement $declaration) use ($autres, $paiements): array {
            $autre = $autres->first(fn (DeclarationVersement $a) => $a->isNot($declaration)
                && ($declaration->numero_recu !== null && $a->numero_recu === $declaration->numero_recu || $a->reference === $declaration->reference));
            $paiement = $paiements->first(fn (Paiement $p) => $p->id !== $declaration->paiement_id && in_array($p->reference, array_filter([$declaration->reference, $declaration->numero_recu]), true));

            return [$declaration->id => match (true) {
                $paiement !== null => 'Ce numéro figure déjà dans le paiement '.$paiement->numero_recu.' de '.$paiement->doctorant->nomComplet().'.',
                $autre !== null => 'Ce numéro figure déjà dans un autre versement déclaré par '.$autre->doctorant->nomComplet().'.',
                default => null,
            }];
        })->filter()->all();
    }
}
