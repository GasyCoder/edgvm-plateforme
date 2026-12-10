# Évaluation des candidats, plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** fiches d'évaluation de candidature à imprimer pour le jury, et suivi des décisions dans « Évaluations ».
**Spec:** `docs/superpowers/specs/2026-12-10-evaluation-candidats-design.md`

## Global Constraints
- Français, sans tiret cadratin ni demi-cadratin ; pas de nouvelle dépendance ; scolarité seule (refus testés).

## Review Focus
- Séance qui n'est pas une présentation : 422 pour les fiches.
- Séance future ou annulée : absente du suivi.
- « Informer » un admis : 422 ; un ajourné déjà informé : 422.
- La fiche vierge n'a ni numéro, ni QR code, ni signature.

### Task 1: Fiches vierges de candidature (A)
Files: `app/Support/FichesCandidature.php`, `GenerateurPdfActes` (mode vierge), vue `actes/document`, `CandidatController@fiches`, `routes/web.php`, tests `CandidatsTest`.

### Task 2: Suivi des candidatures (B, serveur)
Files: `EvaluationController@candidatures`, `CandidatController@informer`, compteurs et compte, routes, tests `EvaluationsTest`.

### Task 3: Interface
Bouton « Fiches d'évaluation » sur une séance de présentation ; onglet « Candidatures » dans « Évaluations » ; pastille.

### Task 4: Mise en production
