# Champs du canevas et liste du Ministère

## Pourquoi

Chaque année, l'École remplit le canevas du Ministère (« Canevas EDGVM 2025-2026.xlsx »). Il compte une feuille par niveau et par équipe d'accueil. Le dossier du doctorant dans la plateforme n'a pas toutes les colonnes de ce canevas. Il faut deux choses :

1. une fiche complète, saisie et importée dans la plateforme ;
2. la liste du Ministère produite par la plateforme, au format du canevas, sans ressaisie.

## Buts

- Ajouter au dossier les colonnes manquantes du canevas. Les saisir, les afficher et les importer.
- Exporter, pour une année universitaire, un classeur `.xlsx` qui a la structure du canevas.
- Remplir les 211 dossiers existants depuis le canevas avec l'import « Compléter ».

## Hors champ

- Reproduire les couleurs, les formules et les cellules fusionnées du modèle : on reprend la structure, pas la mise en forme.
- Ajouter une bibliothèque Excel : on étend le générateur maison `App\Support\FichierExcel`.
- Gérer les bourses (versements, suivi) : on enregistre seulement les quatre colonnes du canevas.

## À éviter

- Montrer le nom de la mère ou les informations de la CIN à un membre d'équipe.
- Faire échouer un import pour une date de délivrance écrite de façon inhabituelle quand elle reste lisible (« 25 fev-09 », « 30/05/2008 », date Excel).

## Approches considérées

