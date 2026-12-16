<?php

namespace App\Support;

use App\Models\Acte;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * PDF A4 d'un ou plusieurs actes (une page par acte), avec en-tête officiel, signature et QR code de vérification.
 */
class GenerateurPdfActes
{
    /** Largeur de la colonne des valeurs d'une fiche, en caractères */
    private const CARACTERES_PAR_LIGNE = 50;

    /**
     * @param  Collection<int, Acte>  $actes
     */
    public static function generer(Collection $actes, bool $apercu = false): string
    {
        return Pdf::loadHTML(self::html($actes, $apercu))
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'Times-Roman'])
            ->output();
    }

    /**
     * HTML des actes, tel que dompdf le met en page.
     *
     * @param  Collection<int, Acte>  $actes
     */
    public static function html(Collection $actes, bool $apercu = false): string
    {
        @set_time_limit(300);
        $images = [];

        $pages = $actes->map(function (Acte $acte) use (&$images, $apercu): array {
            $fiche = str_starts_with(mb_strtoupper(trim((string) $acte->titre)), 'FICHE');
            $signataire = $acte->signataire;
            $image = function (?string $chemin, string $cle) use (&$images): ?string {
                return $images[$cle.'|'.$chemin] ??= ReglagesActes::dataUri($chemin, $cle);
            };

            return [
                'acte' => $acte,
                'logo_gauche' => $image($signataire['logo_gauche'] ?? null, 'logo_gauche'),
                'logo_droite' => $image($signataire['logo_droite'] ?? null, 'logo_droite'),
                'signature' => ($signataire['signature'] ?? null) ? $image($signataire['signature'], 'signature') : null,
                'qr' => $apercu ? null : CodeQr::image($acte->urlVerification()),
                'date' => GabaritActe::dateLongue($acte->delivre_le),
                'compact' => self::estLong($acte->contenu),
                /* Une fiche (« FICHE D'EVALUATION... ») se lit en tableau ; une lettre ou une attestation reste en paragraphes. */
                'fiche' => $fiche,
                'densite' => $fiche ? self::densite($acte->contenu) : null,
                'contenu' => $fiche ? MiseEnFormeFiche::tableau($acte->contenu) : $acte->contenu,
            ];
        });

        return view('actes.document', ['pages' => $pages, 'apercu' => $apercu])->render();
    }

    /**
     * Une fiche chargée (long titre de thèse, remarques) resserre ses lignes et sa signature pour tenir sur une page :
     * « dense », puis « tres-dense », d'après le nombre de lignes estimé ; null si elle a la place.
     */
    private static function densite(string $contenu): ?string
    {
        $lignes = 0;
        foreach (preg_split('#</p>|<br\s*/?>#i', $contenu) ?: [] as $bloc) {
            $texte = html_entity_decode(trim(strip_tags($bloc)), ENT_QUOTES);
            /* Un champ vide est masqué (MiseEnFormeFiche) ; seule la valeur occupe la colonne de droite. */
            if ($texte === '' || str_ends_with($texte, ':')) {
                continue;
            }
            $lignes += (int) ceil(max(mb_strlen(Str::after($texte, ' : ')), 1) / self::CARACTERES_PAR_LIGNE);
        }

        return match (true) {
            $lignes > 22 => 'tres-dense',
            $lignes > 13 => 'dense',
            default => null,
        };
    }

    /**
     * Un texte long (fiche d'évaluation...) est resserré pour que la signature reste sur la même page.
     */
    private static function estLong(string $contenu): bool
    {
        $blocs = substr_count($contenu, '<p') + substr_count($contenu, '<li') + substr_count($contenu, '<br');

        return $blocs >= 11 || mb_strlen(strip_tags($contenu)) > 1700;
    }
}
