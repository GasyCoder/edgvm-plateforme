# Anomalies des dossiers doctorants : conception

Date : 10 décembre 2026. Statut : à valider par l'utilisateur.

## Intention

L'import du canevas 2025-2026 a laissé des problèmes que seul un rapport écrit signalait : prénom « #REF! », dossiers sans thèse,
noms écrits autrement dans un second fichier, carte de doctorat en double, personnes introuvables, dérogations probables.
La scolarité veut **un outil permanent** qui détecte ces problèmes **à chaque import et à chaque saisie**, les affiche en un seul
endroit et permet de les régler sur place : réparation automatique quand la bonne réponse est certaine, choix guidé sinon,
fusion quand deux dossiers sont la même personne.

## Objectifs

- Une page « Anomalies » (menu Administration) qui liste les problèmes à traiter, avec un bouton d'action par anomalie.
- Une pastille dans le menu avec le nombre d'anomalies à traiter.
- Les anomalies d'un doctorant affichées en haut de sa fiche.
- Détection automatique : à l'enregistrement d'un dossier, à la fin d'un import, et chaque nuit sur tous les dossiers.
- Réparation d'un clic pour les cas sûrs, et « Tout réparer » pour ces cas en masse.
- Fusion simple de deux dossiers de la même personne.
- Une trace de chaque réparation, fusion ou mise de côté (qui, quand, ancienne valeur).

## Non-objectifs

- Fusion complète (dossiers ayant tous deux des paiements ou des actes) : refusée avec la raison.
- Annuler une fusion ou une réparation (la trace sert à savoir, pas à revenir en arrière).
- Contrôler autre chose que les dossiers doctorants et leurs inscriptions (paiements, séances, actes : plus tard si besoin).
- Prévenir par e-mail ou par notification : la pastille suffit.
- Voir les anomalies depuis un autre rôle que `super_admin`.

## Anti-objectifs (ce qui en ferait un échec, même si ça marche)

- Modifier des données sans trace, ou réparer automatiquement un cas ambigu (une orthographe, un doublon).
- Noyer la scolarité sous de fausses alertes : une anomalie ignorée ne revient pas, et le seuil des doublons reste prudent.
- Ralentir la saisie ou l'import de façon visible.

## Contraintes

- Règles du dépôt (`AGENTS.md`) : nommage français, Form Requests, API Resources, Policies, tests Pest par comportement
  (cas qui marche, rôle refusé, cas invalide), aucune nouvelle dépendance, textes sans tiret cadratin ou demi-cadratin.
- Un acte délivré ne se modifie pas ; un paiement ne se supprime pas.
- Hébergement mutualisé : la commande nocturne passe par le planificateur Laravel déjà en place (`routes/console.php`).

## Approches considérées

1. **Anomalies enregistrées dans une table (choisie par l'utilisateur).** Une table `anomalies`, un contrôle par classe,
   relancés à l'enregistrement, après un import et chaque nuit ; une anomalie qui n'est plus détectée passe à « réparée ».
   Pastille en une requête, mises de côté durables, historique dans la même table, anomalies d'import conservées.
   Coût : garder la table à jour (recontrôle à chaque enregistrement et chaque nuit).
2. **Anomalies calculées à chaque affichage.** Jamais en retard, mais deux mécanismes (calcul en direct, et stockage pour
   l'import, les mises de côté et l'historique), et la recherche de doublons refaite à chaque page.
3. **Paquet externe de journal ou de qualité de données.** Écarté : nouvelle dépendance, et aucun ne fait les réparations
   propres à l'EDGVM.

Fusion : l'utilisateur a choisi la **fusion simple** (option A) plutôt que la fusion complète (option B, qui déplacerait
paiements, reçus et actes déjà délivrés).

## Conception

### Données : table `anomalies`

| Colonne | Rôle |
|---|---|
| `type` | enum `TypeAnomalie` (liste ci-dessous) |
| `doctorant_id` | dossier concerné, nullable (personne introuvable d'un import), `cascadeOnDelete` |
| `doctorant_lie_id` | second dossier d'un doublon, nullable, `cascadeOnDelete` |
| `cle` | chaîne unique qui empêche les doublons d'anomalies (type + dossiers + champ, ou empreinte de la ligne d'import) |
| `details` | JSON : valeurs utiles à l'affichage et à la réparation (champ, valeur trouvée, valeur du fichier, ligne, nom du fichier...) |
| `origine` | `controle` ou `import` |
| `statut` | enum `StatutAnomalie` : `a_traiter`, `ignoree`, `reparee` |
| `motif` | texte obligatoire pour ignorer |
| `action` | ce qui a été fait : `automatique`, `valeur_choisie`, `fusion`, `formulaire`, `disparue` (plus détectée) |
| `avant` | JSON : ancienne valeur, ou instantané du dossier absorbé pour une fusion |
| `traitee_par`, `traitee_le` | qui et quand (null pour `disparue`) |
| `detectee_le` | première détection |

