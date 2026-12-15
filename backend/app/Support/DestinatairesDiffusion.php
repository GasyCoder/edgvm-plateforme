<?php

namespace App\Support;

use App\Enums\CanalDiffusion;
use App\Enums\CibleDiffusion;
use App\Enums\RoleUtilisateur;
use App\Enums\StatutDoctorant;
use App\Models\Diffusion;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Personnes à qui un e-mail de l'École s'adresse : doctorants actifs (compte actif) et membres d'équipe, avec ou sans compte ;
 * ou des personnes choisies une à une (doctorant, candidat, membre, adresse ou numéro saisi). L'équipe s'applique à tous, le niveau
 * aux doctorants seulement. Selon le canal, chacun reçoit l'e-mail, le SMS (mobile malgache) ou les deux ; une même
 * adresse ou un même numéro n'est servi qu'une fois.
 */
final readonly class DestinatairesDiffusion
{
    /** Personnes choisies une à une, au plus */
    public const CHOISIES_MAX = 200;

    /**
     * @param  array<int, string>  $choisies  « doctorant:12 », « membre:5 », « adresse:nom@exemple.mg », « numero:+261341234567 »
     */
    public function __construct(private CibleDiffusion $cible, private ?int $equipe = null, private ?string $niveau = null, private array $choisies = [], private CanalDiffusion $canal = CanalDiffusion::Email) {}

    public static function pour(Diffusion $diffusion): self
    {
        return new self($diffusion->cible, $diffusion->equipe_accueil_id, $diffusion->niveau, $diffusion->personnes ?? [], $diffusion->canal);
    }

    /**
     * Personnes qui recevront le message, avec l'adresse et le numéro à utiliser (null : pas d'envoi par ce canal).
     *
     * @return Collection<int, array{type: string, user_id: ?int, nom: string, email: ?string, telephone: ?string}>
     */
    public function liste(): Collection
    {
        $adresses = [];
        $numeros = [];

        return $this->personnes()->map(function (array $personne) use (&$adresses, &$numeros): array {
            $email = $this->canal->parEmail() && $personne['email'] !== '' && ! isset($adresses[$personne['email']]) ? $personne['email'] : null;
            $telephone = $this->canal->parSms() && $personne['telephone'] !== '' && ! isset($numeros[$personne['telephone']]) ? $personne['telephone'] : null;
            $adresses[(string) $email] = true;
            $numeros[(string) $telephone] = true;

            return ['type' => $personne['type'], 'user_id' => $personne['user_id'], 'nom' => $personne['nom'], 'email' => $email, 'telephone' => $telephone];
        })->filter(fn (array $personne): bool => $personne['email'] !== null || $personne['telephone'] !== null)->values();
    }

    /**
     * @return array{doctorants: int, membres: int, total: int, emails: int, sms: int, sans_adresse: array{doctorants: int, membres: int}, sans_numero: array{doctorants: int, membres: int}}
     */
    public function compteurs(): array
    {
        $personnes = $this->liste();
        $liste = $personnes->countBy('type');
        $sans = fn (string $champ): array => [
            'doctorants' => ($compte = $this->personnes()->where($champ, '')->countBy('type'))->get('doctorant', 0),
            'membres' => $compte->get('membre', 0),
        ];

        return [
            'doctorants' => $liste->get('doctorant', 0),
            'membres' => $liste->get('membre', 0),
            'total' => $liste->sum(),
            'emails' => $personnes->whereNotNull('email')->count(),
            'sms' => $personnes->whereNotNull('telephone')->count(),
            'sans_adresse' => $sans('email'),
            'sans_numero' => $sans('telephone'),
        ];
    }

    /**
     * @return Collection<int, array{type: string, user_id: ?int, nom: string, email: string, telephone: string}>
     */
    private function personnes(): Collection
    {
        if ($this->cible === CibleDiffusion::Personnes) {
            return self::choisies($this->choisies);
        }

        return collect()
            ->concat($this->cible === CibleDiffusion::Membres ? [] : $this->doctorants())
            ->concat($this->cible === CibleDiffusion::Doctorants ? [] : $this->membres());
    }

    /**
     * @return Collection<int, array{type: string, user_id: ?int, nom: string, email: string, telephone: string}>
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
            ->map(fn (Doctorant $doctorant): array => self::personne('doctorant', $doctorant->user_id, $doctorant->nomComplet(), $doctorant->user->email, $doctorant->user->telephone));
    }

    /**
     * Répertoire des membres d'équipe, puis les comptes de membres qui n'y figurent pas.
     *
     * @return Collection<int, array{type: string, user_id: ?int, nom: string, email: string, telephone: string}>
     */
    private function membres(): Collection
    {
        $fiches = MembreEquipe::query()->when($this->equipe, fn (Builder $q) => $q->where('equipe_accueil_id', $this->equipe))->orderBy('nom')->get();
        $comptes = User::query()->where('actif', true)->where('role', '!=', RoleUtilisateur::Doctorant->value)
            ->with('equipesAccueil')->orderBy('name')->get()
            ->keyBy(fn (User $compte): string => mb_strtolower($compte->email));
        $adresses = $fiches->map(fn (MembreEquipe $membre): string => mb_strtolower(trim((string) $membre->email)))->filter()->flip();

        return $fiches->toBase()
            ->map(fn (MembreEquipe $membre): array => self::personne('membre', $comptes->get(mb_strtolower(trim((string) $membre->email)))?->id, $membre->nomAvecTitre(), $membre->email, $membre->telephone))
            ->concat($comptes
                ->filter(fn (User $compte, string $adresse): bool => $compte->estMembreEad() && ! $adresses->has($adresse)
                    && ($this->equipe === null || $compte->equipesAccueil->contains('id', $this->equipe)))
                ->map(fn (User $compte): array => self::personne('membre', $compte->id, $compte->name, $compte->email, $compte->telephone))
                ->values());
    }

    /**
     * Personnes choisies, dans l'ordre, avec leurs coordonnées du jour ; une référence disparue est ignorée.
     *
     * @param  array<int, string>  $cles
     * @return Collection<int, array{cle: string, type: string, user_id: ?int, nom: string, email: string, telephone: string, detail: ?string}>
     */
    public static function choisies(array $cles): Collection
    {
        $ids = fn (string $prefixe): array => collect($cles)->filter(fn (string $cle) => str_starts_with($cle, "{$prefixe}:"))
            ->map(fn (string $cle) => (int) substr($cle, strlen($prefixe) + 1))->all();
        $doctorants = Doctorant::query()->with(['user', 'equipeAccueil'])->whereKey($ids('doctorant'))->get()->keyBy('id');
        $membres = MembreEquipe::query()->with('equipeAccueil')->whereKey($ids('membre'))->get()->keyBy('id');
        $adresses = collect($cles)->filter(fn (string $cle) => str_starts_with($cle, 'adresse:'))->map(fn (string $cle) => mb_strtolower(substr($cle, 8)));
        $comptes = User::query()->where('actif', true)
            ->whereIn('email', $membres->pluck('email')->filter()->map(fn (string $e) => mb_strtolower(trim($e)))->concat($adresses)->all())
            ->get()->keyBy(fn (User $compte): string => mb_strtolower($compte->email));

        return collect($cles)->map(function (string $cle) use ($doctorants, $membres, $comptes): ?array {
            [$type, $valeur] = explode(':', $cle, 2) + [1 => ''];

            if ($type === 'doctorant' && ($doctorant = $doctorants->get((int) $valeur))) {
                return self::doctorantChoisi($doctorant);
            }

            if ($type === 'membre' && ($membre = $membres->get((int) $valeur))) {
                $adresse = mb_strtolower(trim((string) $membre->email));

                return [...self::personne('membre', $comptes->get($adresse)?->id, $membre->nomAvecTitre(), $membre->email, $membre->telephone), 'cle' => $cle, 'detail' => $membre->equipeAccueil?->sigle];
            }

            if ($type === 'adresse') {
                $adresse = mb_strtolower(trim($valeur));

                return [...self::personne('adresse', $comptes->get($adresse)?->id, $comptes->get($adresse)?->name ?? $adresse, $adresse), 'cle' => 'adresse:'.$adresse, 'detail' => null];
            }

            if ($type === 'numero' && ($numero = Telephone::mobile($valeur)) !== null) {
                return [...self::personne('numero', null, $numero, null, $numero), 'cle' => 'numero:'.$numero, 'detail' => null];
            }

            return null;
        })->filter()->values();
    }

    /**
     * Liste collée (depuis Excel, un e-mail, un carnet d'adresses) : chaque adresse valable, et chaque mobile malgache si
     * un SMS part, devient une personne choisie. Une adresse connue redevient le doctorant ou le membre d'équipe, avec son
     * nom ; les autres restent des adresses saisies. Les doublons sont retirés et les adresses fausses renvoyées à part.
     *
     * @return array{personnes: Collection<int, array<string, mixed>>, refusees: array<int, string>, doublons: int}
     */
    public static function coller(string $texte, bool $emails, bool $numeros): array
    {
        $adresses = [];
        $refusees = [];
        $doublons = 0;

        foreach ($emails ? preg_split('/[\s,;<>"\'()\[\]]+/u', $texte) ?: [] : [] as $morceau) {
            if (! str_contains($morceau, '@')) {
                continue;
            }
            $adresse = mb_strtolower(trim(preg_replace('/^mailto:/i', '', $morceau), '.:'));
            $valable = filter_var($adresse, FILTER_VALIDATE_EMAIL) !== false && str_contains(substr($adresse, strpos($adresse, '@')), '.');

            if (! $valable) {
                $refusees[] = $morceau;
            } elseif (in_array($adresse, $adresses, true)) {
                $doublons++;
            } else {
                $adresses[] = $adresse;
            }
        }

        $mobiles = [];
        preg_match_all('/(?:(?:\+|00)261|0)[\s.-]?3\d(?:[\s.-]?\d){7}/', $numeros ? $texte : '', $trouves);
        foreach ($trouves[0] as $numero) {
            $mobile = Telephone::mobile(preg_replace('/[\s.-]/', '', $numero));
            if ($mobile !== null) {
                in_array($mobile, $mobiles, true) ? $doublons++ : $mobiles[] = $mobile;
            }
        }

        $doctorantsParEmail = $adresses === [] ? collect() : Doctorant::query()->join('users', 'users.id', '=', 'doctorants.user_id')
            ->whereIn(DB::raw('lower(users.email)'), $adresses)->selectRaw('doctorants.id as id, lower(users.email) as adresse')->pluck('id', 'adresse');
        $membresParEmail = $adresses === [] ? collect() : MembreEquipe::query()->whereIn(DB::raw('lower(email)'), $adresses)->orderByDesc('id')->get()
            ->mapWithKeys(fn (MembreEquipe $membre): array => [mb_strtolower($membre->email) => $membre->id]);
        $doctorantsParNumero = $mobiles === [] ? collect() : Doctorant::query()->join('users', 'users.id', '=', 'doctorants.user_id')
            ->whereIn('users.telephone', $mobiles)->select(['doctorants.id as id', 'users.telephone as numero'])->pluck('id', 'numero');
        $membresParNumero = $mobiles === [] ? collect() : MembreEquipe::query()->whereIn('telephone', $mobiles)->pluck('id', 'telephone');

        $cles = collect($adresses)->map(fn (string $adresse): string => match (true) {
            $doctorantsParEmail->has($adresse) => 'doctorant:'.$doctorantsParEmail->get($adresse),
            $membresParEmail->has($adresse) => 'membre:'.$membresParEmail->get($adresse),
            default => "adresse:{$adresse}",
        })->concat(collect($mobiles)->map(fn (string $mobile): string => match (true) {
            $doctorantsParNumero->has($mobile) => 'doctorant:'.$doctorantsParNumero->get($mobile),
            $membresParNumero->has($mobile) => 'membre:'.$membresParNumero->get($mobile),
            default => "numero:{$mobile}",
        }));
        $doublons += $cles->count() - $cles->unique()->count();

        return [
            'personnes' => self::choisies($cles->unique()->take(self::CHOISIES_MAX)->values()->all())->filter(self::joignable(...))->values(),
            'refusees' => array_values(array_unique($refusees)),
            'doublons' => $doublons,
        ];
    }

    /**
     * Doctorants (candidats compris) et membres d'équipe dont le nom, le matricule ou l'adresse contient le texte.
     *
     * @return Collection<int, array{cle: string, type: string, user_id: ?int, nom: string, email: string, telephone: string, detail: ?string}>
     */
    public static function rechercher(string $texte, int $limite = 8): Collection
    {
        $texte = trim($texte);

        $doctorants = Doctorant::query()->with(['user', 'equipeAccueil'])->recherche($texte)
            ->orderBy('nom')->limit($limite)->get()
            ->map(fn (Doctorant $doctorant): array => self::doctorantChoisi($doctorant));

        $membres = MembreEquipe::query()->with('equipeAccueil')
            ->where(fn (Builder $q) => $q->where(fn (Builder $e) => $e->whereNotNull('email')->where('email', '!=', ''))->orWhereNotNull('telephone'))
            ->where(fn (Builder $q) => $q->where('nom', 'like', "%{$texte}%")->orWhere('email', 'like', "%{$texte}%"))
            ->orderBy('nom')->limit($limite)->get()
            ->map(fn (MembreEquipe $membre): array => [...self::personne('membre', null, $membre->nomAvecTitre(), $membre->email, $membre->telephone), 'cle' => "membre:{$membre->id}", 'detail' => $membre->equipeAccueil?->sigle]);

        return $doctorants->toBase()->concat($membres)->filter(self::joignable(...))->values();
    }

    /**
     * @return array{cle: string, type: string, user_id: ?int, nom: string, email: string, telephone: string, detail: ?string}
     */
    private static function doctorantChoisi(Doctorant $doctorant): array
    {
        $candidat = $doctorant->statut === StatutDoctorant::Candidat;
        $detail = collect([$candidat ? null : $doctorant->statut->libelle(), $doctorant->matricule, $doctorant->equipeAccueil?->sigle])->filter()->implode(', ');

        return [
            ...self::personne($candidat ? 'candidat' : 'doctorant', $doctorant->user?->actif ? $doctorant->user_id : null, $doctorant->nomComplet(), $doctorant->user?->email, $doctorant->user?->telephone),
            'cle' => "doctorant:{$doctorant->id}",
            'detail' => $detail ?: null,
        ];
    }

    /**
     * Joignable d'une façon ou d'une autre.
     *
     * @param  array{email: string, telephone: string}  $personne
     */
    public static function joignable(array $personne): bool
    {
        return $personne['email'] !== '' || $personne['telephone'] !== '';
    }

    /**
     * @return array{type: string, user_id: ?int, nom: string, email: string, telephone: string}
     */
    private static function personne(string $type, ?int $compte, string $nom, ?string $email, ?string $telephone = null): array
    {
        $email = mb_strtolower(trim((string) $email));

        return ['type' => $type, 'user_id' => $compte, 'nom' => mb_substr($nom, 0, 190), 'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '', 'telephone' => Telephone::mobile($telephone) ?? ''];
    }
}
