# Anomalies des dossiers : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** détecter en permanence les problèmes des dossiers doctorants (saisie, import, nuit), les lister sur une page « Anomalies » et les régler sur place (réparation automatique, choix guidé, fusion simple), avec une trace.

**Architecture:** table `anomalies` tenue à jour par un service `ControleAnomalies` qui exécute des classes de contrôle par dossier ; les anomalies d'import sont créées par l'import « Compléter ». Réparations et fusion passent par des actions dédiées, exposées par un contrôleur réservé à `super_admin`. Interface Nuxt : page `/anomalies`, pastille du menu, bloc sur la fiche, dialogue de fusion.

**Tech Stack:** Laravel 13, Pest, Nuxt 4 SPA, shadcn-vue, Tailwind v4.

**Spec:** `docs/superpowers/specs/2026-12-10-anomalies-dossiers-design.md`

## Global Constraints

- Nommage métier en français ; enums `TitleCase` avec valeurs `snake_case` ; Form Requests, API Resources, Policy.
- Aucune nouvelle dépendance Composer ou npm.
- Textes affichés en français, courts, sans tiret cadratin ni demi-cadratin.
- Tout réservé à `super_admin` : un test « refusé » pour `membre_ead` et `doctorant` sur chaque route.
- Pas de commit sans demande de l'utilisateur (règle du dépôt) : les étapes « commit » sont regroupées à la fin, sur demande.
- Les tests tournent sur la base en mémoire (`phpunit.xml`).

## Review Focus

1. Une anomalie ignorée qui est détectée à nouveau doit rester ignorée (même `cle`) : test dans la tâche 2.
2. Un import de 200 lignes ne doit pas lancer 200 recontrôles complets avec recherche de doublons sur toute la base à chaque ligne : contrôle suspendu pendant l'import, test dans la tâche 3.
3. La fusion d'un dossier dont l'e-mail est gardé ne doit pas violer l'unicité de `users.email` : test dans la tâche 5.
4. Les deux dossiers d'un doublon ne produisent qu'une anomalie, même contrôlés l'un après l'autre : test dans la tâche 2.
5. Après une fusion, l'anomalie de doublon et les anomalies du dossier absorbé disparaissent (pas de lien mort) : test dans la tâche 5.

---

### Task 1: Données (table, enums, modèle, policy)

**Files:**
- Create: `backend/database/migrations/2026_12_10_*_create_anomalies_table.php`, `backend/app/Enums/TypeAnomalie.php`, `backend/app/Enums/StatutAnomalie.php`, `backend/app/Models/Anomalie.php`, `backend/database/factories/AnomalieFactory.php`, `backend/app/Policies/AnomaliePolicy.php`
- Modify: `backend/app/Models/Doctorant.php` (relation `anomalies()`)

**Interfaces:**
- Produces: colonnes de la spec (`type`, `doctorant_id`, `doctorant_lie_id`, `cle` unique, `details` json, `origine` `controle|import`, `statut`, `motif`, `action`, `avant` json, `traitee_par` FK users nullOnDelete, `traitee_le`, `detectee_le`).
- `TypeAnomalie` : `ValeurTableur`, `MiseEnForme`, `TypeInscription`, `PrenomManquant`, `TheseIncomplete`, `DoublonProbable`, `DerogationProbable`, `EcartImport`, `CarteEnDoubleImport`, `IntrouvableImport` ; méthodes `libelle(): string`, `estAutomatique(): bool` (3 premiers), `estImport(): bool` (3 derniers).
- `StatutAnomalie` : `ATraiter = 'a_traiter'`, `Ignoree = 'ignoree'`, `Reparee = 'reparee'`.
- `Anomalie` : relations `doctorant()`, `doctorantLie()`, `traiteePar()` ; scope `aTraiter()` ; `marquerTraitee(string $action, ?User $par, array $avant = []): void`.
- `AnomaliePolicy::gerer(User $user): bool` = `estSuperAdmin()`.

- [ ] Créer avec `php artisan make:model Anomalie -mf`, `make:enum`, `make:policy` ; FK `doctorant_id` et `doctorant_lie_id` en `cascadeOnDelete`.
- [ ] `php artisan migrate` puis tâche 2 pour les tests.

### Task 2: Contrôles et service

**Files:**
- Create: `backend/app/Anomalies/Controle.php` (interface), `backend/app/Anomalies/AnomalieDetectee.php` (valeur), `backend/app/Anomalies/Controles/{ValeurTableur,MiseEnForme,TypeInscription,PrenomManquant,TheseIncomplete,DoublonProbable,DerogationProbable}.php`, `backend/app/Anomalies/ControleAnomalies.php`
- Test: `backend/tests/Feature/AnomaliesControlesTest.php`

