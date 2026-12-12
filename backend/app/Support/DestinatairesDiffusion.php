<?php

namespace App\Support;

use App\Enums\CibleDiffusion;
use App\Enums\RoleUtilisateur;
use App\Enums\StatutDoctorant;
use App\Models\Diffusion;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Personnes à qui un e-mail de l'École s'adresse : doctorants actifs (compte actif) et membres d'équipe, avec ou sans compte.
 * L'équipe s'applique à tous, le niveau aux doctorants seulement. Une même adresse ne reçoit l'e-mail qu'une fois.
 */
final readonly class DestinatairesDiffusion
{
    public function __construct(private CibleDiffusion $cible, private ?int $equipe = null, private ?string $niveau = null) {}

    public static function pour(Diffusion $diffusion): self
    {
        return new self($diffusion->cible, $diffusion->equipe_accueil_id, $diffusion->niveau);
    }

    /**
     * @return Collection<int, array{type: string, user_id: ?int, nom: string, email: string}>
     */
    public function liste(): Collection
    {
        return $this->personnes()->filter(fn (array $personne): bool => $personne['email'] !== '')->unique('email')->values();
    }

    /**
     * @return array{doctorants: int, membres: int, total: int, sans_adresse: array{doctorants: int, membres: int}}
     */
    public function compteurs(): array
    {
        $liste = $this->liste()->countBy('type');
        $sans = $this->personnes()->filter(fn (array $personne): bool => $personne['email'] === '')->countBy('type');

        return [
            'doctorants' => $liste->get('doctorant', 0),
            'membres' => $liste->get('membre', 0),
            'total' => $liste->sum(),
            'sans_adresse' => ['doctorants' => $sans->get('doctorant', 0), 'membres' => $sans->get('membre', 0)],
        ];
    }

    /**
     * @return Collection<int, array{type: string, user_id: ?int, nom: string, email: string}>
     */
    private function personnes(): Collection
    {
        return collect()
            ->concat($this->cible === CibleDiffusion::Membres ? [] : $this->doctorants())
            ->concat($this->cible === CibleDiffusion::Doctorants ? [] : $this->membres());
    }

    /**
     * @return Collection<int, array{type: string, user_id: ?int, nom: string, email: string}>
     */
    private function doctorants(): Collection
    {
        return Doctorant::query()
            ->where('statut', StatutDoctorant::Actif->value)
            ->whereHas('user', fn (Builder $compte) => $compte->where('actif', true))
            ->when($this->equipe, fn (Builder $q) => $q->where('equipe_accueil_id', $this->equipe))
            ->niveauCourant($this->niveau)
            ->with('user')
            ->orderBy('nom')->orderBy('prenoms')
            ->get()
            ->toBase()
            ->map(fn (Doctorant $doctorant): array => self::personne('doctorant', $doctorant->user_id, $doctorant->nomComplet(), $doctorant->user->email));
    }

    /**
     * Répertoire des membres d'équipe, puis les comptes de membres qui n'y figurent pas.
     *
     * @return Collection<int, array{type: string, user_id: ?int, nom: string, email: string}>
     */
    private function membres(): Collection
    {
        $fiches = MembreEquipe::query()->when($this->equipe, fn (Builder $q) => $q->where('equipe_accueil_id', $this->equipe))->orderBy('nom')->get();
        $comptes = User::query()->where('actif', true)->where('role', '!=', RoleUtilisateur::Doctorant->value)
            ->with('equipesAccueil')->orderBy('name')->get()
            ->keyBy(fn (User $compte): string => mb_strtolower($compte->email));
        $adresses = $fiches->map(fn (MembreEquipe $membre): string => mb_strtolower(trim((string) $membre->email)))->filter()->flip();

        return $fiches->toBase()
            ->map(fn (MembreEquipe $membre): array => self::personne('membre', $comptes->get(mb_strtolower(trim((string) $membre->email)))?->id, $membre->nomAvecTitre(), $membre->email))
            ->concat($comptes
                ->filter(fn (User $compte, string $adresse): bool => $compte->estMembreEad() && ! $adresses->has($adresse)
                    && ($this->equipe === null || $compte->equipesAccueil->contains('id', $this->equipe)))
                ->map(fn (User $compte): array => self::personne('membre', $compte->id, $compte->name, $compte->email))
                ->values());
    }

    /**
     * @return array{type: string, user_id: ?int, nom: string, email: string}
     */
    private static function personne(string $type, ?int $compte, string $nom, ?string $email): array
    {
        $email = mb_strtolower(trim((string) $email));

        return ['type' => $type, 'user_id' => $compte, 'nom' => mb_substr($nom, 0, 190), 'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : ''];
    }
}
