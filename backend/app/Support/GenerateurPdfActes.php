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

    /** Caractères par ligne d'une fiche au modèle de l'École (Times 12,5 sur toute la largeur) */
    private const CARACTERES_PAR_LIGNE_MODELE = 82;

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
            $modeleEcole = $fiche && MiseEnFormeFiche::suitLeModele($acte->contenu);
            /* Une lettre (« LETTRE D'ADMISSION... ») suit la lettre de l'École : destinataire et objet en tête, pas de titre imprimé */
            $lettre = str_starts_with(mb_strtoupper(trim((string) $acte->titre)), 'LETTRE');
            $signataire = $acte->signataire;
            $image = function (?string $chemin, string $cle) use (&$images): ?string {
                return $images[$cle.'|'.$chemin] ??= ReglagesActes::dataUri($chemin, $cle);
            };

            return [
                'acte' => $acte,
                'logo_gauche' => $image($signataire['logo_gauche'] ?? null, 'logo_gauche'),
                'logo_droite' => $image($signataire['logo_droite'] ?? null, 'logo_droite'),
                'signature' => ($signataire['signature'] ?? null) ? $image($signataire['signature'], 'signature') : null,
                'qr' => $apercu || (! $acte->exists && $acte->adresseVerification === null) ? null : CodeQr::image($acte->urlVerification()),
                /* Acte jamais enregistré (lettre d'admission exportée avant l'admission) : pas de numéro, QR code de LettresAdmission */
                'a_signer' => ! $apercu && ! $acte->exists,
                'date' => GabaritActe::dateLongue($acte->delivre_le),
                'compact' => self::estLong($acte->contenu),
                /* Une fiche (« FICHE D'EVALUATION... ») suit le modèle de l'École (paragraphes et puces), ou, écrite avant, se lit en tableau ;
                   une lettre ou une attestation reste en paragraphes. */
                'fiche' => $fiche,
                'lettre' => $lettre,
                'modele_ecole' => $modeleEcole,
                'densite' => $fiche ? self::densite($acte->contenu, $modeleEcole) : null,
                'contenu' => $fiche && ! $modeleEcole ? MiseEnFormeFiche::tableau($acte->contenu) : $acte->contenu,
                /* Titre coupé comme sur le modèle de l'École : « ...DU RAPPORT DE / L'ÉTAT D'AVANCEMENT » */
                'titre' => str_replace("L'ÉTAT D'AVANCEMENT", "L'ÉTAT\u{00A0}D'AVANCEMENT", mb_strtoupper((string) $acte->titre)),
            ];
        });

        return view('actes.document', ['pages' => $pages, 'apercu' => $apercu])->render();
    }

    /**
     * Une fiche chargée (long titre de thèse, remarques) resserre ses lignes et sa signature pour tenir sur une page :
     * « dense », puis « tres-dense », d'après le nombre de lignes estimé ; null si elle a la place.
     */
    private static function densite(string $contenu, bool $modeleEcole = false): ?string
    {
        $lignes = 0;
        foreach (preg_split('#</p>|</li>|<br\s*/?>#i', $contenu) ?: [] as $bloc) {
            $texte = html_entity_decode(trim(strip_tags($bloc)), ENT_QUOTES);
            if ($modeleEcole) {
                /* Modèle de l'École : la ligne entière, sur toute la largeur */
                $lignes += $texte === '' ? 0 : (int) ceil(mb_strlen($texte) / self::CARACTERES_PAR_LIGNE_MODELE);

                continue;
            }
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
