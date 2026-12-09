# PV d'évaluation des doctorants : conception

Date : 2026-12-09. Statut : approuvée, implémentée.

## Intention

Après un séminaire doctoral ou un état d'avancement, le comité de suivi évalue chaque doctorant sur la « Fiche d'évaluation » papier de l'EDGVM (modèles photographiés dans `modèle-PV-doctorants/`). Aujourd'hui, ces fiches remplies à la main ne laissent aucune trace dans la plateforme.

Le module :

1. **Avant la séance** : la scolarité génère, pour les doctorants choisis (sélection multiple), les fiches d'évaluation **pré-remplies** (identité, thèse, encadrement, séance, comité) dans un seul PDF à imprimer.
2. **Pendant la séance** : les modérateurs et le jury remplissent et signent la fiche **à la main** (inchangé).
3. **Après la séance** : la scolarité **saisit le PV** dans la plateforme (cases à 3 choix, nombres, Oui/Non, remarques) et joint le scan de la fiche signée.

Le PV est **une trace dans le dossier** du doctorant. La plateforme **rappelle** les règles de la fiche (corrections, nouvelle présentation, dérogation) sans rien bloquer.

## Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Générer en lot des fiches vierges pré-remplies, fidèles à la fiche papier (même en-tête, mêmes tableaux, même texte).
- Saisir un PV par passage, avec des données rangées (pas un bloc de texte), pour pouvoir lister et rappeler.
- Voir l'historique des PV sur le dossier du doctorant, avec le rappel en cours.