**Interfaces:**
- `interface Controle { /** @return array<int, AnomalieDetectee> */ public function detecter(Doctorant $doctorant): array; }`
- `final readonly class AnomalieDetectee { __construct(public TypeAnomalie $type, public string $cle, public array $details = [], public ?int $doctorantLieId = null, public ?int $doctorantId = null) }` (`doctorantId` pour réordonner une paire de doublon).
- `ControleAnomalies::controler(Doctorant $doctorant): void`, `controlerTout(): int` (nombre de dossiers), `static suspendre(callable $traitement): mixed`, `static estSuspendu(): bool`.
- Clés : `"{type}:{doctorant_id}:{champ}"`, doublon `"doublon_probable:{min}:{max}"`, inscription `"type_inscription:{inscription_id}"`.
- Règles fixées par la spec : erreurs Excel `#REF!`, `#N/A`, `#VALUE!`, `#DIV/0!`, `#NAME?`, `#NUM!`, `#NULL!` ; champs texte contrôlés : nom, prenoms, lieu_naissance, nationalite, numero_piece, adresse, sujet_these, directeur_these, co_directeur, co_encadrant ; mise en forme sur nom, prenoms, sujet_these, directeur_these, co_directeur, co_encadrant ; doublon = même `numero_piece` (non vide), ou même téléphone du compte, ou même `date_naissance` et nom normalisé (ASCII majuscules sans espaces) égal ou distance de Levenshtein ≤ 2 ; dérogation = inscription courante D3 non dérogation et première année (plus ancienne inscription, sinon matricule `^\d+-(\d{2})$` → rentrée 20AA-1) dont la rentrée est antérieure de plus de 3 ans à celle de l'année courante.
- `controler()` : crée les anomalies absentes (statut `a_traiter`), rouvre une `reparee` détectée de nouveau, ne touche jamais une `ignoree`, passe à `reparee` (action `disparue`) les anomalies d'origine `controle` du dossier (en `doctorant_id` ou `doctorant_lie_id`) non redétectées.

- [ ] Tests (un `it` par cas, noms en anglais comme le reste du dépôt) :
  - `detects a spreadsheet error value and stops reporting it once fixed` : prénoms `#REF!` → 1 anomalie `valeur_tableur`, `details.champ = prenoms` ; après `update(['prenoms' => 'Jean'])` et `controler()`, statut `reparee`, action `disparue`.
  - `detects extra spaces and a lower case name`, `detects a D2 inscription marked as first enrolment`, `detects a missing first name`, `detects an active student without subject or director but not a candidate`.
  - `reports a probable duplicate once per pair` : deux dossiers même CIN → contrôler l'un puis l'autre → 1 seule anomalie, `doctorant_id` = plus petit id.
  - `does not flag different people born the same day`.
  - `flags a probable derogation from the card number year` : matricule `025-18`, D3 en 2025-2026 → anomalie ; matricule `250-25` → rien.
  - `never reopens an ignored anomaly` : statut forcé `ignoree` → `controler()` → toujours `ignoree`, pas de nouvelle ligne.
  - `checks every file at night` : `php artisan anomalies:controler` (tâche 3) → compte affiché.
- [ ] Implémenter, `php artisan test --compact tests/Feature/AnomaliesControlesTest.php` vert.

### Task 3: Déclencheurs (saisie, import, nuit)

**Files:**
- Modify: `backend/app/Models/Doctorant.php`, `backend/app/Models/Inscription.php`, `backend/app/Models/User.php` (événement `saved` → `ControleAnomalies` après commit si non suspendu), `backend/app/Http/Controllers/Api/ImportExportDoctorantsController.php`, `backend/app/Actions/AnalyserMiseAJourDoctorants.php`, `backend/routes/console.php`
- Create: `backend/app/Console/Commands/ControlerAnomalies.php` (`anomalies:controler`)
- Test: `backend/tests/Feature/AnomaliesDeclencheursTest.php`, compléter `ImportExportDoctorantsTest.php`

