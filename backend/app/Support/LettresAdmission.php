<?php

namespace App\Support;

use App\Actions\AdmettreCandidat;
use App\Enums\DecisionCandidature;
use App\Models\Acte;
use App\Models\AnneeUniversitaire;
use App\Models\ModeleActe;
use App\Models\Passage;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lettres d'admission en première année des candidats admis par le jury (Évaluations > Candidats, « Exporter »), en PDF ou en Word modifiable.
 * Un candidat déjà admis retrouve la lettre qui lui a été délivrée (numérotée et signée en PDF) ; un candidat encore à admettre
 * reçoit le modèle « admission-doctorat » rempli, daté du jour, sans numéro ni signature : la lettre officielle est délivrée à l'admission.
 * Le Word n'a jamais de signature ni de QR code : il se modifie, puis se signe à la main.
 */
class LettresAdmission
{
    /** Taille du texte de la lettre, comme dans le PDF (lettre de l'École, resserrée sur une page) */
    private const TAILLE = 11.5;

    /**
     * Une lettre par candidat admis, dans l'ordre des présentations ; les autres présentations sont ignorées.
     *
     * @param  Collection<int, Passage>  $passages
     * @return Collection<int, Acte>
     */
    public static function actes(Collection $passages): Collection
    {
        $modele = ModeleActe::query()->where('code', AdmettreCandidat::MODELE_ADMISSION)->where('actif', true)->first();
        $annee = AnneeUniversitaire::courante();
        $ville = ReglagesActes::texte('ville');

        $admis = $passages
            ->filter(fn (Passage $passage): bool => $passage->decision === DecisionCandidature::Admis && $passage->doctorant !== null)
            ->unique('doctorant_id');
        /* Dernière lettre valide de chaque candidat déjà admis */
        $delivrees = Acte::query()
            ->whereIn('doctorant_id', $admis->pluck('doctorant_id'))
            ->whereNull('annule_le')
            ->whereHas('modele', fn ($q) => $q->where('code', AdmettreCandidat::MODELE_ADMISSION))
            ->orderBy('delivre_le')->orderBy('id')
            ->get()->keyBy('doctorant_id');

        return $admis
            ->map(function (Passage $passage) use ($modele, $annee, $ville, $delivrees): ?Acte {
                $doctorant = $passage->doctorant;
                $delivree = $delivrees->get($doctorant->id);

                if ($delivree !== null || $modele === null) {
                    return $delivree;
                }

                $doctorant->loadMissing(['equipeAccueil', 'inscriptionCourante.anneeUniversitaire']);
                $valeurs = GabaritActe::valeurs($doctorant, null, $annee, $modele, [], '', now(), $ville);

                /* Lettre à signer : ni numéro, ni code de vérification, ni signature (jamais enregistrée) */
                return new Acte([
                    'numero' => '',
                    'titre' => GabaritActe::remplir($modele->titre, $valeurs, html: false),
                    'contenu' => NettoyeurHtml::nettoyer(GabaritActe::remplir($modele->corps, $valeurs)),
                    'signataire' => ReglagesActes::instantane(false),
                    'delivre_le' => now(),
                ]);
            })
            ->filter()
            ->values();
    }

    /**
     * Nom du fichier : celui du candidat pour une seule lettre, sinon la date du jour.
     *
     * @param  Collection<int, Passage>  $passages
     */
    public static function nomFichier(Collection $passages, int $nombre, string $format): string
    {
        $seul = $passages->first(fn (Passage $passage): bool => $passage->decision === DecisionCandidature::Admis);

        return ($nombre === 1 && $seul
            ? 'lettre-admission-'.Str::slug($seul->doctorant->nomComplet())
            : 'lettres-admission-'.now()->toDateString()).'.'.$format;
    }

