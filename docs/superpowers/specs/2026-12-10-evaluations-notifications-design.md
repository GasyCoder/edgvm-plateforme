# Évaluations : suivi et notification des résultats

## Intention

La scolarité saisit les PV d'évaluation un par un (fiche du doctorant ou séance). Rien ne réunit les doctorants déjà
évalués, et le doctorant n'est jamais prévenu de son résultat. Il faut une page de suivi d'où la scolarité envoie le
résultat (avis du comité, admission, suites) au doctorant, avec le directeur de thèse en copie si elle le souhaite.

## Décisions de l'utilisateur

- Nouvelle page « Évaluations » (scolarité seulement), onglets À notifier, Notifiés, Suites en attente.
- Notification au doctorant dans la cloche **et** par e-mail.
- Case « Mettre le directeur de thèse en copie » au moment d'envoyer : cochée, le directeur reçoit l'e-mail ; sinon rien.

## Conception

- Une ligne par PV (un doctorant évalué deux fois apparaît deux fois). Tri : date d'évaluation la plus récente.
- `proces_verbaux` : `resultat_notifie_le`, `resultat_notifie_par`, `directeur_en_copie`, `resultat_a_renvoyer`.
  Un PV déjà notifié dont le résultat change (avis, admis, crédits, remarques générales, observation, dérogation,
  date) passe `resultat_a_renvoyer` à vrai et revient dans « À notifier ».
- Onglets : À notifier = jamais notifié ou à renvoyer ; Notifiés = notifié et pas à renvoyer ;
  Suites = avis « non validé » ou « validé sous réserve », ou dérogation à déposer.
- Filtres : recherche (nom, matricule), équipe, niveau du PV, avis du comité, admis (oui, non, non renseigné).
- Envoi : doctorant via son compte (cloche toujours, e-mail si le compte est actif, règle des notifications
  existantes). PV en PDF joint, version du doctorant (sans remarques réservées à l'École). Contenu : avis du comité,
  admis, inscription de l'année suivante et frais s'il est admis, suites à faire, message facultatif.
- Directeur : la fiche n'a que son nom (texte libre). On le cherche dans « Membres d'équipe » en comparant les noms
  sans les titres (Professeur, Pr, Docteur, Dr, HDR, Titulaire, Tit). Sans e-mail connu, le dialogue permet de le
  saisir : la personne est ajoutée au répertoire (`MembreEquipe::reprendreOuCreer`). Si la copie est demandée et qu'un
  directeur reste sans e-mail, l'envoi est refusé (422) avec la liste. Cloche aussi si un compte a la même adresse.
- Accès : `super_admin` seulement (règle des PV : `create` sur `ProcesVerbal`).

## Approches écartées

- Une colonne « notifié » dans la liste des doctorants : mélange deux usages et ne montre pas les suites.
- Envoi automatique à l'enregistrement du PV : la scolarité veut relire et choisir le moment, et la copie au directeur.

## Hors champ

WhatsApp, relances automatiques, historique de plusieurs envois (seul le dernier est gardé).
