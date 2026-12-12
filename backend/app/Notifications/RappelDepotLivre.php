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

    /**
     * @return array<string, ?string>
     */
    protected function detailsCourriel(): array
    {
        $doctorant = $this->destinataire?->doctorant?->loadMissing('equipeAccueil');

        return [
            'Matricule' => $doctorant?->matricule,
            'Sujet de thèse' => $doctorant?->sujet_these,
            'Directeur de thèse' => $doctorant?->directeur_these,
            'Équipe d\'accueil' => $doctorant?->equipeAccueil?->nom,
        ];
    }

    protected function suiteCourriel(): string
    {
        return 'Après le dépôt, une commission de lecture examine votre livre. Si vous rencontrez une difficulté, répondez à ce message.';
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
