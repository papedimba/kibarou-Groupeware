# Lot 6b — Projets : plan

Conception : `docs/superpowers/specs/2026-12-06-projets-6b-design.md` (approuvée avec les 4 choix proposés).

## Décisions d'implémentation
- Le chef de projet est toujours aussi une ligne de `project_members` (une seule règle de lecture : être membre).
- Lecture d'une tâche (lot 6a) élargie : membre du projet de la tâche, ou permission `projects.view_all` (lecture). Modification élargie : chef du projet de la tâche (y compris changer le responsable).
- Tâche rattachée à un projet : seulement un projet dont on est membre, non terminé ; jalon du même projet. Responsable non membre → ajouté comme membre (journal du projet).
- Avancement calculé en SQL (tâches non supprimées) ; jalon « atteint » marqué par le chef de projet (pas automatique : un jalon peut ne pas avoir de tâche).
- Rappel de jalon la veille, à partir de 7 h locales, une fois (`reminded_on`), par `cron:run`.

## Tâches
1. Migration 0014 (tables, colonnes `tasks.project_id`/`milestone_id`, permissions, module, types de notification) + `ProjectService` + tests de service (TDD).
2. Intégration tâches : visibilité/modification élargies, champs Projet/Jalon, auto-ajout de membre, filtre Projet du menu Tâches ; tests.
3. Pages : `ProjectController`, vues (liste, projet avec onglets, formulaire, jalons, membres), menu ; tests de pages.
4. CRON (rappel de jalon), Playwright `tests/e2e/projects.js`, documentation (PLAN.md, ADMINISTRATION.md).
5. Relecture indépendante, une passe de corrections, livraison (zip + `7-maj-projets.sql`).