**Non-objectifs (pour l'instant)**
- Bloquer la réinscription, une attestation ou une programmation selon l'avis.
- Remplissage en ligne par le jury ou le directeur.
- Envoi de notifications (cloche, e-mail, SMS) liées au PV.
- Fiches paramétrables par la scolarité (approche C écartée).
- PV pour les candidats (`presentation_projet`, déjà couverts par la décision du jury et la fiche d'évaluation de candidature) et pour les soutenances (mention).
- Impression du PV rempli.

**Anti-objectifs**
- Le PV n'est pas un acte : pas de numéro `EDGVM/...`, pas de QR code, pas de registre des actes.
- Ne pas imposer une double saisie : tout ce que la plateforme connaît déjà est imprimé sur la fiche, pas resaisi.
- Pas de rendu « décoré » : style sobre de la plateforme.

## Approches considérées

| | Approche | Bilan |
|---|---|---|
| **A (choisie)** | Module dédié, fiche fixée dans le code (deux versions), une colonne par case | Données exploitables (listes, rappels), livrable vite. Une évolution de la fiche papier demande une petite modification du code. |
| B | Réutiliser les actes (modèle + champs complémentaires) | Écartée : un acte est figé à la délivrance alors que le PV se remplit après ; numérotation officielle inutile ; réponses en JSON difficiles à exploiter. |
| C | Grilles d'évaluation paramétrables | Écartée pour l'instant : environ deux fois plus de travail ; la fiche est stable. |

L'utilisateur a choisi A.

## La fiche (deux versions)

La version est déterminée par le **niveau de l'inscription du doctorant pour l'année universitaire de la séance** : D1 → `projet_these`, sinon (D2, D3, dérogation) → `these`. Sans inscription pour cette année : niveau courant du doctorant, sinon `these`. La version est enregistrée dans le PV au moment de la saisie (instantané) ; la scolarité peut la changer dans le formulaire.

| Partie | Version `projet_these` (D1) | Version `these` (D2 et suivants) |
|---|---|---|
| Tableau 1, titre | Évaluation du document de projet de thèse | Évaluation du document de thèse |
| Tableau 1, critère | Conformité du projet ou du rapport d'avancement | Conformité et publications du rapport d'avancement |
| Tableau 1, colonne remarques | Remarques et recommandations (crédits accordés /150) | idem |
| Tableau 2, titre | Évaluation relative à la formation doctorale 90 crédits | Évaluation du document de la thèse |
| Tableau 2, colonne remarques | Remarques et recommandations réservées à l'École doctorale | idem |
| Tableau 3 | Avis du comité de suivi sur le projet : Validé / Non validé / Validé sous réserve, remarques et recommandations générales, colonne libre | idem |
| Règle 1 | La validation permet au doctorant de s'inscrire en 2e année de thèse. | La validation permet au doctorant de s'inscrire en année suivante de thèse. |
| Règles 2 et 3 | Validation sous réserve : acceptation suite aux modifications demandées par le jury. Non validation : présentation du document modifié et éventuellement d'un exposé dans un délai de deux semaines après la première évaluation. | idem |
| Bas de page | Date ; nom et signature du directeur de thèse ; noms et signatures des autres membres du comité de suivi | idem |

La fiche papier « années suivantes » écrit « en année précédent de thèse » (coquille) : la version imprimée dira « en année suivante de thèse » (texte à faire valider par l'École, comme tout texte officiel).

## Modèle de données

Nouvelle table `proces_verbaux` (modèle `App\Models\ProcesVerbal`), **un PV par passage** :

| Colonne | Type | Remarque |
|---|---|---|
| `passage_id` | FK `passages`, unique, `restrictOnDelete` | Un passage qui a un PV ne se supprime pas (message clair). |
| `doctorant_id` | FK `doctorants`, `restrictOnDelete`, index | Recopié du passage, pour le dossier. |
| `version` | string(20) | Enum `VersionFicheEvaluation` : `projet_these`, `these`. |
| `niveau` | string(5), nullable | Instantané (D1, D2, D3) ; `est_derogation` bool à côté. |
| `est_derogation` | bool, défaut false | Instantané. |
| `avis_rapport` | string(25), nullable | Enum `AvisEvaluation` : `valide`, `non_valide`, `valide_sous_reserve`. Tableau 1. |
| `remarques_rapport` | text, nullable | |
| `credits_accordes` | unsignedSmallInteger, nullable | 0 à 150. |
| `articles_publies` | unsignedTinyInteger, nullable | « 02 articles publiés ». |
| `avis_document` | string(25), nullable | `AvisEvaluation`. Tableau 2. |
| `remarques_ecole` | text, nullable | Remarques réservées à l'École doctorale. |
| `formations_suivies` | unsignedTinyInteger, nullable | « 02 formations ». |
| `avis_comite` | string(25) | `AvisEvaluation`, **obligatoire**. |
| `remarques_generales` | text, nullable | |
| `observation_comite` | text, nullable | Colonne libre du tableau 3 (« D3 dérogation 06 mois », « validé sous conditions de... »). |
| `derogation_a_deposer` | bool, défaut false | Case Oui/Non. |
| `evalue_le` | date | Obligatoire ; par défaut la date de la séance. |
| `fiche_signee_chemin`, `fiche_signee_nom`, `fiche_signee_type`, `fiche_signee_taille` | nullable | Scan sur le disque privé `local`, dossier `proces-verbaux/`. PDF, JPEG ou PNG, 10 Mo au plus. |
| `saisi_par` | FK `users`, nullable, `nullOnDelete` | |
| timestamps | | |

Le scan est porté par le PV (et non par `pieces_jointes`) pour qu'on ne puisse pas le supprimer depuis les pièces du dossier en laissant un PV orphelin.

Relations : `Passage::procesVerbal()` (hasOne), `Doctorant::procesVerbaux()` (hasMany, ordre `evalue_le` décroissant), `ProcesVerbal::passage()`, `doctorant()`, `saisiPar()`.

## Règles

- **Séances concernées** : `seminaire`, `etat_avancement`, `autre`. Refus (422, message) pour `presentation_projet`, `soutenance` et toute séance `annulee`.
- **Génération des fiches** : possible dès que la séance a des passages (brouillon ou publiée). Ne crée rien en base.
- **Saisie** : à partir du jour de la séance. Le PV reste modifiable par la scolarité (c'est une trace, pas un acte) ; `saisi_par` prend le dernier auteur.
- **Rappel** (`ProcesVerbal::rappel(): ?array{type, message, echeance}`), calculé, jamais stocké, affiché **seulement pour le PV le plus récent** du doctorant :
  - `non_valide` : « Nouvelle présentation du document modifié (et éventuellement d'un exposé) avant le {evalue_le + 14 jours} » ; en retard si la date est passée.
  - `valide_sous_reserve` : « Modifications demandées par le jury à apporter ».
  - `derogation_a_deposer` : « Demande de dérogation à déposer » (cumulable avec les précédents).
  - `valide` sans dérogation : aucun rappel.

## API

Toutes les routes connectées passent par `ProcesVerbalPolicy` (et `SeancePolicy` pour la génération).

| Méthode et adresse | Rôle | Effet |
|---|---|---|
| `GET /telechargements/seances/{seance}/fiches-evaluation.pdf?passages[]=` (web, groupe `telechargements`) | `super_admin` | Un PDF, une fiche A4 par passage choisi (tous si la liste est vide), dans l'ordre du programme. |
| `GET /api/passages/{passage}/proces-verbal` | voir ci-dessous | PV ou `{ data: null }`, avec la version proposée et les valeurs pré-remplies pour un nouveau PV. |
| `PUT /api/passages/{passage}/proces-verbal` | `super_admin` | Crée ou met à jour (`EnregistrerProcesVerbalRequest`, messages en français). |
| `POST /api/proces-verbaux/{pv}/fiche-signee` | `super_admin` | Dépose ou remplace le scan (l'ancien fichier est supprimé). |
| `DELETE /api/proces-verbaux/{pv}/fiche-signee` | `super_admin` | Retire le scan. |
| `GET /telechargements/proces-verbaux/{pv}/fiche-signee` | voir ci-dessous | Ouvre le scan. |
| `GET /api/doctorants/{doctorant}/proces-verbaux` | voir ci-dessous | Historique pour le dossier, avec le rappel du plus récent. |

`SeanceResource` : chaque passage expose `proces_verbal` résumé (`id`, `avis_comite`, `avis_comite_libelle`, `a_fiche_signee`) pour la colonne « PV » du programme.

**Droits de lecture**
- `super_admin` : tout.
- `membre_ead` : PV des doctorants de ses équipes d'accueil (même règle que `Doctorant::scopeVisiblesPour`).
- `doctorant` : ses propres PV (avis, remarques, scan), **sans** les remarques réservées à l'École doctorale.
- Jamais le PV d'un autre doctorant ; jamais l'écriture hors `super_admin`.

## PDF de la fiche

- `App\Support\GenerateurFichesEvaluation::generer(Collection $passages): string` + vue `resources/views/proces-verbaux/fiche.blade.php`. Dompdf, A4, une fiche par page, tableaux (pas de flex ni de grid), réutilise `pdf/entete.blade.php` et les logos des réglages ; aucun nom d'École, d'Université ou de directeur écrit en dur.
- Titre « FICHE D'ÉVALUATION ». Identique à la fiche papier : seuls le nom du doctorant, le titre de la thèse et le directeur sont pré-remplis (ni date, ni heure, ni décision). Générée depuis la séance (passages cochés) ou depuis la liste des doctorants (`/telechargements/fiches-evaluation.pdf?ids[]=`, candidats exclus). Bas de page : nom du directeur imprimé avant la ligne de signature ; modérateurs et jury du passage imprimés avant leurs lignes de signature. Cases et zones de remarques vides, assez hautes pour écrire à la main. La date reste à remplir (`..../..../......`).

## Interface

**Page de la séance** (`pages/seances/[id].vue`, séances concernées seulement)
- Barre de sélection existante : bouton « Fiches d'évaluation » (ouvre le PDF des passages cochés). Menu « ... » d'un passage : « Fiche d'évaluation » et « Saisir le PV ». Bouton global « Toutes les fiches » à côté du titre du programme.
- Colonne « PV » : badge de l'avis du comité (Validé vert, Sous réserve jaune or, Non validé rouge), ou « Saisir le PV » ; petite icône si le scan est joint.
- Formulaire de saisie dans une fenêtre latérale (plein écran sur mobile), dans l'ordre de la fiche : version (liste), tableau 1 (3 choix en boutons radio, crédits /150, articles publiés, remarques), tableau 2 (3 choix, formations suivies, remarques de l'École), avis du comité (3 choix, obligatoire), remarques générales, observation, case « Demande de dérogation à déposer », date, scan. Libellés selon la version. Toast en bas à droite à l'enregistrement.

**Dossier du doctorant** (`pages/doctorants/[id]/index.vue`)
- Section « Évaluations » : encart de rappel en tête (s'il y en a un), puis la liste des PV (date, séance, niveau, avis du comité, lien vers le scan). Clic : détail en lecture ; pour la scolarité, lien vers la saisie sur la séance. Squelette de chargement cohérent.

## Tests (Pest, `tests/Feature/ProcesVerbauxTest.php`)

- Génération : PDF pour la scolarité (sélection et tous) ; refus membre et doctorant ; refus séance de candidats, soutenance, annulée ; version D1 / D2 choisie selon l'inscription de l'année de la séance.
- Saisie : création, mise à jour (`saisi_par`), avis du comité obligatoire, crédits > 150 refusés, date obligatoire, avant le jour de la séance refusée, séance non concernée refusée ; refus membre et doctorant.
- Scan : dépôt (PDF, JPEG, PNG), refus d'un autre type ou de plus de 10 Mo, remplacement qui supprime l'ancien fichier, téléchargement selon les droits.
- Lecture : membre de l'équipe oui, membre d'une autre équipe non ; doctorant (selon la réponse à la question ouverte), jamais un autre doctorant.
- Rappel : non validé (échéance à 14 jours, retard), sous réserve, dérogation à déposer, validé sans rappel, seul le PV le plus récent compte.
- Passage avec PV : suppression refusée.

## Laissé au constructeur

- Nommage exact des classes, ressources et composants, dans les conventions du dépôt (`make:*`).
- Si le composant shadcn-vue `radio-group` manque, l'ajouter via la CLI shadcn (s'appuie sur `reka-ui`, déjà présent ; aucune nouvelle dépendance npm). Sinon, demander avant.
- Mise en page fine du PDF, à comparer à `modèle-PV-doctorants/fiche-vierge.jpeg`.

## Décisions prises à l'implémentation

- Le doctorant voit ses propres PV, sans les remarques réservées à l'École doctorale (choix par défaut, l'utilisateur ayant demandé de coder sans trancher).
- La saisie se fait dans une fenêtre de dialogue (comme les autres saisies de la page séance), pas une fenêtre latérale.
- Les signatures du bas de fiche sont sur deux colonnes pour tenir sur une page A4.