**Interfaces:**
- Import (création et « Compléter ») exécuté dans `ControleAnomalies::suspendre()`, puis `controler()` sur chaque dossier créé ou complété ; la réponse d'import ajoute `anomalies` (nombre d'anomalies `a_traiter` créées par cet import, entier).
- `AnalyserMiseAJourDoctorants` : matricule en double dans le fichier → la ligne reste valide, sans matricule, et `details.cartes_en_double[]` ; ligne sans dossier → plus dans `erreurs` du rapport mais dans `introuvables` ; méthode `enregistrer(array $valides, array $introuvables, string $fichier): int` crée `ecart_import` (nom/prénoms du fichier différents après normalisation ASCII majuscules), `carte_en_double_import` (clé `carte_en_double_import:{matricule}`, `details.candidats` = ids et libellés), `introuvable_import` (clé `introuvable_import:` + sha1 de la ligne, `details.ligne` = valeurs).
- Planification : `Schedule::command('anomalies:controler')->dailyAt('02:00')->withoutOverlapping();`

- [ ] Tests : `checks a file when it is saved` (prénoms `#N/A` via `PUT doctorants.update` → anomalie) ; `does not check each line during an import but checks the imported files at the end` (compter les appels via un contrôle espion ou vérifier qu'une anomalie existe après import et que `ControleAnomalies::estSuspendu()` est vrai pendant) ; `records name differences, duplicated cards and unknown lines of an update file` (CSV : écart Forent/Florent, 149-23 deux fois, une ligne inconnue → 3 types d'anomalies, lignes 149-23 appliquées sans matricule) ; adapter le test existant de la carte en double et de la ligne inconnue de `ImportExportDoctorantsTest`.
- [ ] Implémenter, tests verts.

### Task 4: Liste, réparations, choix, mise de côté

**Files:**
- Create: `backend/app/Http/Controllers/Api/AnomalieController.php`, `backend/app/Http/Resources/AnomalieResource.php`, `backend/app/Http/Requests/IgnorerAnomalieRequest.php`, `backend/app/Http/Requests/ChoisirAnomalieRequest.php`, `backend/app/Actions/ReparerAnomalie.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/AnomaliesTest.php`

**Interfaces:**
- Routes (`auth:sanctum`) : `GET /api/anomalies` `anomalies.index` (filtres `statut` défaut `a_traiter`, `type`, `recherche`, `doctorant` uuid ; paginé `{data, meta}`), `GET /api/anomalies/compte` `anomalies.compte` → `{ data: { a_traiter: int, automatiques: int } }`, `POST /api/anomalies/{anomalie}/reparer` `anomalies.reparer`, `POST /api/anomalies/reparer-tout` `anomalies.reparer-tout` → `{ data: { reparees: int } }`, `POST /api/anomalies/{anomalie}/choisir` `anomalies.choisir` (`valeur` : `dossier|fichier` pour un écart, `doctorant` uuid pour une carte), `POST /api/anomalies/{anomalie}/ignorer` `anomalies.ignorer` (`motif` requis, max 500).
- `AnomalieResource` : `id`, `type`, `type_libelle`, `automatique`, `statut`, `origine`, `details`, `motif`, `action`, `doctorant` `{uuid, nom, prenoms, matricule}|null`, `doctorant_lie` idem, `traitee_par` nom, `traitee_le`, `detectee_le`.
- `ReparerAnomalie::__invoke(Anomalie $anomalie, User $par): void` (types automatiques seulement, sinon `ValidationException`) : vider le champ, nettoyer (`trim`, espaces simples, nom en `mb_strtoupper`), passer l'inscription en `reinscription` ; `avant` garde l'ancienne valeur ; action `automatique`.
- Choisir `fichier` sur un écart : met à jour `nom`/`prenoms` et `users.name` ; carte : donne le matricule au dossier choisi s'il est libre, sinon 422.

- [ ] Tests : `lists anomalies to handle with filters`, `counts anomalies for the menu badge`, `repairs an automatic anomaly and keeps the old value`, `refuses to auto repair an anomaly that needs a choice`, `repairs every automatic anomaly at once`, `takes the spelling of the file and renames the account`, `gives a duplicated card to the chosen student`, `ignores an anomaly with a reason only` (sans motif → 422), `forbids team members and students on every anomaly route` (dataset des 6 routes, `assertForbidden`).
- [ ] Implémenter, tests verts.

### Task 5: Fusion simple

**Files:**
- Create: `backend/app/Actions/FusionnerDoctorants.php`, `backend/app/Http/Requests/FusionnerAnomalieRequest.php`
- Modify: `backend/app/Http/Controllers/Api/AnomalieController.php`, `backend/routes/api.php`
- Test: `backend/tests/Feature/FusionDoctorantsTest.php`

