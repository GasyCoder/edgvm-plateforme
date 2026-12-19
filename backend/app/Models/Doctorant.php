<?php

namespace App\Models;

use App\Anomalies\ControleAnomalies;
use App\Enums\CorrectionsThese;
use App\Enums\DecisionCandidature;
use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Enums\StatutInscription;
use App\Enums\StatutSeance;
use App\Enums\TypeSeance;
use App\Support\NumeroMatricule;
use App\Support\Pays;
use Database\Factories\DoctorantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable([
    'user_id', 'matricule', 'reference_dossier', 'nom', 'prenoms', 'genre', 'date_naissance', 'lieu_naissance', 'nationalite', 'pays',
    'numero_piece', 'nom_mere', 'piece_delivree_le', 'piece_delivree_a', 'bac_annee', 'bac_serie', 'diplome', 'universite_diplome', 'adresse', 'equipe_accueil_id', 'sujet_these', 'directeur_these', 'co_directeur', 'co_encadrant', 'est_boursier', 'est_retardataire', 'taux_bourse', 'bourse_demandee_le', 'bourse_reference', 'statut', 'candidature_le', 'decision_candidature', 'admis_le', 'visible_annuaire', 'observation', 'livre_depose_le', 'lecture_le', 'lecture_corrections', 'lecture_observation', 'corrections_validees_le', 'livre_final_depose_le',
])]
class Doctorant extends Model
{
    /** @use HasFactory<DoctorantFactory> */
    use HasFactory, HasUuids;

    /**
     * Chaque enregistrement du dossier relance ses contrôles d'anomalies.
     */
    protected static function booted(): void
    {
        static::saving(function (Doctorant $doctorant): void {
            $doctorant->appliquerReglesCandidat();
            $doctorant->accorderPaysEtNationalite();
        });
        static::saved(fn (Doctorant $doctorant) => ControleAnomalies::apresEnregistrement($doctorant));
    }

    /**
     * Un candidat ne figure jamais sur le site ; admis, il devient visible comme tout doctorant.
     */
    private function appliquerReglesCandidat(): void
    {
        if ($this->estCandidat()) {
            $this->visible_annuaire = false;
        } elseif ($this->exists && $this->getRawOriginal('statut') === StatutDoctorant::Candidat->value) {
            $this->visible_annuaire = true;
        }
    }

    /**
     * Le pays choisi donne la nationalité, une nationalité reconnue donne le pays (import, fusion) ; les deux ensemble restent comme saisis.
     */
    private function accorderPaysEtNationalite(): void
    {
        if ($this->isDirty('pays') && ! $this->isDirty('nationalite')) {
            $nationalite = Pays::LISTE[$this->pays ?? ''] ?? '';
            $this->nationalite = $nationalite ?: (Pays::deNationalite($this->nationalite) ? null : $this->nationalite);
        } elseif ($this->isDirty('nationalite') && ! $this->isDirty('pays')) {
            $this->pays = Pays::deNationalite($this->nationalite) ?? $this->pays;
        }
    }

    /**
     * Étranger pour les droits d'inscription. Sans pays ni nationalité au dossier, le tarif des nationaux s'applique.
     */
    public function estEtranger(): bool
    {
        if ($this->pays !== null) {
            return $this->pays !== Pays::NATIONAL;
        }

        return filled($this->nationalite) && Pays::deNationalite($this->nationalite) !== Pays::NATIONAL;
    }

    /**
     * Origine au dossier : « nationaux », « etrangers » (même règle que `estEtranger()`) ou « inconnue ».
     *
     * @param  Builder<Doctorant>  $query
     */
    public function scopeOrigine(Builder $query, ?string $origine): void
    {
        $sansNationalite = fn (Builder $q) => $q->whereNull('nationalite')->orWhere('nationalite', '');

        match ($origine) {
            'nationaux' => $query->where('pays', Pays::NATIONAL),
            'etrangers' => $query->where(fn (Builder $q) => $q->where('pays', '!=', Pays::NATIONAL)->orWhere(fn (Builder $libre) => $libre->whereNull('pays')->whereNot($sansNationalite))),
            'inconnue' => $query->whereNull('pays')->where($sansNationalite),
            default => null,
        };
    }

    /**
     * Un sujet de thèse s'écrit toujours en majuscules, dans le dossier comme sur les documents.
     *
     * @return Attribute<?string, ?string>
     */
    protected function sujetThese(): Attribute
    {
        return Attribute::set(fn (?string $sujet): ?string => $sujet === null ? null : mb_strtoupper($sujet));
    }

