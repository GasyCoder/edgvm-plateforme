# Documents remis à l'admission : fiche d'évaluation de candidature et documents de l'École

## Intention

Après la présentation du projet de thèse, la scolarité scanne la fiche d'évaluation signée, l'attestation d'admission
et joint le dossier d'inscription (fiche d'inscription, charte de thèse, formulaire du comité de suivi) dans un e-mail
écrit à la main. La plateforme produit déjà l'attestation d'admission (QR code, signature, cachet) à l'admission.
On complète : plus de scan, plus d'e-mail manuel.

## Décisions de l'utilisateur

- Étapes 1 et 2 d'abord (la demande d'original papier avec cachet viendra ensuite).
- 1 : la fiche d'évaluation de candidature devient un acte généré.
- 2 : une bibliothèque « Documents de l'École » dans les Paramètres, jointe à l'e-mail d'admission et téléchargeable
  dans l'espace du doctorant.

## Conception

1. Le modèle `fiche-evaluation-candidature` (déjà au gabarit de la fiche papier) est réactivé. À l'admission
   (`AdmettreCandidat`), s'il y a un passage de présentation avec au moins un membre du jury, la fiche est délivrée
   avec : date et heure du passage, examinateurs 1 à 3 (jury du passage), décision des examinateurs (observation du
   jury, sinon « Projet de recherche validé »), décision du conseil « Admission », modalité « PRESENTIEL »
   (« EN LIGNE » si le lieu de la séance parle de ligne ou de visio). Sans jury, pas de fiche (elle reste délivrable
   à la main). L'e-mail d'admission joint l'attestation et la fiche.
2. Table `documents_ecole` : titre, description, fichier (PDF, Word, image ; 10 Mo), `joindre_admission`,
   `visible_doctorants`, ordre, auteur. Gestion par la scolarité (Paramètres, onglet Documents) ; téléchargement par
   tout compte connecté si le document est visible, toujours par la scolarité. L'e-mail d'admission joint les
   documents cochés « joindre à l'admission ». Carte « Documents de l'École » dans l'espace du doctorant.

## Hors champ

Demandes d'originaux papier (étape 3), envoi de documents aux doctorants déjà admis.
