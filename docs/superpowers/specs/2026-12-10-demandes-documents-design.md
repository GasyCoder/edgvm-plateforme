# Demandes de documents par les doctorants

## Intention

Un doctorant a besoin d'une attestation (inscription, admission...) en version électronique ou en original papier
tamponné (ambassade, bourse, employeur). Aujourd'hui il écrit ou se déplace. Il le demande depuis son espace, suit sa
demande, et la scolarité traite une file d'attente.

## Décisions de l'utilisateur

- Étape 3 du plan validé : PDF ou original papier avec cachet, file d'attente pour la scolarité, suivi par le doctorant,
  notification (cloche et e-mail) à chaque étape.

## Conception

- `demandes_documents` : doctorant, modèle d'acte (ou intitulé libre « Autre document »), format `pdf` ou `papier`,
  exemplaires (1 à 5, papier), message, statut, acte rattaché, motif de refus, dates (prête, remise, refus), auteur.
- Statuts : `en_attente` → PDF : `delivree` (un acte de ce modèle est délivré) ; papier : `prete` (à retirer à la
  scolarité) puis `remise`. `refusee` (motif) et `annulee` (par le doctorant, tant qu'en attente).
- Catalogue côté doctorant : modèles d'actes actifs. Si un acte valide de ce modèle lui a déjà été délivré, la version
  PDF est disponible tout de suite (lien), sans demande. Une seule demande ouverte par modèle et format.
- Toute délivrance d'un acte (`DelivrerActe`) satisfait les demandes PDF ouvertes du même modèle pour ce doctorant.
  Bouton « Délivrer » sur une demande PDF : délivrance directe si le modèle n'exige aucun champ à saisir, sinon
  message renvoyant à la fiche du doctorant.
- Notifications au doctorant : délivrée (lien vers l'acte), prête à retirer, refusée (motif) ; cloche et e-mail.
  Nouvelle demande : cloche de la scolarité. Pastille « Demandes » (en attente) dans le menu.
- Accès : un doctorant ne voit et ne crée que ses demandes ; la scolarité traite ; un membre d'équipe n'a pas accès.

## Hors champ

Paiement des copies, envoi postal, demande par un membre d'équipe.