    /**
     * Référence du dossier écrite comme la scolarité la note : « D 022 / 26 » devient « D022/26 ».
     *
     * @return Attribute<?string, ?string>
     */
    protected function referenceDossier(): Attribute
    {
        return Attribute::set(fn (?string $reference): ?string => self::normaliserReference($reference));
    }

    public static function normaliserReference(?string $reference): ?string
    {
        $reference = mb_strtoupper(preg_replace('/\s+/u', '', (string) $reference));

        return $reference === '' ? null : $reference;
    }

    /**
     * L'UUID sert d'identifiant public ; l'id reste la clé interne.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_naissance' => 'date',
            'piece_delivree_le' => 'date',
            'bac_annee' => 'integer',
            'taux_bourse' => 'integer',
            'bourse_demandee_le' => 'date',
            'statut' => StatutDoctorant::class,
            'candidature_le' => 'date',
            'decision_candidature' => DecisionCandidature::class,
            'admis_le' => 'datetime',
            'livre_depose_le' => 'date',
            'lecture_le' => 'date',
            'lecture_corrections' => CorrectionsThese::class,
            'corrections_validees_le' => 'date',
            'livre_final_depose_le' => 'date',
            'est_boursier' => 'boolean',
            'est_retardataire' => 'boolean',
            'visible_annuaire' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<EquipeAccueil, $this>
     */
    public function equipeAccueil(): BelongsTo
    {
        return $this->belongsTo(EquipeAccueil::class);
    }

