# Lot 6a — Tâches : conception

Statut : rédigé le 06/12/2026 ; en attente d'approbation.
Références : PLAN.md (lot 6) ; réunions (lot 5b : `meeting_actions.task_id` prévu) ; notifications (lots 3, 3b) ; pièces jointes de la messagerie (lot 4b) ; équipe d'un responsable (lot 2, `PresenceService::team`).

## 1. Découpage du lot 6

Le lot 6 réunit deux sujets de taille comparable à ceux déjà découpés (messagerie 4a-4c, calendrier 5a-5b) :
- **6a Tâches** (ce document) : confier, suivre et terminer un travail ; Kanban ; commentaires et pièces jointes ; historique ; les actions de réunion deviennent des tâches.
- **6b Projets** (conception à part, plus tard) : projets, membres, jalons, progression ; les tâches s'y rattachent.

## 2. Intention

Que chacun sache ce qu'il a à faire et pour quand, et que celui qui confie un travail voie où il en est sans relancer par message. Les actions décidées en réunion ne vivent plus à part : ce sont des tâches comme les autres.

## 3. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Tâche : titre, description, responsable (une personne), échéance facultative, priorité (normale, haute, urgente), état (**à faire**, **en cours**, **en attente**, **terminée**), observateurs (personnes tenues informées).
- Créer une tâche pour soi ou la confier à un collègue ; le créateur ou le responsable la modifie ; le créateur la supprime (journalisé).
- **Mes tâches** : regroupées par échéance (en retard, aujourd'hui, cette semaine, plus tard, sans échéance) ; **Tâches confiées** (celles que j'ai créées pour d'autres) ; **Mon équipe** pour un responsable (tâches des personnes qu'il encadre, même règle d'équipe que la présence).
- **Kanban** (quatre colonnes par état) sur chacune de ces vues : glisser-déposer à la souris et au doigt ; sans JavaScript ou au clavier, un menu « Déplacer vers » sur chaque carte.
- Commentaires avec pièces jointes (mêmes formats et contrôles que la messagerie : photos réduites, PDF, Word, Excel).
- Historique de chaque tâche : création, changement d'état, de responsable, d'échéance, de priorité (qui, quand, avant → après).
- Notifications : tâche confiée (email immédiat + alerte), nouveau commentaire (alerte, email en récapitulatif), tâche terminée → créateur (alerte, récapitulatif), rappel le jour de l'échéance à 7 h (alerte seule).
- **Actions de réunion** : à la diffusion du compte rendu, chaque action devient une tâche (lien vers la réunion) ; « Fait » sur la réunion ou sur la tâche, c'est la même chose. Les actions déjà diffusées sont converties à la mise à jour.
- Encart de l'accueil : « Mes tâches » (en retard et du jour d'abord) remplace « Mes actions ».

**Non-objectifs (6a)** : projets, jalons, progression (6b) ; sous-tâches et listes de contrôle ; tâches répétitives ; plusieurs responsables ; temps passé ; dépendances entre tâches ; modèles ; import/export.

**Anti-objectifs**
- Une personne qui lit une tâche (titre, description, commentaires, pièces jointes) sans en être créateur, responsable, observateur ni responsable hiérarchique du responsable.
- Une notification qui contient la description ou le texte d'un commentaire.
- Une action de réunion et sa tâche qui divergent (l'une faite, l'autre non).
- Un changement d'état ou de responsable sans trace.

## 4. Contraintes

Celles des lots précédents : mutualisé Likuid, PHP natif, sans processus permanent, `cron:run` toutes les 5 minutes ; CSP stricte (pas de script ni de style en ligne) ; fonctionne sans JavaScript ; WCAG AA, cibles 44 px ; ~50 utilisateurs ; dates en UTC, échéances en dates locales (`app.timezone`).

## 5. Approches

| Choix | Retenu | Écarté | Raison |
|---|---|---|---|
| Kanban | **Glisser-déposer en JavaScript natif + menu « Déplacer vers »** | Bibliothèque (SortableJS) | Pas de dépendance ; le menu garde le Kanban utilisable sans JavaScript, au clavier et au lecteur d'écran |
| Pièces jointes | **Réutiliser le stockage de la messagerie** (contrôles de type, réduction des photos, téléchargement contrôlé), généralisé à un « propriétaire » tâche | Second système de fichiers | Mêmes règles de sécurité, déjà éprouvées |
| Actions de réunion | **La tâche fait foi** : l'action garde son brouillon jusqu'à la diffusion, puis pointe vers sa tâche (`task_id`) ; l'état affiché vient de la tâche | Synchroniser deux états | Une seule source de vérité, rien à réconcilier |
| Visibilité équipe | **Le responsable hiérarchique voit les tâches de son équipe (lecture)** | Personne d'autre que les intéressés | Besoin courant d'un chef de service ou de chantier ; même définition d'équipe que la présence — *à confirmer par l'utilisateur* |

## 6. Conception

