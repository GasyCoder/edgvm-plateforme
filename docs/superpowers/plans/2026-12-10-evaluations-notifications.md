# Évaluations : suivi et notification des résultats, plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** page « Évaluations » listant les PV saisis, et envoi du résultat au doctorant (cloche et e-mail, PV joint), directeur en copie au choix.

**Architecture:** colonnes de suivi sur `proces_verbaux`, `EvaluationController` (liste, destinataires, envoi), `App\Support\DirecteurThese` (recherche du directeur dans les membres d'équipe), notifications `ResultatEvaluation` (doctorant, `NotificationPlateforme`) et `ResultatEvaluationDirecteur` (e-mail, cloche si compte), page Nuxt `evaluations.vue` et `DialogueNotifierEvaluations.vue`.

**Tech Stack:** Laravel 13, Pest, Nuxt 4, shadcn-vue.

**Spec:** `docs/superpowers/specs/2026-12-10-evaluations-notifications-design.md`

## Global Constraints

- Textes en français, sans tiret cadratin ni demi-cadratin.
- Accès `super_admin` seulement ; chaque route testée avec un doctorant et un membre d'équipe refusés (403).
- Pas de nouvelle dépendance. Fichiers créés avec `php artisan make:*`.
- `vendor/bin/pint --dirty`, toute la suite, `npx nuxi typecheck`.

## Review Focus

- Un PV modifié après envoi doit revenir dans « À notifier » ; un envoi le remet dans « Notifiés ».
- Copie au directeur demandée sans e-mail connu : refus 422, rien n'est envoyé ni marqué.
- Le PDF joint au doctorant ne contient jamais les remarques réservées à l'École.
- Directeur introuvable par nom à cause des titres (« Professeur Tit », « Docteur HDR »).
- Doctorant sans compte actif : cloche seulement, l'envoi reste marqué.

---

### Task 1: Suivi des PV et liste des évaluations

**Files:** migration `ajouter_suivi_resultat_aux_proces_verbaux`, `app/Models/ProcesVerbal.php`, `app/Http/Controllers/Api/EvaluationController.php`, `app/Http/Resources/EvaluationResource.php`, `routes/api.php`, `tests/Feature/EvaluationsTest.php`.

**Produces:** `GET /api/evaluations` (`evaluations.index`) : `{ data: [Evaluation], meta, compteurs: { a_notifier, notifies, suites } }`, query `onglet` (`a_notifier` par défaut, `notifies`, `suites`), `recherche`, `equipe` (id), `niveau`, `avis`, `admis` (`oui`, `non`, `aucun`), `page`.
Evaluation : `id`, `doctorant { id (uuid), nom_complet, matricule, equipe }`, `niveau`, `est_derogation`, `evalue_le`, `seance` (intitulé ou null), `avis_comite`, `avis_comite_libelle`, `admis`, `credits_accordes`, `rappels`, `inscription_suivante { annee, niveau, statut_libelle } | null`, `notifie_le`, `directeur_en_copie`, `a_renvoyer`, `directeur` (nom texte), `pdf_url`.
`ProcesVerbal::inscriptionSuivante(): ?Inscription` (inscription de l'année suivant l'inscription évaluée).

- [ ] Tests : liste par onglet et compteurs ; PV modifié après envoi revient « À notifier » ; filtres (recherche, niveau, avis, admis) ; 403 doctorant et membre.
- [ ] Implémentation, tests verts, commit.

### Task 2: Destinataires et directeur de thèse

**Files:** `app/Support/DirecteurThese.php`, `EvaluationController@destinataires`, `tests/Feature/EvaluationsTest.php`.

**Produces:** `DirecteurThese::sansTitre(string): string`, `DirecteurThese::decouper(string): array{titre: ?string, nom: string}`, `DirecteurThese::trouver(?string): ?MembreEquipe`.
`GET /api/evaluations/destinataires?ids[]=` (`evaluations.destinataires`) : `{ data: [{ id, doctorant, email, compte_actif, directeur, directeur_email }] }`.

- [ ] Tests : « Professeur Tit RASOANANDRASANA Emilienne » trouve le membre « RASOANANDRASANA Emilienne » (titre Pr) ; directeur inconnu donne null ; 403.
- [ ] Implémentation, tests verts, commit.

### Task 3: Envoi du résultat

**Files:** `app/Notifications/ResultatEvaluation.php`, `app/Notifications/ResultatEvaluationDirecteur.php`, `app/Http/Requests/NotifierEvaluationsRequest.php`, `EvaluationController@notifier`, tests.

**Produces:** `POST /api/evaluations/notifier` (`evaluations.notifier`) body `ids[]`, `directeur_en_copie` (bool), `message` (≤ 1000), `emails_directeurs` (`{ "<nom du directeur>": "email" }`). Réponse `{ message, envoyes, directeurs }`.

- [ ] Tests : doctorant notifié (cloche + mail), PDF joint sans remarques École, PV marqué (date, auteur, copie) ; copie avec directeur connu ; e-mail saisi crée le membre et le notifie ; copie sans e-mail : 422 et rien d'envoyé ; admis : inscription suivante et frais dans le message ; 403 ; ids invalides 422.
- [ ] Implémentation, tests verts, commit.

### Task 4: Interface

**Files:** `frontend/app/pages/evaluations.vue`, `frontend/app/components/DialogueNotifierEvaluations.vue`, `frontend/app/types/index.ts`, `frontend/app/composables/useNavigation.ts`.

- [ ] Page : onglets avec compteurs, filtres dans l'adresse, sélection, ligne par PV (doctorant, niveau, équipe, date, avis, admis, inscription suivante, notifié le), liens PV et dossier, bouton « Notifier » par ligne et pour la sélection.
- [ ] Dialogue : destinataires, case directeur en copie, e-mails manquants à saisir, message facultatif.
- [ ] Menu « Évaluations » (section Communication, scolarité).
- [ ] Typecheck, essai navigateur 1440 et 390 px, commit.

### Task 5: Mise en production

- [ ] Suite complète, sauvegarde de la base, `scripts/deployer.sh`, vérification en ligne.
