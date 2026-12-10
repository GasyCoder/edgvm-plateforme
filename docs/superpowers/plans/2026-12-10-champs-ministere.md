# Champs du canevas et liste du Ministère : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** compléter le dossier du doctorant avec les colonnes du canevas du Ministère, et exporter la liste du Ministère au format du canevas.

**Architecture :**
- Nouvelles colonnes nullables sur `doctorants`, et `code_redoublement` sur `inscriptions`.
- Une classe `App\Support\ValeursCanevas` lit les valeurs du tableur (dates, taux, code) pour les deux imports.
- Un export `App\Exports\ListeMinistere` écrit un classeur multi-feuilles avec `FichierExcel`, étendu au multi-feuilles sans dépendance.

**Tech Stack :** Laravel 13, Pest, Nuxt 4 SPA, shadcn-vue.

**Spec :** `docs/superpowers/specs/2026-12-10-champs-ministere-design.md`

## Global Constraints

- Pas de nouvelle dépendance Composer ou npm.
- Nouveaux champs visibles par `super_admin` et par le doctorant lui-même (`viewDonneesPersonnelles`), jamais par `membre_ead`.
- Export réservé à `super_admin`.
- Textes en français, sans tiret cadratin ni demi-cadratin.
- Pas de commit sans demande explicite de l'utilisateur.
- Les tests tournent sur la base en mémoire.
- `vendor/bin/pint --dirty` avant la fin.

## Review Focus

1. Les dates du canevas écrites « 25 fev-09 », « 6-avr.-15 » ou avec une année sur 2 chiffres : elles doivent être lues ou signalées, jamais enregistrées fausses. Tests dans la tâche 2.
2. Un taux « 1 » veut dire 100 %, pas 1 %. Test dans la tâche 2.
3. Export d'une année sans aucune inscription : il produit un classeur valide avec une feuille « Aucun doctorant ». Test dans la tâche 3.
4. Un membre d'équipe qui lit la fiche ne reçoit aucun des nouveaux champs. Test dans la tâche 1.
5. Le mode « Compléter » avec un code de redoublement pour un doctorant sans inscription dans l'année en cours : erreur sur la ligne, pas d'exception. Test dans la tâche 2.

---

### Task 1 : Données, validation, API

**Files :**
- Create : migration `ajouter_champs_canevas_aux_doctorants` (avec `php artisan make:migration`), `app/Enums/CodeRedoublement.php`
- Modify : `app/Models/Doctorant.php` (fillable, casts), `app/Models/Inscription.php` (fillable, cast), `app/Http/Requests/DoctorantRequest.php` (règles, noms), `app/Http/Requests/InscriptionRequest.php`, `app/Http/Controllers/Api/InscriptionController.php` (`donnees()`), `app/Actions/CreerDoctorant.php`, `app/Http/Resources/DoctorantResource.php`, `app/Http/Resources/InscriptionResource.php`, `database/factories/DoctorantFactory.php`
- Test : `tests/Feature/ChampsCanevasTest.php`

**Interfaces :**
- Produces :
  - colonnes `nom_mere`, `piece_delivree_le` (date), `piece_delivree_a`, `bac_annee` (int), `bac_serie`, `taux_bourse` (int, 0 à 100), `bourse_demandee_le` (date), `bourse_reference` ;
  - `inscriptions.code_redoublement` ;
  - `enum CodeRedoublement: string { Nouveau = 'nouveau'; Redoublant = 'redoublant'; Triplant = 'triplant' }` avec `libelle()` (« N (Nouveau) », « R (Redoublant) », « T+ (Triplant ou plus) ») ;
  - `DoctorantResource` expose ces clés (dates en ISO) sous `$personnel` ; `InscriptionResource` expose `code_redoublement` et `code_redoublement_libelle`.

