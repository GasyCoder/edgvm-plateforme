<?php

namespace App\Support;

use App\Enums\RoleIntervenant;
use App\Enums\StatutSeance;
use App\Models\MembreEquipe;
use App\Models\Passage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Avis de soutenance d'une thèse, à afficher et à distribuer : une page A4 par doctorant, tirée de la séance
 * (titre de la thèse, date, heure, lieu, équipe, spécialité, jury), avec un QR code de vérification.
 * Seulement ce qui s'annonce publiquement : jamais de matricule ni de coordonnées.
 */
class AvisSoutenance
{
    /** Avis réunis dans un même PDF, au plus */
    public const LOT_MAX = 50;

    public const RELATIONS = ['seance', 'doctorant.equipeAccueil', 'intervenants'];

    /**
     * Ce qui manque avant de pouvoir publier l'avis.
     *
     * @return array<int, string>
     */
    public static function manques(Passage $passage): array
    {
        return array_keys(array_filter([
            'Titre de la thèse' => self::titreThese($passage) === '',
            'Lieu' => blank($passage->seance->lieu),
            'Président du jury' => $passage->nomsIntervenants([RoleIntervenant::President]) === '',
        ]));
    }

    /** Tant que la soutenance n'est ni convoquée ni annoncée, l'avis est provisoire et n'est jamais signé. */
    public static function estProvisoire(Passage $passage): bool
    {
        return $passage->seance->statut === StatutSeance::Brouillon && $passage->seance->annoncee_le === null;
    }

    /**
     * Jury dans l'ordre officiel. Directeur, co-directeur et co-encadrant du dossier s'y ajoutent s'ils n'ont pas été
     * affectés à la séance ; personne n'est nommé deux fois.
     *
     * @return array<int, array{role: string, nom: string, qualite: string}>
     */
    public static function jury(Passage $passage): array
    {
        $membres = $passage->intervenants->filter(fn (MembreEquipe $membre) => RoleIntervenant::from($membre->pivot->role)->estJury());
        $lignes = $membres->toBase()->map(fn (MembreEquipe $membre): array => [
            'role' => RoleIntervenant::from($membre->pivot->role)->libelle(),
            'nom' => $membre->nom,
            'qualite' => collect([$membre->titre, $membre->etablissement])->filter()->implode(', '),
        ]);

        $dossier = [
            'directeur_these' => RoleIntervenant::Directeur,
            'co_directeur' => RoleIntervenant::CoDirecteur,
            'co_encadrant' => RoleIntervenant::CoEncadrant,
        ];
        foreach ($dossier as $champ => $role) {
            $nom = Str::squish((string) $passage->doctorant->{$champ});
            $connu = $membres->contains(fn (MembreEquipe $membre) => $membre->pivot->role === $role->value || str_contains(self::normaliser($nom), self::normaliser($membre->nom)));

            if ($nom !== '' && ! $connu) {
                $lignes->push(['role' => $role->libelle(), 'nom' => $nom, 'qualite' => '']);
            }
        }

        return $lignes->values()->all();
    }

    public static function adresseVerification(Passage $passage): string
    {
        return rtrim((string) config('app.url'), '/').'/verifier/soutenance/'.$passage->seance->codeVerification().'/'.$passage->id.'?v='.self::empreinte($passage);
    }

    /**
     * Ce que dit la page de vérification d'un avis imprimé avec cette empreinte.
     *
     * @return array{titre: string, classe: string, explication: ?string}
     */
    public static function etat(Passage $passage, mixed $empreinte): array
    {
        return match (true) {
            $passage->seance->statut === StatutSeance::Annulee => ['titre' => 'Soutenance annulée', 'classe' => 'annule', 'explication' => 'Cette soutenance n\'aura pas lieu à la date annoncée.'],
            ! is_string($empreinte) || ! hash_equals(self::empreinte($passage), $empreinte) => ['titre' => 'Avis modifié', 'classe' => 'attention', 'explication' => 'L\'avis présenté ne correspond plus à la soutenance prévue. Voici les informations actuelles.'],
            self::estProvisoire($passage) => ['titre' => 'Avis provisoire', 'classe' => 'attention', 'explication' => 'Le document vient bien de l\'École, mais la soutenance n\'est pas encore confirmée.'],
            default => ['titre' => 'Avis authentique et à jour', 'classe' => 'valide', 'explication' => null],
        };
    }

