# Lot 6b — Projets : conception

Statut : approuvé le 06/12/2026 avec les 4 choix proposés.
Références : PLAN.md (lot 6) ; tâches (lot 6a, `docs/superpowers/specs/2026-12-06-taches-6a-design.md`) ; rôles et permissions (lot 1) ; notifications (lots 3, 3b) ; module `projects` déjà déclaré (désactivé) en base.

## 1. Intention

Regrouper les tâches d'un chantier ou d'un dossier sous un projet, pour que l'équipe voie d'un coup d'œil où il en est (jalons, retards, avancement) sans tableau Excel à tenir à côté. Le projet ne remplace pas la tâche : c'est un classeur de tâches avec des dates repères.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Projet : nom, code facultatif (ex. n° de chantier), description, client et lieu facultatifs, dates de début et de fin prévues, état (**en préparation**, **en cours**, **en pause**, **terminé**), **chef de projet** (une personne), **membres**.
- Jalons : intitulé, date prévue, atteint ou non (date d'atteinte) ; une tâche peut être rattachée à un jalon.
- Une tâche peut être rattachée à un projet (formulaire de tâche : « Projet » puis « Jalon ») ; création d'une tâche directement depuis la page du projet.
- **Avancement** calculé, jamais saisi : tâches terminées / tâches du projet (pour le projet et pour chaque jalon) ; jalons en retard (date passée, non atteint) et tâches en retard mis en évidence.
- Menu **Projets** : mes projets (chef ou membre), projets terminés ; page projet avec **Vue d'ensemble** (avancement, prochains jalons, tâches en retard, membres), **Tâches** (même liste/Kanban que le lot 6a, filtrée sur le projet, avec filtre par responsable et par jalon), **Jalons**.
- Notifications : ajout à un projet (alerte + email en récapitulatif) ; jalon atteint → membres (alerte seule) ; rappel au chef de projet la veille d'un jalon non atteint (alerte seule). Jamais la description.
- Historique : création, changement d'état, de chef de projet, de dates, membres ajoutés/retirés, jalons (journal du projet, même principe que l'historique des tâches).

**Non-objectifs (6b)** : diagramme de Gantt, budget et coûts, temps passé, dépendances entre tâches, modèles de projet, documents du projet (lot 7), espace client, salon de messagerie automatique par projet, import/export.

**Anti-objectifs**
- Une personne qui voit un projet (ou ses tâches) sans y avoir droit.
- Un avancement saisi à la main qui contredit l'état réel des tâches.
- Une tâche rattachée à un projet dont son responsable ne peut pas ouvrir la page.

## 3. Contraintes

Celles des lots précédents : mutualisé Likuid, PHP natif, `cron:run` toutes les 5 minutes, CSP stricte, fonctionne sans JavaScript, WCAG AA, cibles 44 px, ~50 utilisateurs, échéances en dates locales.

## 4. Choix à valider

| # | Question | Proposé | Alternative |
|---|---|---|---|
| 1 | **Qui crée un projet ?** | Permission `projects.create` : administrateur, directeur, chef de service | Tout le monde (comme les tâches) |
| 2 | **Qui voit un projet ?** | Chef de projet et membres ; plus une permission `projects.view_all` (lecture de tous les projets) donnée au directeur et à l'administrateur | Membres seulement, direction comprise |
| 3 | **Que voit un membre ?** | Toutes les tâches du projet (lecture + commentaire) ; il ne modifie que les siennes (règles du lot 6a) ; le chef de projet modifie toutes les tâches du projet (y compris changer le responsable) | Un membre ne voit que ses tâches et celles qui lui sont partagées |
| 4 | **Tâche confiée à un non-membre** | Il devient membre automatiquement (noté au journal du projet) | Refus : choisir d'abord parmi les membres |

## 5. Conception

### 5.1 Données (migration 0014)

- `projects` : `id`, `name` VARCHAR(150), `code` VARCHAR(30) NULL (unique s'il est renseigné), `description` TEXT NULL, `client` VARCHAR(150) NULL, `location` VARCHAR(150) NULL, `status` ENUM('preparing','active','paused','done'), `lead_id` (FK users), `start_date`/`end_date` DATE NULL, `created_by`, `done_at`, `deleted_at`, `created_at`, `updated_at`.
- `project_members` : (`project_id`, `user_id`) PK, `added_by`, `added_at`.
- `project_milestones` : `id`, `project_id`, `title` VARCHAR(150), `due_date` DATE, `reached_at` DATETIME NULL, `reminded_on` DATE NULL, `position`.
- `project_history` : même forme que `task_history`.
- `tasks` : + `project_id` NULL (FK), + `milestone_id` NULL (FK SET NULL) ; index (`project_id`, `status`).
- Permissions `projects.create`, `projects.view_all` ; module `projects` activé ; types de notification `project.added`, `project.milestone`, `project.milestone_due`.

### 5.2 Règles

- **Qui voit** : selon le choix 2 ; contrôle côté serveur sur chaque page, action et liste ; 404 sinon. Une tâche d'un projet est visible par les membres du projet en plus des règles du lot 6a (choix 3).
- **Qui modifie le projet** : le chef de projet (infos, état, membres, jalons) ; le créateur et l'administrateur peuvent changer de chef de projet ; suppression (logique) par le chef de projet ou un administrateur, journalisée à l'audit, seulement s'il n'a plus de tâche ouverte.
- **Avancement** : tâches non supprimées du projet ; un projet sans tâche affiche « pas encore de tâche » plutôt que 0 %.
- **Projet terminé** : lecture seule (plus de nouvelle tâche ni de jalon) ; rouvrable par le chef de projet.
- **Retirer un membre** : impossible s'il est responsable d'une tâche ouverte du projet (message qui les liste).

### 5.3 Interface

- Menu **Projets** (`/projects`) : cartes avec nom, code, chef de projet, barre d'avancement, prochain jalon, nombre de tâches en retard ; bouton « Nouveau projet » selon le choix 1.
- Page projet : en-tête (nom, état, dates, chef), onglets Vue d'ensemble / Tâches / Jalons ; « Nouvelle tâche » pré-remplit le projet.
- Tâches (lot 6a) : la carte affiche le code ou le nom du projet ; filtre « Projet » dans le menu Tâches.
- Accueil : rien de nouveau (l'encart « Mes tâches » suffit).

## 6. Tests attendus

- Non-autorisé → 404 sur projet, liste, tâches du projet ; lecture élargie selon `projects.view_all`.
- Avancement exact (projet et jalon) après création, fin, suppression et déplacement de tâches.
- Membre auto-ajouté (choix 4), retrait refusé s'il a des tâches ouvertes ; chef de projet modifie toute tâche du projet.
- Notifications : bons destinataires, jamais soi-même, sans description ; rappel de jalon une seule fois.
- Parcours Playwright ordinateur et téléphone : créer un projet, ajouter membres et jalon, créer une tâche depuis le projet, la terminer, voir l'avancement bouger, atteindre le jalon.

## 7. Laissé au constructeur

Disposition, libellés exacts, couleurs des états, ordre des jalons (par date, sans tri manuel).