### 6.1 Données (migration 0013)

- `tasks` : `id`, `title` VARCHAR(200), `description` TEXT NULL, `status` ENUM('todo','doing','waiting','done'), `priority` ENUM('normal','high','urgent'), `assignee_id` (FK users), `created_by` (FK users SET NULL), `due_date` DATE NULL, `position` INT (ordre dans la colonne), `source` ENUM('manual','meeting'), `event_id` NULL (réunion d'origine), `done_at` NULL, `due_notified_on` DATE NULL (rappel du jour envoyé), `deleted_at` NULL, `created_at`, `updated_at` ; index (`assignee_id`, `status`, `due_date`), (`created_by`, `status`).
- `task_watchers` : (`task_id`, `user_id`) PK.
- `task_comments` : `id`, `task_id`, `user_id`, `body` TEXT, `created_at`.
- `task_history` : `id`, `task_id`, `user_id`, `field` VARCHAR(20), `old_value`/`new_value` VARCHAR(255) NULL, `created_at`.
- Pièces jointes : table de la messagerie généralisée ou table `task_attachments` équivalente (choix au plan, après lecture du code) ; fichiers hors de `public/`.
- `meeting_actions.task_id` (déjà présent) reçoit sa clé étrangère ; conversion des actions diffusées existantes.
- Permission `tasks.use` (tous les rôles système) ; module `tasks` activé.
- Types de notification : `task.assigned`, `task.comment`, `task.done`, `task.due`.

### 6.2 Règles

- **Qui voit** : créateur, responsable, observateurs, et le responsable hiérarchique du responsable (lecture seule). Une tâche issue d'une réunion suit la même règle (le lien vers la réunion n'ouvre la réunion qu'à ses participants). Contrôlé côté serveur sur chaque page, action, pièce jointe et recherche ; 404 sinon.
- **Qui modifie** : créateur et responsable (titre, description, échéance, priorité, état, observateurs) ; le créateur seul change le responsable et supprime. Le responsable hiérarchique lit et commente. Un observateur lit et commente.
- **Confier à un collègue** : n'importe quel utilisateur actif (pas de restriction hiérarchique) — *choix du concepteur*.
- **Terminée** : `done_at` renseigné ; rouvrir la remet « à faire ». Les tâches terminées depuis plus de 30 jours sortent du Kanban (restent consultables par « Terminées »).
- **Rappel** : `cron:run`, à partir de 7 h locales, une alerte `task.due` par tâche non terminée dont l'échéance est aujourd'hui (une seule fois, `due_notified_on`).
- **Notifications** : jamais à soi-même ; jamais la description ni le texte d'un commentaire (titre de la tâche et auteur seulement).
- **Actions de réunion** : à la diffusion, création de la tâche (responsable, titre, échéance, créateur = qui diffuse, observateur = organisateur) et `task_id` renseigné ; la notification `meeting.action` est remplacée par `task.assigned`. Après réouverture et rediffusion, la tâche existante est mise à jour (titre, échéance, responsable) au lieu d'en créer une nouvelle. Supprimer une action d'un compte rendu rouvert supprime sa tâche si elle n'a ni commentaire ni changement d'état, sinon la tâche reste (et l'historique le note).

### 6.3 Interface

- Menu **Tâches** (`/tasks`) : onglets **Mes tâches**, **Confiées**, **Mon équipe** (si l'on encadre quelqu'un), **Terminées** ; bascule **Liste / Kanban** mémorisée ; bouton « Nouvelle tâche ».
- Page tâche : en-tête (titre, état, priorité, échéance, responsable, créateur, origine), description, boutons d'état, commentaires avec pièces jointes, historique repliable.
- Carte Kanban : titre, responsable (avatar), échéance (rouge si en retard), priorité si haute ou urgente.
- Réunions : la colonne d'actions montre l'état de la tâche et y mène ; l'onglet « Mes actions » de Réunions redirige vers « Mes tâches » filtré sur les tâches issues de réunions.
- Accueil : encart « Mes tâches ».

## 7. Tests attendus (Review Focus)

- Non-autorisé → 404 sur la tâche, ses commentaires, ses pièces jointes, son déplacement ; responsable hiérarchique en lecture seule.
- Seul le créateur change de responsable et supprime ; historique écrit pour chaque changement.
- Kanban : déplacement par glisser-déposer et par le menu, ordre conservé ; refus pour qui ne peut pas modifier.
- Notifications : bons destinataires, jamais soi-même, sans contenu ; rappel du jour envoyé une seule fois.
- Réunions : diffusion → tâches créées ; rediffusion → mises à jour, pas de doublon ; « Fait » des deux côtés cohérent ; conversion des actions existantes.
- Parcours Playwright ordinateur et téléphone (création, Kanban, commentaire avec photo, terminer).

## 8. Laissé au constructeur

Disposition, libellés exacts, couleurs des priorités, choix de généraliser la table des pièces jointes ou d'en créer une seconde.
