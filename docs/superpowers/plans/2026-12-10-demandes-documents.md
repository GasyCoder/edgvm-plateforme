# Demandes de documents, plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** le doctorant demande un document (PDF ou original papier tamponné) et suit sa demande ; la scolarité la traite.

**Architecture:** enums `FormatDemande`, `StatutDemande` ; modèle `DemandeDocument` ; `DemandeDocumentController` (catalogue, liste, compte, création, annulation, délivrer, prête, remise, refuser) ; `DemandeDocumentPolicy` ; notifications `DemandeDocumentTraitee` (doctorant) et `NouvelleDemandeDocument` (scolarité) ; `DelivrerActe` satisfait les demandes PDF ; Nuxt `DemandesDocumentsDoctorant.vue`, page `demandes.vue`, pastille du menu.

**Spec:** `docs/superpowers/specs/2026-12-10-demandes-documents-design.md`

## Global Constraints

- Français, sans tiret cadratin ni demi-cadratin ; pas de nouvelle dépendance ; `php artisan make:*`.
- Un doctorant ne voit jamais la demande d'un autre (test) ; un membre d'équipe n'a pas accès (test).

## Review Focus

- Demande d'un autre doctorant : 403 en lecture et en annulation.
- Transitions interdites (remise sans « prête », prête sur une demande PDF, refus d'une demande déjà remise) : 422.
- Délivrance d'un acte : satisfait seulement les demandes PDF ouvertes du même modèle et du même doctorant.
- Doublon : une seule demande ouverte par modèle et format.
- Acte déjà délivré : pas de demande PDF, lien direct.

---

### Task 1: Demandes côté doctorant (serveur)
Routes `demandes-documents.catalogue|index|compte|store|annuler`. Tests : catalogue (déjà délivré), création papier et PDF, doublon 422, « Autre document », annulation, accès (autre doctorant, membre), liste filtrée.

### Task 2: Traitement par la scolarité (serveur)
Routes `demandes-documents.delivrer|prete|remise|refuser`, satisfaction automatique dans `DelivrerActe`, notifications. Tests : chaque transition et ses refus, délivrance directe et champ obligatoire, satisfaction automatique, notifications, accès.

### Task 3: Interface
Carte « Mes demandes » et dialogue dans l'espace du doctorant ; page « Demandes » (onglets, actions) ; pastille. Typecheck, essai navigateur.

### Task 4: Mise en production
Suite complète, sauvegarde, déploiement, vérification.
