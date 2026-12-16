<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Fiche de présence vierge à faire signer (journée, réunion, formation...) : lignes numérotées à remplir à la main,
 * en-tête de l'École et QR code sur chaque feuille. Aucun nom n'est imprimé et rien n'est enregistré.
 */
class FichePresence
{
    public const TITRE_MAX = 140;

    public const LIEU_MAX = 80;

    public const COLONNE_MAX = 30;

    public const LIGNES_MAX = 300;

    /** Le matin et l'après-midi ont chacun leur fiche, jamais la même feuille (demandé par l'utilisateur) */
    public const MOMENTS = ['matin' => 'Matin', 'apres_midi' => 'Après-midi'];

    /** Petites lettres des ordinaux, que la police du PDF ne sait pas écrire */
    private const EXPOSANTS = ['ᵉ' => 'e', 'ʳ' => 'r', 'ᵈ' => 'd', 'ⁿ' => 'n', 'ᵐ' => 'm', 'ˢ' => 's'];

    /** Lignes par feuille, assez hautes pour écrire à la main (recopié dans pages/fiches-presence.vue) */
    public const PAR_FEUILLE = ['paysage' => 15, 'portrait' => 24];

    /**
     * @param  ?string  $colonne  colonne facultative entre « E-mail » et « Émargement »
     * @param  ?string  $moment  clé de MOMENTS, null pour toute la journée
     */
    public function __construct(
        private readonly string $titre,
        private readonly int $lignes,
        private readonly string $orientation = 'paysage',
        private readonly ?Carbon $date = null,
        private readonly ?string $lieu = null,
        private readonly ?string $colonne = null,
        private readonly ?string $moment = null,
    ) {}

    public function nomFichier(): string
    {
        return (Str::limit(Str::slug(strtr($this->titre, self::EXPOSANTS)), 80, '') ?: 'fiche-de-presence').($this->moment ? '-'.Str::slug(self::MOMENTS[$this->moment]) : '').'.pdf';
    }

    /**
     * Adresse du QR code : jour d'impression, nombre de lignes, titre, date, lieu et moment, signés.
     */
    public function adresseVerification(): string
    {
        $contenu = now()->format('Ymd').'-'.$this->lignes;
        $precisions = ['t' => $this->titre, 'd' => (string) $this->date?->toDateString(), 'l' => (string) $this->lieu, 'm' => (string) $this->moment];

        return rtrim((string) config('app.url'), '/').'/verifier/presence/'.$contenu.'-'.self::signature($contenu, ...array_values($precisions))
            .'?'.http_build_query(array_filter($precisions, fn (string $valeur): bool => $valeur !== ''));
    }

    /**
     * Ce que dit le QR code d'une fiche, ou null si elle n'a pas été produite par la plateforme.
     *
     * @return ?array{titre: string, date: ?Carbon, lieu: string, moment: ?string, etablie_le: Carbon, lignes: int}
     */
    public static function verifier(string $code, mixed $titre, mixed $date, mixed $lieu, mixed $moment = null): ?array
    {
        [$date, $lieu, $moment] = [$date ?? '', $lieu ?? '', $moment ?? ''];

        if (! is_string($titre) || ! is_string($date) || ! is_string($lieu) || ! is_string($moment)
            || ! preg_match('/^((\d{8})-(\d{1,3}))-([0-9a-f]{16})$/D', $code, $morceaux)
            || ! hash_equals(self::signature($morceaux[1], $titre, $date, $lieu, $moment), $morceaux[4])) {
            return null;
        }

        return [
            'titre' => $titre,
            'date' => $date === '' ? null : Carbon::createFromFormat('!Y-m-d', $date),
            'lieu' => $lieu,
            'moment' => self::MOMENTS[$moment] ?? null,
            'etablie_le' => Carbon::createFromFormat('!Ymd', $morceaux[2]),
            'lignes' => (int) $morceaux[3],
        ];
    }

    public function html(): string
    {
        return view('presence.fiche', [
            'titre' => self::imprimer($this->titre),
            /* Sans date choisie, la feuille garde la place de l'écrire à la main */
            'date' => $this->date ? Str::ucfirst($this->date->locale('fr')->translatedFormat('l j F Y')) : null,
            'lieu' => $this->lieu === null ? null : self::imprimer($this->lieu),
            'feuilles' => array_chunk(range(1, $this->lignes), self::PAR_FEUILLE[$this->orientation]),
            'portrait' => $this->orientation === 'portrait',
            'colonne' => $this->colonne === null ? null : self::imprimer($this->colonne),
            'moment' => $this->moment ? self::MOMENTS[$this->moment] : null,
            'logo_gauche' => ReglagesActes::dataUri(ReglagesActes::image('logo_gauche'), 'logo_gauche'),
            'logo_droite' => ReglagesActes::dataUri(ReglagesActes::image('logo_droite'), 'logo_droite'),
            'qr' => CodeQr::image($this->adresseVerification()),
        ])->render();
    }

    public function pdf(): string
    {
        $portrait = $this->orientation === 'portrait';
        $pdf = Pdf::loadHTML($this->html())
            ->setPaper('a4', $portrait ? 'portrait' : 'landscape')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Helvetica']);
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        [$x, $y] = $portrait ? [505, 819] : [752, 572];
        $dompdf->getCanvas()->page_text($x, $y, 'Page {PAGE_NUM} sur {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('Helvetica'), 7.5, [0.35, 0.35, 0.35]);

        return $pdf->output();
    }

    /**
     * Texte saisi, prêt pour le PDF : « 2026-2027 » ne se coupe pas en fin de ligne, et les petites lettres (« 2ᵉ », « 1ʳᵉ »),
     * absentes de la police, deviennent de vrais exposants.
     */
    private static function imprimer(string $texte): HtmlString
    {
        $html = (string) preg_replace('/\d{4}-\d{4}/', '<span class="uni">$0</span>', e($texte));

        return new HtmlString((string) preg_replace_callback(
            '/['.implode('', array_keys(self::EXPOSANTS)).']+/u',
            fn (array $lettres): string => '<sup>'.strtr($lettres[0], self::EXPOSANTS).'</sup>',
            $html,
        ));
    }

    /**
     * Sans moment, la signature est celle des fiches déjà imprimées : leur QR code reste valable.
     */
    private static function signature(string $contenu, string $titre, string $date, string $lieu, string $moment): string
    {
        return substr(hash_hmac('sha256', (string) json_encode(['presence', $contenu, $titre, $date, $lieu, ...($moment === '' ? [] : [$moment])]), (string) config('app.key')), 0, 16);
    }
}