- [ ] **Step 1 : tests qui échouent** (`ChampsCanevasTest`) :
  - `it('saves the canevas fields of a doctoral student')` : un PUT `doctorants.update` par le super_admin avec les 8 champs, puis le GET les renvoie (`piece_delivree_le` = `'2009-02-25'`, `taux_bourse` = 25).
  - `it('hides the canevas fields from a team member')` : un membre de l'équipe du doctorant lit la fiche et `nom_mere`, `piece_delivree_le`, `bac_annee` sont absents (`assertJsonMissingPath`).
  - `it('shows the canevas fields to the student himself')`.
  - `it('rejects invalid canevas values')`, en dataset :
    - `bac_annee` 1900 ;
    - `bac_annee` à l'année prochaine ;
    - `taux_bourse` 150 ;
    - `piece_delivree_le` demain.
    Chacun donne `assertUnprocessable` sur ce champ.
  - `it('defaults the repeat code to nouveau for a first registration')` : une inscription D1 créée par `inscriptions.store` sans code donne `nouveau`.
  - `it('stores the repeat code given on a registration')` : `redoublant` donné, `redoublant` stocké.
- [ ] **Step 2 :** `php artisan test --compact tests/Feature/ChampsCanevasTest.php`. Attendu : FAIL (colonnes absentes).
- [ ] **Step 3 :** implémenter.
  - Règles :
    - `nom_mere` : `nullable|string|max:190` ;
    - `piece_delivree_le` et `bourse_demandee_le` : `nullable|date|before_or_equal:today` ;
    - `piece_delivree_a` : `max:120` ;
    - `bac_annee` : `nullable|integer|between:1950,{année en cours}` ;
    - `bac_serie` : `max:40` ;
    - `taux_bourse` : `nullable|integer|between:0,100` ;
    - `bourse_reference` : `max:60` ;
    - `code_redoublement` : `nullable|Rule::enum`.
  - Les champs vont dans l'étape `identite` (mère, délivrance, bac) et dans l'étape `inscription` (bourse) du tableau des étapes de `DoctorantRequest`.
  - Le défaut `nouveau` s'applique quand le type est `premiere`, dans `InscriptionController::donnees()` (ou à l'endroit où le type est fixé) et dans `CreerDoctorant`.
- [ ] **Step 4 :** relancer le test. Attendu : PASS. Relancer ensuite `tests/Feature` pour les doctorants et les inscriptions.

### Task 2 : Lecture du canevas dans les deux imports

