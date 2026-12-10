# Documents remis à l'admission, plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** fiche d'évaluation de candidature délivrée à l'admission, et documents de l'École joints à l'e-mail d'admission et téléchargeables.

**Architecture:** `AdmettreCandidat` délivre aussi `fiche-evaluation-candidature` ; `AdmissionPrononcee` joint actes et documents ; modèle `DocumentEcole` + `DocumentEcoleController` + `DocumentEcolePolicy` ; composants Nuxt `DocumentsEcole.vue` (Paramètres) et `DocumentsEcoleDoctorant.vue` (espace du doctorant).

**Tech Stack:** Laravel 13, Pest, Nuxt 4.

**Spec:** `docs/superpowers/specs/2026-12-10-documents-admission-design.md`

## Global Constraints

- Français, sans tiret cadratin ni demi-cadratin. Pas de nouvelle dépendance. `php artisan make:*`.
- Scolarité seule pour gérer ; refus testés (doctorant, membre). Fichiers sur le disque privé `local`.

## Review Focus

- Admission sans jury : l'attestation part quand même, sans fiche.
- Document non visible : un doctorant ne peut pas le télécharger (403).
- Suppression d'un document : le fichier disparaît du disque.
- Pièces jointes d'admission : seulement les documents cochés.

---

### Task 1: Fiche d'évaluation de candidature à l'admission
Files: migration `reactiver_fiche_evaluation_candidature`, `app/Actions/AdmettreCandidat.php`, `app/Notifications/AdmissionPrononcee.php`, `tests/Feature/CandidatsTest.php`.
- [ ] Test : admission avec jury de 2 personnes et observation : 2 actes (admission, fiche) ; champs de la fiche ; e-mail avec 2 pièces jointes. Sans jury : 1 acte.
- [ ] Implémentation, commit.

### Task 2: Documents de l'École (serveur)
Files: migration `create_documents_ecole_table`, `app/Models/DocumentEcole.php`, `app/Policies/DocumentEcolePolicy.php`, `app/Http/Requests/DocumentEcoleRequest.php`, `app/Http/Controllers/Api/DocumentEcoleController.php`, `app/Http/Resources/DocumentEcoleResource.php`, `routes/api.php`, `routes/web.php`, `AdmissionPrononcee`, `tests/Feature/DocumentsEcoleTest.php`.
Produces: `GET/POST /api/documents-ecole`, `PUT/DELETE /api/documents-ecole/{document}`, `GET /telechargements/documents-ecole/{document}` (`documents-ecole.*`).
- [ ] Tests : ajout, modification, suppression (fichier effacé) ; liste filtrée pour un doctorant ; téléchargement refusé si non visible ; refus pour doctorant et membre ; fichier invalide ; pièces jointes d'admission = documents cochés.
- [ ] Implémentation, commit.

### Task 3: Interface
Files: `frontend/app/components/DocumentsEcole.vue`, `frontend/app/components/DocumentsEcoleDoctorant.vue`, `frontend/app/pages/parametres.vue`, `frontend/app/components/FicheDoctorant.vue`, `frontend/app/types/index.ts`.
- [ ] Onglet « Documents » des Paramètres ; carte dans l'espace du doctorant ; typecheck ; essai navigateur ; commit.

### Task 4: Mise en production
- [ ] Suite complète, sauvegarde, déploiement, vérification.