Une anomalie `ignoree` n'est jamais rouverte par un contrôle (même `cle`). Une anomalie `reparee` peut être rouverte si
le problème revient (nouvelle détection : statut `a_traiter`, `detectee_le` mis à jour, l'ancienne trace reste dans `avant`).

### Contrôles

Chaque contrôle est une classe (`app/Anomalies/Controles/...`) qui, pour un dossier, renvoie les anomalies présentes.
Un service `ControleAnomalies` les exécute pour un dossier ou pour tous, crée les nouvelles et passe à `reparee`
(action `disparue`) celles d'origine `controle` qui ne sont plus détectées.

| Type | Détection | Réparation |
|---|---|---|
| `valeur_tableur` | un champ texte du dossier vaut une erreur Excel (`#REF!`, `#N/A`, `#VALUE!`, `#DIV/0!`, `#NAME?`, `#NUM!`, `#NULL!`) | **auto** : vider le champ |
| `mise_en_forme` | espaces en trop (début, fin, doubles) dans nom, prénoms, sujet, encadrants ; nom pas en majuscules | **auto** : nettoyer, nom en majuscules |
| `type_inscription` | inscription D2, D3 ou dérogation marquée « première inscription » | **auto** : réinscription |
| `prenom_manquant` | prénoms vides | formulaire du dossier |
| `these_incomplete` | doctorant actif sans sujet ou sans directeur | formulaire du dossier |
| `doublon_probable` | autre dossier avec même CIN, ou même téléphone, ou même date de naissance et nom proche | comparer et fusionner, ou ignorer |
| `derogation_probable` | inscription courante D3 non dérogation, et première année connue il y a plus de 3 ans | ouvrir la fiche (motif et décision restent humains), ou ignorer |
| `ecart_import` | import en mode « Compléter » : nom ou prénoms du fichier différents du dossier | garder la valeur du dossier, ou prendre celle du fichier |
| `carte_en_double_import` | import « Compléter » : même matricule sur plusieurs lignes du fichier | choisir le titulaire (les autres gardent leur matricule) |
| `introuvable_import` | import « Compléter » : ligne sans dossier correspondant | créer le dossier (formulaire prérempli), ou ignorer |

Les trois derniers ont l'origine `import` : ils ne disparaissent pas au recontrôle, seulement par une action ou si la
condition n'est plus vraie (par exemple les deux orthographes sont devenues identiques).

### Quand les contrôles tournent

- **Saisie** : après l'enregistrement d'un doctorant, de son compte (e-mail, téléphone) ou d'une inscription, recontrôle
  du dossier (après validation de la transaction, en direct ; quelques requêtes seulement).
- **Import** : pendant un import, le recontrôle par enregistrement est suspendu ; à la fin, recontrôle des dossiers créés
  ou complétés, puis création des anomalies propres au fichier. Le rapport d'import indique « N anomalies détectées »
  avec un lien vers la page.
- **Nuit** : commande `anomalies:controler` à 02:00 (`withoutOverlapping`), sur tous les dossiers.

### Changements de l'import « Compléter »

- Un matricule présent sur plusieurs lignes n'invalide plus ces lignes : elles sont appliquées sans le matricule, et une
  anomalie `carte_en_double_import` est créée.
- Une ligne sans dossier n'est plus seulement une erreur : elle devient une anomalie `introuvable_import` (données de la
  ligne conservées dans `details`).
- Les colonnes Nom et Prénoms, si présentes, ne modifient rien mais servent à détecter `ecart_import`.

### Fusion simple

- Déclenchée depuis une anomalie `doublon_probable` (ou un bouton « Fusionner avec... » de la fiche, si simple à ajouter).
- Écran de comparaison : les deux dossiers côte à côte ; pour chaque champ qui diffère (identité, contact, thèse,
  matricule, e-mail, téléphone), un choix de la valeur à garder.