    /** « 14h30 » */
    public static function heure(Passage $passage): string
    {
        return $passage->debut->format('H\hi');
    }

    public static function titreThese(Passage $passage): string
    {
        return Str::squish((string) ($passage->sujet ?: $passage->doctorant->sujet_these));
    }

    /**
     * @param  Collection<int, Passage>  $passages
     */
    public static function html(Collection $passages, bool $signature): string
    {
        $passages->each(fn (Passage $passage) => $passage->loadMissing(self::RELATIONS));

        return view('seances.avis-soutenance', [
            'pages' => $passages->values()->map(fn (Passage $passage): array => self::page($passage, $signature))->all(),
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
            'ville' => ReglagesActes::texte('ville'),
            'fait_le' => GabaritActe::dateLongue(now()),
            'fonction' => ReglagesActes::texte('signataire_fonction'),
            'directeur' => ReglagesActes::texte('signataire_nom'),
            'grade' => ReglagesActes::texte('signataire_titre'),
            'afficher_nom' => ReglagesActes::afficherNom(),
        ])->render();
    }

    /**
     * @param  Collection<int, Passage>  $passages
     */
    public static function pdf(Collection $passages, bool $signature): string
    {
        return Pdf::loadHTML(self::html($passages, $signature))
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica'])
            ->output();
    }

    /**
     * @param  Collection<int, Passage>  $passages
     */
    public static function nomFichier(Collection $passages): string
    {
        return $passages->count() === 1
            ? 'avis-soutenance-'.Str::slug($passages->first()->doctorant->nomComplet()).'.pdf'
            : 'avis-de-soutenance-'.$passages->count().'.pdf';
    }

    /**
     * @return array<string, mixed>
     */
    private static function page(Passage $passage, bool $signature): array
    {
        $titre = self::titreThese($passage);
        $jury = self::jury($passage);
        $provisoire = self::estProvisoire($passage);
        $longueur = mb_strlen($titre);
        $taille = match (true) {
            $longueur > 320 => 10, $longueur > 200 => 11.5, $longueur > 110 => 13, default => 15
        };

        return [
            'civilite' => match ($passage->doctorant->genre) {
                'F' => 'Mme', 'M' => 'M.', default => ''
            },
            'nom' => $passage->doctorant->nomComplet(),
            'titre' => $titre,
            'taille_titre' => $taille,
            'date' => Courriel::date($passage->debut),
            'heure' => self::heure($passage),
            'lieu' => $passage->seance->lieu,
            'equipe' => $passage->doctorant->equipeAccueil?->nom,
            'specialite' => $passage->specialite,
            'jury' => $jury,
            'densite' => self::densite(count($jury), $longueur, $taille),
            'provisoire' => $provisoire,
            'signature' => $signature && ! $provisoire ? ReglagesActes::dataUri(ReglagesActes::image('signature'), 'signature') : null,
            'qr' => CodeQr::image(self::adresseVerification($passage)),
        ];
    }

    /**
     * Mise en page plus serrée quand le titre est long ou le jury nombreux, pour que la signature et le QR code
     * gardent leur place sur la même page (hauteurs mesurées, en centimètres).
     */
    private static function densite(int $membres, int $longueur, float $taille): string
    {
        $titre = ceil($longueur / (640 / $taille)) * $taille;

        return match (true) {
            1.22 * $membres + 0.049 * $titre <= 8 => '',
            0.98 * $membres + 0.046 * $titre <= 9.6 => 'compact',
            default => 'compact dense',
        };
    }

    /**
     * Empreinte de tout ce que l'avis annonce : elle change avec la soutenance.
     */
    private static function empreinte(Passage $passage): string
    {
        $contenu = [
            $passage->id, $passage->doctorant->nomComplet(), self::titreThese($passage), (string) $passage->specialite,
            $passage->debut->format('Y-m-d H:i'), (string) $passage->seance->lieu, self::jury($passage),
        ];

        return substr(hash_hmac('sha256', (string) json_encode($contenu), (string) config('app.key')), 0, 12);
    }

    private static function normaliser(string $texte): string
    {
        return Str::squish(mb_strtolower(Str::ascii($texte)));
    }
}
