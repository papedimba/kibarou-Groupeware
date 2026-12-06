# Lot 6a — Tâches : plan d'implémentation

**Goal :** tâches confiées et suivies (liste, Kanban, commentaires avec pièces jointes, historique, rappels) ; les actions de réunion deviennent des tâches.

**Architecture :** module `app/Modules/Tasks/` : `TaskService` (droits, règles, historique, notifications, rappels) et `TaskController` ; `App::tasks()` ; vues `app/Views/tasks/` ; `public/assets/js/tasks.js` (glisser-déposer du Kanban) ; migration `0013`.

**Spec :** `docs/superpowers/specs/2026-12-06-taches-6a-design.md` (approuvée le 06/12/2026 avec les deux choix proposés : le responsable hiérarchique voit son équipe ; on confie à n'importe quel collègue).

## Décisions d'implémentation

- Pièces jointes : table `task_attachments` ; contrôle et réduction des fichiers repris de la messagerie (`ChatAttachmentService::process`, dossier `tasks/`) ; envoi avec le commentaire (formulaire classique, 5 fichiers au plus).
- Lien réunion → tâche : `tasks.meeting_action_id` (unique, la conversion des actions existantes tient en une requête). L'état de l'action est recopié dans la même transaction que celui de la tâche (une seule écriture, pas de divergence possible).
- Kanban : cartes triées par échéance puis priorité dans chaque colonne (pas d'ordre manuel : rien à conserver ni à resynchroniser). Glisser-déposer par évènements pointeur (souris et doigt, poignée dédiée) ; menu « Déplacer vers » sans JavaScript.
- Rappel d'échéance : `cron:run`, à partir de 7 h locales.

## Tâches

- [ ] 1. Migration 0013, types de notification (`task.*`, retrait de `meeting.action`), permission, `App::tasks()`, pièces jointes généralisées.
- [ ] 2. `TaskService` + tests (visibilité, droits, historique, notifications, rappel, commentaires, pièces jointes).
- [ ] 3. Réunions : tâche créée/mise à jour à la diffusion, état partagé, conversion des actions existantes, « Mes actions » → « Mes tâches » + tests.
- [ ] 4. Routes, contrôleur, vues (onglets, liste, Kanban, tâche, formulaire), menu, accueil, glisser-déposer + tests de pages.
- [ ] 5. Playwright (ordinateur, téléphone), documentation, revue finale indépendante, corrections, livraison.