**Files :**
- Create : `app/Support/ValeursCanevas.php`
- Modify : `app/Actions/AnalyserImportDoctorants.php` (COLONNES, `preparer`, `lireDate` remplacé), `app/Actions/CreerDoctorant.php` (code sur l'inscription), `app/Actions/AnalyserMiseAJourDoctorants.php` (CHAMPS, conversion, code sur l'inscription de l'année en cours), `app/Anomalies/Controles/ValeurTableur.php` et `MiseEnForme.php` (CHAMPS)
- Test : `tests/Feature/ValeursCanevasTest.php`, `tests/Feature/ImportExportDoctorantsTest.php`

**Interfaces :**
- Produces :
  - `ValeursCanevas::date(string $valeur): ?string` (Y-m-d) ;
  - `ValeursCanevas::taux(string $valeur): ?int` ;
  - `ValeursCanevas::codeRedoublement(string $valeur): ?CodeRedoublement`.
- Consumes : la tâche 1.

- [ ] **Step 1 : tests qui échouent.**
  - `ValeursCanevas::date`, en dataset :
    - `'30/05/2008'` donne `2008-05-30` ;
    - `'25 fev-09'` donne `2009-02-25` ;
    - `'6-avr.-15'` donne `2015-04-06` ;
    - `'17 juin 2016'` donne `2016-06-17` ;
    - `'2016-06-17'` donne la même date ;
    - `'42537'` (numéro de série Excel) donne `2016-06-17` ;
    - `'25/02/09'` donne `2009-02-25` ;
    - `'n/a'`, `'#N/A'` et `'32/01/2010'` donnent `null`.
    - Une année sur 2 chiffres supérieure à l'année en cours sur 2 chiffres donne `19xx`, sinon `20xx`.
  - `ValeursCanevas::taux` :
    - `'0'` donne 0 ;
    - `'0.25'` et `'0,25'` donnent 25 ;
    - `'1'` donne 100 ;
    - `'25 %'` et `'25'` donnent 25 ;
    - `'abc'` donne null.
  - `ValeursCanevas::codeRedoublement` :
    - `'N'` et `'N (Nouveau)'` donnent Nouveau ;
    - `'R (Redoublant)'` donne Redoublant ;
    - `'T+'` et `'T+ (Triplant ou plus)'` donnent Triplant ;
    - `'x'` donne null.
  - Import, `it('imports the canevas columns')` : un CSV avec les en-têtes `Nom et prénom de mère;CIN;DATE DE DELIVRANCE;Lieu de délivrance;ANNÉE D’OBTENTION DU BACC;SÉRIE DU BACC;CODE DE REDOUBLEMENT;TAUX DE BOURSE` (plus les colonnes obligatoires et `Niveau` D2) donne les champs remplis, et l'inscription prend `code_redoublement` à `redoublant`.
  - `it('reports an unreadable issue date on the line')`.
  - Mode « Compléter » :
    - `it('completes canevas fields by e-mail')` : la mère, le bac et le code arrivent sur l'inscription de l'année en cours ;
    - `it('reports a repeat code when the student has no registration this year')`.
- [ ] **Step 2 :** lancer ces tests. Attendu : FAIL.
- [ ] **Step 3 :** implémenter.
  - Mois français reconnus (sans accent, préfixe de 3 ou 4 lettres) : janv, fev, mars, avr, mai, juin, juil, aout, sept, oct, nov, dec.
  - Le numéro de série Excel compte depuis le 1899-12-30, entre 20000 et 80000.
  - Les en-têtes passent par la normalisation existante de `FichierCsv` ; il faut ajouter les clés normalisées obtenues.
  - Dans le mode « Compléter », le message d'erreur « Aucune colonne à mettre à jour » liste aussi les nouvelles colonnes.
- [ ] **Step 4 :** relancer. Attendu : PASS, puis `ImportExportDoctorantsTest` et `Anomalies*` au vert.

### Task 3 : Réglages Ministère et export du canevas

**Files :**
- Create : `app/Exports/ListeMinistere.php`
- Modify : `app/Support/FichierExcel.php` (méthode `ecrireClasseur`), `app/Support/ReglagesApplication.php` (`ministere.localisation`, `ministere.domaine`, `ministere.mention`, `ministere.type_formation` dans TEXTES), `app/Http/Controllers/Api/ReglagesApplicationController.php` (règles), `app/Http/Controllers/Api/ImportExportDoctorantsController.php` (méthode `exporterMinistere`), `routes/web.php` (`/telechargements/liste-ministere.xlsx`, nommée `doctorants.export-ministere`)
- Test : `tests/Feature/ListeMinistereTest.php`

**Interfaces :**
- Produces :
  - `FichierExcel::ecrireClasseur(array $feuilles): string`, où chaque feuille est `array{nom: string, lignes: array<int, array<int, mixed>>, gras?: array<int, int>, largeurs?: array<int, int>}`. Les lignes sont indexées par numéro de ligne Excel, ce qui laisse des lignes vides possibles. La méthode renvoie le chemin du fichier temporaire.
  - `ListeMinistere::feuilles(AnneeUniversitaire $annee): array`.

- [ ] **Step 1 : tests qui échouent.** Le test lit le xlsx avec `ZipArchive` et SimpleXML : `workbook.xml` pour les noms de feuilles, `sheetN.xml` pour les cellules en chaîne en ligne.
  - `it('exports one sheet per level and team with the canevas layout')` : 2 doctorants EAD 1 en D1 et 1 en D3 donnent les feuilles `D1 - EAD 1` et `D3 - EAD 1`. Dans D1 :
    - A4 vaut « LISTE DES ÉTUDIANTS AU TITRE DE L'ANNEE 2025-2026 » ;
    - C12 vaut « S11 et S12 » ;
    - B14 vaut « NOM » et T14 « ADRESSE MAIL » ;
    - en ligne 16 : B16 est le nom, M16 « N (Nouveau) », N16 « NON », H16 la date au format `25/02/2009`.
  - `it('exports an empty year as a single sheet')` : une feuille « Aucun doctorant ».
  - `it('leaves candidates out')`.
  - `it('forbids the export to a student and to a team member')` : `assertForbidden`.
  - `it('saves the Ministry settings')` : un PUT des réglages avec `ministere_domaine`, puis l'export l'écrit en C8.
- [ ] **Step 2 :** lancer. Attendu : FAIL.
- [ ] **Step 3 :** implémenter.
  - Feuilles triées par sigle puis niveau, lignes triées par nom puis prénoms.
  - Valeurs : semestre `D1 => 'S11 et S12'`, `D2 => 'S13 et S14'`, `D3 => 'S15 et S16'` ; le taux est exporté en fraction (`taux / 100`) ; CIN et téléphone en texte.
  - Le parcours est le nom de l'équipe.
  - La ligne 15 recopie les codes du canevas (C15 `[ 1 ]` ... U15 `[ 14 ] Unicité à respecter`, F15 `Complement Nom`).
  - Nom du fichier : `liste-ministere-{libelle}.xlsx`.
  - `ecrire()` existant délègue à `ecrireClasseur()`, et son comportement ne change pas : relancer les tests d'export existants.
- [ ] **Step 4 :** relancer. Attendu : PASS, puis tous les tests d'export au vert.

### Task 4 : Interface

**Files :**
- Modify : `frontend/app/types/index.ts`, `frontend/app/components/AssistantDoctorant.vue`, `frontend/app/components/DialogueInscription.vue`, `frontend/app/components/FicheDoctorant.vue`, `frontend/app/pages/parametres.vue`, `frontend/app/pages/doctorants/index.vue`
- Create : `frontend/app/components/DialogueListeMinistere.vue`

- [ ] **Step 1 :** ajouter les types : `Doctorant` reçoit les 8 champs, `Inscription` reçoit `code_redoublement` et son libellé.
- [ ] **Step 2 :** formulaire.
  - Étape Identité : nom de la mère ; date et lieu de délivrance à côté de la CIN ; groupe « Baccalauréat » avec l'année (nombre) et la série (champ libre avec suggestions D, A1, A2, C, S, L, OSE, Technique).
  - Étape Inscription ou Suivi : taux, date de demande et référence, affichés si « Boursier » est coché.
  - Les données passent dans `vide()` et `depuisDossier()`.
- [ ] **Step 3 :** `DialogueInscription` reçoit une liste « Code de redoublement » (vide, N, R, T+) ; la fiche affiche les nouveaux champs dans la carte d'identité et le code dans la ligne de l'inscription.
- [ ] **Step 4 :** Paramètres > Application reçoit une section « Liste du Ministère » avec 4 champs ; le menu Exporter des doctorants reçoit « Liste du Ministère », qui ouvre `DialogueListeMinistere` (année, l'année en cours par défaut) et télécharge.
- [ ] **Step 5 :** `npx nuxi typecheck` sans erreur, puis vérification dans le navigateur à 1440 et 390 px (formulaire, fiche, paramètres, export), sans erreur console.

### Task 5 : Données locales et vérification finale

- [ ] **Step 1 :** dans le script de conversion du canevas (hors dépôt, scratchpad), ajouter au CSV de création les colonnes mère, délivrance, lieu, bac, série, code, taux. Produire aussi un CSV « Compléter » (e-mail et ces colonnes).
- [ ] **Step 2 :** en local, lancer l'import « Compléter » : vérification d'abord, puis application. Contrôler le nombre de dossiers complétés.
- [ ] **Step 3 :** télécharger la liste du Ministère 2025-2026 et l'ouvrir avec openpyxl : feuilles, en-têtes et quelques lignes comparées au canevas.
- [ ] **Step 4 :** lancer la suite complète, `pint --dirty` et le typecheck.