1. **Classeur au format du canevas (retenue par l'utilisateur).** Une feuille par niveau et par équipe, avec l'en-tête Ministère, la ligne de titres, la ligne de codes [1] à [14], puis les doctorants à partir de la ligne 16. Le générateur maison est étendu au multi-feuilles. Aucune dépendance n'est ajoutée.
2. Une seule feuille à plat, comme l'onglet « Liste 24-25 ». C'est plus simple, mais ce n'est pas le canevas que l'École remplit.
3. Remplir une copie du fichier modèle. On garderait la mise en forme exacte, mais c'est fragile sans bibliothèque Excel (formules, fusions) et il faudrait ajouter PhpSpreadsheet.

## Données

### Table `doctorants`, colonnes nullables

| Colonne | Type | Canevas |
|---|---|---|
| `nom_mere` | string 190 | Nom et prénom de mère |
| `piece_delivree_le` | date | Date de délivrance |
| `piece_delivree_a` | string 120 | Lieu de délivrance |
| `bac_annee` | unsigned smallint | Année d'obtention du bacc |
| `bac_serie` | string 40 | Série du bacc (texte libre : D, A2, C, Tech. Génie civil...) |
| `taux_bourse` | unsigned tinyint, pourcentage de 0 à 100 | Taux de bourse (0, 0.25 ou 1 dans le canevas) |
| `bourse_demandee_le` | date | Date de dépôt de la demande de bourse |
| `bourse_reference` | string 60 | Référence de la demande de bourse |

Les colonnes Nationalité, CIN (`numero_piece`), Adresse, Téléphone, E-mail et Boursier (`est_boursier`) existent déjà.

### Table `inscriptions`

- Nouvelle colonne `code_redoublement`, nullable, avec un enum `CodeRedoublement` :
  - `nouveau` : « N (Nouveau) » ;
  - `redoublant` : « R (Redoublant) » ;
  - `triplant` : « T+ (Triplant ou plus) ».
- Le code se place sur l'inscription parce qu'il change chaque année.
- Une inscription créée de type `premiere` reçoit `nouveau` par défaut. Pour les autres, la scolarité choisit dans la fenêtre d'inscription.

### Réglages (Paramètres > Application, section « Liste du Ministère »)

`ministere.localisation`, `ministere.domaine`, `ministere.mention` et `ministere.type_formation`. Leurs valeurs par défaut viennent du canevas :
- Localisation : « Mahajanga » ;
- Domaine : « (STECH) Science et Technologie, Sciences Sociales et Sciences de l'Homme » ;
- Mention : « Génie du Vivant et Modelisation » ;
- Type de formation : « Académique ».

Le ministère et l'université viennent des réglages existants (`ecole.*`).

## Accès

- Les nouveaux champs du doctorant passent par la condition existante `viewDonneesPersonnelles` de `DoctorantResource`. Ils sont donc visibles par `super_admin` et par le doctorant lui-même, jamais par `membre_ead`. Un test le vérifie.
- `code_redoublement` suit la visibilité de l'inscription.
- L'export du Ministère est réservé à `super_admin`. Un test vérifie que le doctorant et le membre d'équipe sont refusés.

## Saisie et affichage

- **Formulaire (`AssistantDoctorant`) :**
  - à l'étape Identité : nom de la mère, puis date et lieu de délivrance de la CIN à côté du numéro ;
  - un groupe « Baccalauréat » avec l'année et la série ;
  - à l'étape Inscription ou Suivi, à côté de « Boursier » : taux, date de la demande et référence, visibles seulement si la case est cochée.
- **Fenêtre d'inscription :** une liste « Code de redoublement ».
- **Fiche :** les nouveaux champs dans la carte d'identité, et le code dans la liste des inscriptions.
- **Validation (Form Requests) :**
  - `bac_annee` entre 1950 et l'année en cours ;
  - `taux_bourse` entre 0 et 100 ;
  - les dates ne peuvent pas être dans le futur ;
  - messages en français.

## Import

- **En-têtes acceptés** (normalisés comme les autres) : `nom_et_prenom_de_mere`, `date_de_delivrance`, `lieu_de_delivrance`, `annee_d_obtention_du_bacc`, `serie_du_bacc`, `code_de_redoublement`, `taux_de_bourse`, `date_de_depot_du_demande_de_bourse`, `reference_demande_de_bourse`.
- **Dates :** ISO, `jj/mm/aaaa`, `jj-mm-aaaa`, mois français abrégé avec une année sur 2 ou 4 chiffres (« 25 fev-09 »), et numéro de série Excel. Une date illisible donne une erreur sur la ligne, avec un message clair.
- **Code de redoublement :** « N », « R », « T+ », ou les libellés complets. Il s'applique à l'inscription de l'année de l'import.
- **Taux :** « 0.25 » ou « 25 % » deviennent 25, et « 1 » devient 100 (une valeur de 1 ou moins est une fraction).
- **Mode « Compléter » (`AnalyserMiseAJourDoctorants`) :**
  - il prend aussi ces colonnes ;
  - seules les cellules remplies modifient le dossier ;
  - le code de redoublement va à l'inscription de l'année en cours.
- **Anomalies :** les contrôles `ValeurTableur` et `MiseEnForme` couvrent aussi les nouveaux champs texte.

## Export « Liste du Ministère »

- **Route :** `GET /telechargements/liste-ministere.xlsx?annee={id}` (même mécanisme de lien que les autres exports). Elle télécharge `liste-ministere-2025-2026.xlsx`.
- **Contenu :** les inscriptions de l'année, hors candidats, triées par nom puis prénoms.
- **Feuilles :**
  - une feuille par niveau (D1, D2, D3) et par équipe, uniquement s'il y a au moins un doctorant ;
  - ordre : équipe (sigle), puis niveau ;
  - nom de la feuille : « D1 - EAD 1 ».
- **Lignes de chaque feuille** (mêmes lignes et mêmes lettres de colonnes que le canevas) :
  - Ligne 2 : le ministère.
  - Ligne 4 : « LISTE DES ÉTUDIANTS AU TITRE DE L'ANNEE 2025-2026 ».
  - Lignes 5 à 12 : `Université / Ecole / Institut :` « {université} / {école} », `Localisation :`, `Institution :` {école}, `Domaine :`, `Mention :`, `Parcours :` {nom de l'équipe}, `Type de formation :`, `Semestre :` (« S11 et S12 » en D1, « S13 et S14 » en D2, « S15 et S16 » en D3).
  - Ligne 14, de la colonne A à T : NOM ET PRENOMS, NOM, PRENOMS, SEXE, DATE DE NAISSANCE, Nom et prénom de mère, CIN, DATE DE DELIVRANCE, Lieu de délivrance, NATIONALITÉ, ANNÉE D'OBTENTION DU BACC, SÉRIE DU BACC, CODE DE REDOUBLEMENT, BOURSIER, TAUX DE BOURSE, DATE DE DEPÔT DU DEMANDE DE BOURSE, REFERENCE DEMANDE DE BOURSE, ADRESSE EXACTE, NUMERO TELEPHONE, ADRESSE MAIL.
  - Ligne 15 : la ligne de codes, recopiée du canevas.
  - Lignes 16 et suivantes : les doctorants.
- **Format des valeurs :**
  - dates en `jj/mm/aaaa` ;
  - SEXE en M ou F ;
  - BOURSIER en OUI ou NON ;
  - TAUX en fraction (0, 0.25, 1) ;
  - CODE avec le libellé complet ;
  - CIN et téléphone en texte.
- **Générateur :** `FichierExcel` gagne une écriture multi-feuilles. L'export à une feuille existant reste identique.
- **Interface :** dans le menu « Exporter » de la liste des doctorants, une entrée « Liste du Ministère ». Elle ouvre une petite fenêtre qui demande l'année (l'année en cours par défaut), puis télécharge.

## Données existantes

- Un script de passage (hors dépôt) convertit le canevas en CSV « Compléter ». Les lignes sont retrouvées par e-mail, et le CSV contient les nouvelles colonnes.
- Le CSV de création utilisé pour la production reçoit aussi ces colonnes. Ainsi, en production, l'import du canevas suffit.

## Choix laissés au constructeur (et faits ici)

- Le parcours est le nom de l'équipe : le canevas utilise ce nom, sauf un préfixe en trop pour EAD 1. Pas de nouvelle colonne.
- Les feuilles vides ne sont pas exportées.
- La disposition exacte des champs dans le formulaire suit les étapes existantes.