    /**
     * @return HasMany<Inscription, $this>
     */
    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class);
    }

    /**
     * @return HasMany<FraisDoctorant, $this>
     */
    public function frais(): HasMany
    {
        return $this->hasMany(FraisDoctorant::class);
    }

    /**
     * @return HasMany<Paiement, $this>
     */
    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    /**
     * @return HasMany<DeclarationVersement, $this>
     */
    public function declarationsVersements(): HasMany
    {
        return $this->hasMany(DeclarationVersement::class);
    }

    /**
     * Doctorants ayant au moins un frais impayé dont l'échéance est passée.
     *
     * @param  Builder<Doctorant>  $query
     */
    public function scopeEnRetardDePaiement(Builder $query): void
    {
        $query->whereHas('frais', fn (Builder $frais) => $frais->enRetard());
    }

    /**
     * @return HasMany<PieceJointe, $this>
     */
    public function piecesJointes(): HasMany
    {
        return $this->hasMany(PieceJointe::class);
    }

    /**
     * Inscription de l'année universitaire en cours.
     *
     * @return HasOne<Inscription, $this>
     */
    public function inscriptionCourante(): HasOne
    {
        return $this->hasOne(Inscription::class)
            ->whereHas('anneeUniversitaire', fn (Builder $annee) => $annee->where('est_courante', true));
    }

    /**
     * Inscription la plus récente, quelle que soit l'année (annulées exceptées).
     *
     * @return HasOne<Inscription, $this>
     */
    public function derniereInscription(): HasOne
    {
        return $this->hasOne(Inscription::class)
            ->where('statut', '!=', StatutInscription::Annulee->value)
            ->whereNotIn('inscriptions.id', Inscription::idsEnAttenteDeResultat())
            ->orderByDesc(AnneeUniversitaire::query()->select('debut')->whereColumn('annees_universitaires.id', 'inscriptions.annee_universitaire_id'));
    }

    /**
     * Inscription de l'année en cours, sinon la dernière (réinscription pas encore faite) : pour le niveau seulement, jamais pour un acte ni un frais.
     * Celle créée par un résultat pas encore envoyé ne compte pas : le doctorant reste à son niveau d'avant jusqu'à l'envoi.
     */
    public function inscriptionConnue(): ?Inscription
    {
        $courante = $this->loadMissing('inscriptionCourante')->inscriptionCourante;

        return $courante !== null && ! $courante->estEnAttenteDeResultat() ? $courante : $this->loadMissing('derniereInscription')->derniereInscription;
    }

    /** « nouveau » s'il est inscrit cette année (résultat annoncé), sinon « ancien » : comme `scopeParcours`. */
    public function parcoursActuel(): string
    {
        $courante = $this->loadMissing('inscriptionCourante')->inscriptionCourante;

        return $courante !== null && $courante->statut !== StatutInscription::Annulee && ! $courante->estEnAttenteDeResultat() ? 'nouveau' : 'ancien';
    }

    /**
     * Évalué, résultat pas encore envoyé par l'École (ou corrigé depuis l'envoi) : « Résultats en cours », admis ou non,
     * sans rien dévoiler. Lu dans `evaluation_en_attente` quand la requête l'a chargé (`scopeAvecEvaluationEnAttente`).
     */
    public function evaluationEnAttente(): bool
    {
        if (array_key_exists('evaluation_en_attente', $this->attributes)) {
            return (bool) $this->attributes['evaluation_en_attente'];
        }

        return $this->procesVerbaux()->reorder()->where(fn (Builder $pv) => $pv->whereNull('resultat_notifie_le')->orWhere('resultat_a_renvoyer', true))->exists();
    }

    /**
     * @param  Builder<Doctorant>  $query
     */
    public function scopeAvecEvaluationEnAttente(Builder $query): void
    {
        $query->withExists(['procesVerbaux as evaluation_en_attente' => fn (Builder $pv) => $pv->reorder()
            ->where(fn (Builder $q) => $q->whereNull('resultat_notifie_le')->orWhere('resultat_a_renvoyer', true))]);
    }

    /** Admis au niveau supérieur, résultat pas encore envoyé : l'inscription de l'année existe mais ne compte pas encore. */
    public function resultatEnCours(): bool
    {
        return (bool) $this->loadMissing('inscriptionCourante')->inscriptionCourante?->estEnAttenteDeResultat();
    }

    public function niveauConnu(): string
    {
        return (string) $this->inscriptionConnue()?->niveauAffiche();
    }

    /** Son niveau tel que le lit `niveauCourant` : « D1 », « D2 », « D3 », « derogation », ou null sans inscription. */
    public function niveauFiltre(): ?string
    {
        $inscription = $this->inscriptionConnue();

        return $inscription?->est_derogation ? 'derogation' : $inscription?->niveau->value;
    }

    /** Code du QR imprimé sur sa carte de doctorat, créé à la première carte et gardé ensuite (l'UUID, lui, est public). */
    public function codeCarte(): string
    {
        if ($this->code_carte === null) {
            static::withoutTimestamps(fn () => static::query()->whereKey($this->id)->whereNull('code_carte')->update(['code_carte' => Str::random(24)]));
            $this->setAttribute('code_carte', static::query()->whereKey($this->id)->value('code_carte'))->syncOriginalAttribute('code_carte');
        }

        return $this->code_carte;
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * Rang de chaque dérogation (1 pour la première année au delà de D3), indexé par id d'inscription.
     *
     * @return array<int, int>
     */
    public function rangsDerogation(): array
    {
        $rang = 0;

        return $this->inscriptions
            ->sortBy(fn (Inscription $inscription) => $inscription->anneeUniversitaire?->debut)
            ->filter(fn (Inscription $inscription) => $inscription->est_derogation && $inscription->statut !== StatutInscription::Annulee)
            ->mapWithKeys(function (Inscription $inscription) use (&$rang): array {
                return [$inscription->id => ++$rang];
            })
            ->all();
    }

    /**
     * Passages du doctorant aux soutenances de thèse (séances non annulées).
     *
     * @return HasMany<Passage, $this>
     */
    /**
     * Membres de la commission de lecture, informés ou non du dépôt du livre.
     *
     * @return BelongsToMany<MembreEquipe, $this>
     */
    public function commissionLecture(): BelongsToMany
    {
        return $this->belongsToMany(MembreEquipe::class, 'commission_lecture')->withPivot('informe_le')->withTimestamps()->orderBy('nom');
    }

    /**
     * Personnalités extérieures du comité de suivi de thèse (deux au plus), dans l'ordre du formulaire.
     *
     * @return BelongsToMany<MembreEquipe, $this>
     */
    public function comiteSuivi(): BelongsToMany
    {
        return $this->belongsToMany(MembreEquipe::class, 'comite_suivi')->withPivot('ordre')->withTimestamps()->orderByPivot('ordre');
    }

    /**
     * Année de la première rentrée (2022 pour 2022-2023) : la plus ancienne inscription connue, ou l'année
     * du numéro de carte si elle est plus ancienne (« 025-18 » : 2017-2018), les années antérieures
     * n'ayant pas toutes été saisies. Null si rien ne permet de la connaître.
     */
    public function premiereRentree(): ?int
    {
        $plusAncienne = $this->inscriptions
            ->map(fn (Inscription $inscription) => $inscription->anneeUniversitaire?->debut?->year)
            ->filter()
            ->min();
        $carte = preg_match('/^\d+-(\d{2})$/', (string) $this->matricule, $morceaux) ? 2000 + (int) $morceaux[1] - 1 : null;

        return match (true) {
            $plusAncienne === null => $carte,
            $carte === null => $plusAncienne,
            default => min($plusAncienne, $carte),
        };
    }

    /**
     * Le parcours de la thèse (livre, commission de lecture, corrections, livre final) s'ouvre en D3 :
     * une inscription D3 non annulée, ou une étape déjà enregistrée (dossier antérieur).
     */
    public function parcoursTheseOuvert(): bool
    {
        $etapeEnregistree = $this->livre_depose_le !== null || $this->lecture_le !== null
            || $this->corrections_validees_le !== null || $this->livre_final_depose_le !== null;

        return $etapeEnregistree
            || $this->commissionLecture()->exists()
            || $this->inscriptions()->where('niveau', NiveauDoctorat::D3)->where('statut', '!=', StatutInscription::Annulee)->exists();
    }

    /**
     * PV d'évaluation (séminaires, états d'avancement), du plus récent au plus ancien.
     *
     * @return HasMany<ProcesVerbal, $this>
     */
    public function procesVerbaux(): HasMany
    {
        return $this->hasMany(ProcesVerbal::class)->latest('evalue_le')->latest('id');
    }

    /**
     * Anomalies dont ce dossier est le sujet principal.
     *
     * @return HasMany<Anomalie, $this>
     */
    public function anomalies(): HasMany
    {
        return $this->hasMany(Anomalie::class);
    }

    public function passagesSoutenance(): HasMany
    {
        return $this->hasMany(Passage::class)
            ->whereHas('seance', fn (Builder $seance) => $seance->where('type', TypeSeance::Soutenance->value)->where('statut', '!=', StatutSeance::Annulee->value));
    }

    /**
     * Sa soutenance : celle où le jury a rendu sa mention, sinon la plus récente programmée.
     */
    public function soutenance(): ?Passage
    {
        return $this->passagesSoutenance()->with(['seance', 'intervenants'])
            ->orderByRaw('CASE WHEN mention IS NULL THEN 1 ELSE 0 END')
            ->latest('debut')
            ->first();
    }

    /**
     * Corrections de la commission de lecture terminées : aucune demandée, ou demandées et validées.
     */
    public function correctionsTerminees(): bool
    {
        return $this->lecture_le !== null
            && ($this->lecture_corrections === CorrectionsThese::Aucune || $this->corrections_validees_le !== null);
    }

    /**
     * Doctorants en dérogation cette année (inscription non annulée) qui n'ont pas encore déposé leur livre de thèse.
     *
     * @param  Builder<Doctorant>  $query
     */
    public function scopeDerogationSansLivre(Builder $query): void
    {
        $query->where('statut', StatutDoctorant::Actif->value)
            ->whereNull('livre_depose_le')
            ->niveauCourant('derogation');
    }

    public function nomComplet(): string
    {
        return trim(mb_strtoupper($this->nom).' '.($this->prenoms ?? ''));
    }

    /**
     * Doctorants qu'un utilisateur a le droit de voir.
     *
     * @param  Builder<Doctorant>  $query
     */
    public function scopeVisiblesPour(Builder $query, User $user): void
    {
        if ($user->estSuperAdmin()) {
            return;
        }

        if ($user->estMembreEad()) {
            $query->whereIn('equipe_accueil_id', $user->idsEquipesSuivies());

            return;
        }

        $query->where('user_id', $user->id);
    }

    /**
     * Doctorants à un niveau donné (« D1 », « D2 », « D3 » ou « derogation ») : celui de l'année en cours, sinon, pour un
     * doctorant actif pas encore réinscrit, celui de sa dernière inscription.
     *
     * @param  Builder<Doctorant>  $query
     */
    public function scopeNiveauCourant(Builder $query, ?string $niveau): void
    {
        if (blank($niveau)) {
            return;
        }

        $auNiveau = function (Builder $inscription) use ($niveau): void {
            $inscription->where('inscriptions.statut', '!=', StatutInscription::Annulee->value)->annoncees();
            $niveau === 'derogation'
                ? $inscription->where('est_derogation', true)
                : $inscription->where('est_derogation', false)->where('niveau', $niveau);
        };
        $laDerniere = Inscription::query()->from('inscriptions as recente')->select('recente.id')
            ->join('annees_universitaires', 'annees_universitaires.id', '=', 'recente.annee_universitaire_id')
            ->whereColumn('recente.doctorant_id', 'inscriptions.doctorant_id')
            ->where('recente.statut', '!=', StatutInscription::Annulee->value)
            ->whereNotIn('recente.id', Inscription::idsEnAttenteDeResultat())
            ->orderByDesc('annees_universitaires.debut')
            ->limit(1);

        $query->where(fn (Builder $q) => $q
            ->whereHas('inscriptionCourante', $auNiveau)
            ->orWhere(fn (Builder $attente) => $attente
                ->where('doctorants.statut', StatutDoctorant::Actif->value)
                ->whereDoesntHave('inscriptionCourante', fn (Builder $courante) => $courante->annoncees())
                ->whereHas('inscriptions', fn (Builder $inscription) => $inscription->tap($auNiveau)->where('inscriptions.id', $laDerniere))));
    }

    /**
     * « nouveau » : inscrit cette année (résultat annoncé) ; « ancien » : encore à son niveau de l'an dernier, pas réinscrit
     * ou résultat d'évaluation pas encore envoyé (il bascule dans « nouveau » au niveau supérieur dès l'envoi). Les anciens se partagent en
     * « en_cours » (évalué, résultat pas envoyé), « non_evalue » (pas encore évalué cette année) et « a_reinscrire » (résultat envoyé,
     * sans inscription cette année : ajourné, non admis).
     *
     * @param  Builder<Doctorant>  $query
     */
    public function scopeParcours(Builder $query, ?string $parcours): void
    {
        $inscrit = fn (Builder $courante) => $courante->where('inscriptions.statut', '!=', StatutInscription::Annulee->value)->annoncees();
        $enAttente = fn (Builder $pv) => $pv->where(fn (Builder $q) => $q->whereNull('resultat_notifie_le')->orWhere('resultat_a_renvoyer', true));

        match ($parcours) {
            'nouveau' => $query->whereHas('inscriptionCourante', $inscrit),
            'ancien' => $query->whereDoesntHave('inscriptionCourante', $inscrit),
            /* Les anciens, selon leur évaluation de l'année : trois groupes qui ne se recouvrent pas */
            'en_cours' => $query->parcours('ancien')->whereHas('procesVerbaux', $enAttente),
            'non_evalue' => $query->parcours('ancien')->whereDoesntHave('procesVerbaux', $enAttente)->whereDoesntHave('procesVerbaux', self::evalueCetteAnnee(...)),
            'a_reinscrire' => $query->parcours('ancien')->whereDoesntHave('procesVerbaux', $enAttente)->whereHas('procesVerbaux', self::evalueCetteAnnee(...)),
            default => null,
        };
    }

    /**
     * PV de l'année universitaire en cours : une évaluation d'une année passée ne compte plus.
     *
     * @param  Builder<ProcesVerbal>  $pv
     */
    private static function evalueCetteAnnee(Builder $pv): void
    {
        $debut = AnneeUniversitaire::courante()?->debut;
        $pv->when($debut, fn (Builder $q) => $q->whereDate('evalue_le', '>=', $debut));
    }

    /**
     * Charge `evalue_cette_annee`, pour distinguer « pas encore évalué » de « à réinscrire » dans la liste.
     *
     * @param  Builder<Doctorant>  $query
     */
    public function scopeAvecEvaluationDeLAnnee(Builder $query): void
    {
        $query->withExists(['procesVerbaux as evalue_cette_annee' => fn (Builder $pv) => self::evalueCetteAnnee($pv->reorder())]);
    }

    /**
     * Doctorants actifs au même niveau que lui ; personne s'il n'a pas d'inscription.
     *
     * @param  Builder<Doctorant>  $query
     */
    public function scopeDuNiveauDe(Builder $query, Doctorant $doctorant): void
    {
        $niveau = $doctorant->niveauFiltre();
        $niveau === null
            ? $query->whereRaw('1 = 0')
            : $query->where('statut', StatutDoctorant::Actif->value)->niveauCourant($niveau);
    }

    /**
     * @param  Builder<Doctorant>  $query
     */
    public function scopeRecherche(Builder $query, ?string $terme): void
    {
        if (blank($terme)) {
            return;
        }

        $query->where(function (Builder $sous) use ($terme): void {
            $sous->where('nom', 'like', "%{$terme}%")
                ->orWhere('prenoms', 'like', "%{$terme}%")
                ->orWhere('matricule', 'like', "%{$terme}%")
                ->orWhere('reference_dossier', 'like', '%'.Doctorant::normaliserReference($terme).'%')
                ->orWhereHas('user', fn (Builder $compte) => $compte->where('email', 'like', "%{$terme}%"));
        });
    }

    public function estCandidat(): bool
    {
        return $this->statut === StatutDoctorant::Candidat;
    }

    /**
     * @return HasMany<Passage, $this>
     */
    public function passages(): HasMany
    {
        return $this->hasMany(Passage::class);
    }

    /**
     * Matricule automatique suivant, selon le modèle réglé dans Paramètres > Matricule (EDGVM-2026-0001 par défaut).
     */
    public static function prochainMatricule(?int $annee = null): string
    {
        return NumeroMatricule::suivant(annee: $annee);
    }
}