- Le **dossier absorbé** est celui qui n'a ni paiement ni acte délivré. Si aucun des deux n'en a, l'utilisateur choisit
  lequel garder. Si les deux en ont : fusion refusée, avec la raison.
- Refusée aussi si les deux dossiers ont un passage dans la même séance.
- Déplacé vers le dossier gardé : inscriptions des années où le dossier gardé n'en a pas (avec leurs frais), passages
  et leurs PV, PV sans séance, pièces jointes, membres de commission de lecture (sans doublon).
- Supprimé : inscriptions de l'absorbé pour une année où le gardé en a déjà une, avec leurs frais (non payés, puisqu'il
  n'a pas de paiement) ; puis le dossier absorbé et son compte.
- Tout se fait dans une transaction. L'anomalie passe à `reparee`, action `fusion`, avec l'instantané de l'absorbé dans
  `avant` (nom, prénoms, matricule, e-mail, téléphone, ce qui a été déplacé).

### Interface

- Page `/anomalies` (`super_admin`), entrée « Anomalies » dans la section Administration, pastille du nombre à traiter.
- Filtres : type, statut (à traiter par défaut, ignorées, réparées), recherche par nom.
- Une ligne par anomalie : type, dossier (lien vers la fiche), explication courte, boutons d'action.
- « Tout réparer » : applique les réparations automatiques à traiter, après confirmation avec le nombre.
- « Ignorer » demande un motif.
- Fiche doctorant : bloc « À vérifier » en haut si le dossier a des anomalies à traiter, avec les mêmes boutons.
- Dialogue de fusion large (comme celui des PV), sans barre de défilement sur un écran de bureau courant.
- Mobile : la liste devient des cartes.

### API (indicatif)

- `GET /api/anomalies` (liste paginée `{ data, meta }`, filtres) et `GET /api/anomalies/compte`.
- `POST /api/anomalies/{anomalie}/reparer` (auto), `POST /api/anomalies/reparer-tout`, `POST /api/anomalies/{anomalie}/choisir`
  (valeur choisie), `POST /api/anomalies/{anomalie}/ignorer` (motif).
- `GET /api/anomalies/{anomalie}/fusion` (comparaison et faisabilité), `POST /api/anomalies/{anomalie}/fusionner` (choix des champs).
- `AnomaliePolicy` : tout réservé à `super_admin`.

### Tests attendus

Pour chaque contrôle : détecté, non détecté, disparition après correction. Réparations automatiques et « Tout réparer ».
Ignorer : motif obligatoire, pas de réapparition. Import « Compléter » : écart, carte en double, introuvable.
Fusion : cas qui marche (inscriptions, PV, passages, pièces déplacés ; compte supprimé), refus (paiements ou actes des
deux côtés, même séance), choix des valeurs dont l'e-mail. Accès refusé au membre d'équipe et au doctorant sur chaque route.
Commande nocturne.

## Choix de détail (décidés par Claude, à relire)

- **Première année d'un doctorant** (contrôle `derogation_probable`) : la plus ancienne inscription en base ; à défaut,
  les deux chiffres après le dernier tiret du matricule s'il a la forme `NNN-AA` (numéro de carte : 025-18 donne 2017-2018).
  Sinon le contrôle ne dit rien.
- **Doublons** : une seule anomalie par paire (le plus petit identifiant en `doctorant_id`). Les candidats sont contrôlés
  aussi (un candidat peut être le doublon d'un doctorant). `these_incomplete` ne vise que les doctorants actifs.
- **Prendre l'orthographe du fichier** met aussi à jour le nom du compte (« NOM Prénoms »), comme à la création.
- **Fusion et e-mail** : si l'e-mail gardé est celui de l'absorbé, son compte est supprimé avant de reporter l'adresse.
  L'écran de comparaison signale si le compte absorbé s'est déjà connecté (il perdra cet accès au profit de l'autre).
  Les notifications et codes de l'absorbé partent avec son compte.
- **« Tout réparer »** ne touche que les trois types automatiques.

## Laissé au constructeur

- Seuil exact du « nom proche » pour les doublons (prudent : par exemple même nom de famille normalisé ou distance faible).
- Découpage précis des classes et des routes, et la forme exacte de `details` par type.
- Où exactement brancher le recontrôle (événements de modèle ou appels dans les actions), tant que l'import le suspend.
