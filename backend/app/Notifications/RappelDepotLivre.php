<?php

namespace App\Notifications;

/**
 * Au doctorant en dérogation qui n'a pas encore déposé son livre de thèse : au plus une fois par semaine,
 * ou envoyé à la main depuis sa fiche.
 */
class RappelDepotLivre extends NotificationPlateforme
{
    protected bool $parEmail = true;

    protected function titre(): string
    {
        return 'Dépôt du livre de thèse';
    }

    protected function message(): string
    {
        return 'Vous êtes inscrit(e) en dérogation et votre livre de thèse n\'a pas encore été déposé. '
            .'Merci de le déposer auprès de la scolarité de l\'École : il est exigé avant de programmer votre soutenance.';
    }

    protected function lien(): string
    {
        return '/';
    }

    protected function categorie(): string
    {
        return 'rappel';
    }
}