**Interfaces:**
- `FusionnerDoctorants::comparer(Doctorant $a, Doctorant $b): array{champs: array<int, array{champ: string, libelle: string, a: ?string, b: ?string}>, gardable: array<int, string>, refus: ?string, connexion_absorbe: array<string, bool>}` ; `gardable` = uuids des dossiers qui peuvent être gardés (l'autre n'a ni paiement ni acte) ; `refus` si les deux ont paiements/actes, ou passages dans une même séance.
- `FusionnerDoctorants::__invoke(Doctorant $garde, Doctorant $absorbe, array $choix, User $par, ?Anomalie $anomalie = null): Doctorant` ; `$choix` = `champ => 'garde'|'absorbe'` pour : nom, prenoms, genre, date_naissance, lieu_naissance, nationalite, numero_piece, adresse, sujet_these, directeur_these, co_directeur, co_encadrant, matricule, email, telephone.
- Routes : `GET /api/anomalies/{anomalie}/fusion` `anomalies.fusion`, `POST /api/anomalies/{anomalie}/fusionner` `anomalies.fusionner` (`garder` uuid, `choix` objet).
- Ordre dans la transaction : déplacer inscriptions des années libres (et leurs frais), supprimer les inscriptions en conflit et leurs frais, déplacer passages, PV (`doctorant_id`), pièces jointes, commission de lecture sans doublon ; noter l'instantané ; supprimer le dossier absorbé puis son compte ; appliquer les choix (e-mail après suppression du compte absorbé) ; anomalie `reparee` action `fusion`.

- [ ] Tests : `merges two files of the same person`, `keeps the e-mail of the absorbed file without breaking uniqueness`, `refuses when both files have payments or acts`, `refuses when both files are in the same session`, `drops the absorbed inscription of a year already held by the kept file`, `resolves the duplicate anomaly and removes the absorbed anomalies`, `forbids the merge to team members and students`.
- [ ] Implémenter, tests verts, puis toute la suite et `vendor/bin/pint --dirty`.

### Task 6: Interface

**Files:**
- Create: `frontend/app/pages/anomalies.vue`, `frontend/app/components/LigneAnomalie.vue`, `frontend/app/components/DialogueFusion.vue`, `frontend/app/components/AnomaliesDossier.vue`, `frontend/app/composables/useAnomalies.ts`
- Modify: `frontend/app/types/index.ts` (`Anomalie`, `TypeAnomalie`), `frontend/app/composables/useNavigation.ts` (lien « Anomalies », icône `TriangleAlert`, section Administration, `badge?: 'anomalies'`), le layout qui affiche le menu (pastille), `frontend/app/components/FicheDoctorant.vue` (bloc en haut), `frontend/app/components/DialogueImport.vue` (« N anomalies détectées » + lien, introuvables comptés).

**Interfaces:**
- `useAnomalies()` → `{ compte: Ref<number>, rafraichir(): Promise<void> }` (état partagé `useState('anomalies-compte')`, rechargé après chaque action et à l'ouverture de l'application pour `super_admin`).
- `LigneAnomalie` props `{ anomalie: Anomalie }`, émet `traitee` ; boutons selon le type : Réparer, Garder / Prendre, Choisir le titulaire, Corriger (lien fiche `?modifier=1` ou fiche), Comparer et fusionner, Créer le dossier (lien `/doctorants/nouveau` prérempli si la page l'accepte, sinon fiche vide), Ignorer (dialogue motif).
- `DialogueFusion` props `{ anomalie: Anomalie }` : deux colonnes, un choix par champ différent, choix du dossier gardé limité à `gardable`, message `refus` sinon, `sm:max-w-5xl`.

- [ ] `npx nuxi typecheck` sans erreur.
- [ ] Navigateur (1440 px et 390 px) : page vide, page avec anomalies locales, réparer, ignorer, fusion d'un doublon fabriqué en local puis supprimé ; console sans erreur.

### Task 7: Vérification finale

- [ ] `php artisan test --compact` (toute la suite) vert, `vendor/bin/pint --dirty`, `npx nuxi typecheck`.
- [ ] `php artisan migrate` puis `php artisan anomalies:controler` sur la base locale ; relire les anomalies trouvées sur les 212 dossiers.
- [ ] Régénérer `data-doctorant-caneva/mise-a-jour-theses-2025-2026.csv` avec les noms et prénoms du fichier source (pour produire les écarts d'orthographe) et les 3 personnes introuvables, puis le repasser en « Compléter ».
- [ ] Commit sur demande de l'utilisateur.