    /**
     * Document Word modifiable, une section par lettre, dans un fichier temporaire dont le chemin est renvoyé.
     *
     * @param  Collection<int, Acte>  $actes
     */
    public static function word(Collection $actes): string
    {
        $sections = [];

        foreach ($actes as $acte) {
            $corps = self::paragraphes((string) $acte->contenu);
            $signataire = $acte->signataire ?? [];
            $corps .= FichierWord::paragraphe(FichierWord::morceau('Fait à', ['taille' => self::TAILLE]).FichierWord::tabulation()
                .FichierWord::morceau(($signataire['ville'] ?? ReglagesActes::texte('ville')).', le '.GabaritActe::dateLongue($acte->delivre_le), ['taille' => self::TAILLE]),
                ['avant' => 8, 'apres' => 4, 'retrait' => FichesResultat::RETRAIT_SIGNATURE, 'suspendu' => FichesResultat::FAIT_A, 'solidaire' => true])
                .FichierWord::paragraphe(FichierWord::morceau((string) ($signataire['fonction'] ?? ReglagesActes::texte('signataire_fonction')), ['gras' => true, 'taille' => self::TAILLE]), ['retrait' => FichesResultat::RETRAIT_SIGNATURE]);
            $sections[] = ['corps' => $corps, ...FichesResultat::piedWord(null)];
        }

        [$entete, $images] = FichesResultat::enteteWord();

        return FichierWord::ecrire($sections, $entete, $images, $actes->count() > 1 ? "Lettres d'admission" : "Lettre d'admission");
    }

    /**
     * Paragraphes Word tirés du texte de la lettre (HTML nettoyé : paragraphes alignés, gras, italique, souligné, listes).
     */
    private static function paragraphes(string $html): string
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        $racine = $document->getElementsByTagName('div')->item(0);
        $blocs = [];

        foreach ($racine?->childNodes ?? [] as $noeud) {
            if (! $noeud instanceof DOMElement) {
                continue;
            }
            if (in_array($noeud->tagName, ['ul', 'ol'], true)) {
                $puces = array_values(array_filter(iterator_to_array($noeud->childNodes), fn (DOMNode $n): bool => $n instanceof DOMElement && $n->tagName === 'li'));
                foreach ($puces as $rang => $puce) {
                    $blocs[] = FichierWord::paragraphe(self::morceaux($puce), [
                        'alignement' => 'both', 'puce' => true, 'interligne' => 1.1, 'apres' => $rang === array_key_last($puces) ? 4 : 0, 'solidaire' => $rang !== array_key_last($puces),
                    ]);
                }

                continue;
            }
            $alignement = match (true) {
                str_contains($noeud->getAttribute('style'), 'center') => 'center',
                str_contains($noeud->getAttribute('style'), 'right') => 'right',
                str_contains($noeud->getAttribute('style'), 'justify') => 'both',
                default => 'left',
            };
            /* Le destinataire, en tête, est séparé de l'objet */
            $blocs[] = FichierWord::paragraphe(self::morceaux($noeud), ['alignement' => $alignement, 'interligne' => 1.1, 'apres' => $blocs === [] ? 14 : 5, 'avant' => $blocs === [] ? 10 : 0]);
        }

        return implode('', $blocs);
    }

    /**
     * Morceaux de texte d'un paragraphe, avec la mise en forme héritée de ses balises.
     *
     * @param  array{gras?: bool, italique?: bool, souligne?: bool}  $style
     */
    private static function morceaux(DOMNode $noeud, array $style = []): string
    {
        $resultat = '';

        foreach ($noeud->childNodes as $enfant) {
            if ($enfant instanceof DOMText) {
                $texte = str_replace("\n", ' ', $enfant->textContent);
                $resultat .= $texte === '' ? '' : FichierWord::morceau($texte, [...$style, 'taille' => self::TAILLE]);

                continue;
            }
            if (! $enfant instanceof DOMElement) {
                continue;
            }
            $resultat .= match ($enfant->tagName) {
                'br' => FichierWord::morceau("\n", ['taille' => self::TAILLE]),
                'strong', 'b' => self::morceaux($enfant, [...$style, 'gras' => true]),
                'em', 'i' => self::morceaux($enfant, [...$style, 'italique' => true]),
                'u' => self::morceaux($enfant, [...$style, 'souligne' => true]),
                default => self::morceaux($enfant, $style),
            };
        }

        return $resultat;
    }
}
