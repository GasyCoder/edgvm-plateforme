<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * Base de tous les e-mails de la plateforme : objet, titre, réponse dirigée vers l'École, en-tête et signature communs
 * (vues resources/views/vendor/mail et vendor/notifications). Les coordonnées viennent de Paramètres > Application.
 */
class Courriel
{
    /**
     * @param  ?string  $titre  titre affiché en haut du message, si l'objet en dit plus
     */
    public static function message(string $objet, string $salutation = 'Bonjour,', ?string $titre = null): MailMessage
    {
        $nom = ReglagesApplication::nomPourCourriels();
        $courriel = (new MailMessage)->subject($objet.', '.$nom)->greeting($salutation);
        $courriel->viewData = ['titre' => $titre ?? $objet];

        $contact = ReglagesApplication::texte('ecole.contact_email');

        return $contact !== '' ? $courriel->replyTo($contact, ReglagesApplication::texte('ecole.nom')) : $courriel;
    }

    /** Adresse d'une page de la plateforme, pour un bouton */
    public static function lien(string $chemin): string
    {
        return rtrim((string) config('app.frontend_url'), '/').$chemin;
    }

    /** « Mercredi 16 décembre 2026 » */
    public static function date(CarbonInterface $date): string
    {
        return Str::ucfirst($date->locale('fr')->translatedFormat('l j F Y'));
    }

    /**
     * Contenu d'un e-mail en texte simple, pour les messageries sans HTML : une ligne par rangée de tableau.
     */
    public static function enTexte(string $html): string
    {
        $html = (string) preg_replace_callback('#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', function (array $lien): string {
            $adresse = (string) preg_replace('/^mailto:/i', '', $lien[1]);

            return trim(strip_tags($lien[2])) === $adresse ? $adresse : $lien[2].' ('.$adresse.')';
        }, (string) preg_replace('#\s*<li[^>]*>(?:\s*<p[^>]*>)?#i', "\n- ", $html));
        $texte = (string) preg_replace(['#<br\s*/?>\n?#i', '#</t[dh]>\s*<t[dh][^>]*>#i', '#</tr>|</p>|</[uo]l>|</h[1-6]>#i'], ["\n", ' : ', "\n"], $html);

        return trim((string) preg_replace(['/\*\*(.+?)\*\*/', '/^# /m', "/\n{3,}/"], ['$1', '', "\n\n"], strip_tags($texte)));
    }
}
