# Évaluation des candidats : fiches pour le jury et suivi dans « Évaluations »

## Intention

Les candidats sont évalués à une séance « Présentation de projet de thèse » (jury, décision, observation), puis admis
ou informés. Il manque, par rapport aux doctorants : la fiche vierge à remettre au jury, et un suivi des décisions dans
la page « Évaluations ».

## Décisions de l'utilisateur

- A : imprimer depuis la séance la « Fiche d'évaluation pour candidature » pré-remplie, pour le jury.
- B : onglet « Candidatures » dans « Évaluations », avec « Admettre » et « Informer ».

## Conception

- A. `FichesCandidature` produit un PDF (une page par passage) à partir du modèle `fiche-evaluation-candidature`,
  sans numéro, sans QR code, sans signature ni filigrane (mode « vierge » de `GenerateurPdfActes`) : candidat, sujet,
  directeur, équipe, date et heure du passage, examinateurs (jury du passage) ; décisions et modalité en pointillés.
  Route `/telechargements/seances/{seance}/fiches-candidature.pdf?passages[]=` (scolarité, séances de présentation).
- B. `GET /api/evaluations/candidatures?suivi=a_suivre|suivies` : passages des séances de présentation non annulées
  et déjà tenues. À suivre : décision à saisir, ou décision saisie pas encore suivie d'effet (admission ou e-mail).
  `POST /api/passages/{passage}/informer` : e-mail de décision à un ajourné ou non admis (pas à un admis : on l'admet).
  « Admettre » reprend la route existante du dossier. Le compteur `candidatures` (à suivre) s'ajoute aux onglets et à
  la pastille du menu.
