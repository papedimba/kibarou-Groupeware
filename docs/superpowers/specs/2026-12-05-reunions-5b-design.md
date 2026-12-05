# Lot 5b — Réunions : conception

Statut : rédigé le 05/12/2026 ; en attente d'approbation.
Références : PLAN.md (lot 5) ; calendrier (lot 5a : `events`, `event_participants`, `EventService`) ; notifications (lots 3 et 3b) ; tâches (lot 6, à venir).

## 1. Intention

Transformer un évènement du calendrier en réunion bien tenue : on prépare un ordre du jour, on convoque, on prend les notes pendant la séance, on note qui était là, on enregistre les décisions et les actions (qui fait quoi, pour quand), puis on diffuse le compte rendu. Chacun retrouve ensuite « Mes actions » et le registre des décisions. L'utilisateur a demandé une proposition directe (« Allons pour le lot 5b, les réunions »).

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Une réunion = un évènement du calendrier (horaires, lieu, participants, rappels, répétition déjà faits au lot 5a) + son contenu de réunion.
- Ordre du jour : points ordonnés (titre, durée prévue facultative, intervenant facultatif parmi les participants).
- Convocation : envoi explicite de l'ordre du jour aux participants (notification + email).
- Secrétaire de séance facultatif : un participant désigné par l'organisateur, qui peut rédiger avec lui.
- Compte rendu : notes par point, présence de chaque participant (présent, absent, excusé), décisions, actions ; brouillon puis diffusion (notification + email) ; verrouillé une fois diffusé ; l'organisateur peut le rouvrir (journalisé), la rediffusion prévient à nouveau.
- Actions : intitulé, responsable (un participant), échéance facultative, statut à faire / fait ; le responsable ou l'organisateur la marque faite, même après diffusion. Page « Mes actions » (en retard en tête) et encart sur le tableau de bord.
- Registre des décisions : toutes les décisions des comptes rendus diffusés des réunions auxquelles j'ai participé, avec recherche par mot.
- Réunion répétée : la page d'une occurrence rappelle les actions encore ouvertes des occurrences précédentes de la série.
- Impression propre du compte rendu (feuille de style d'impression ; pas de PDF généré).

**Non-objectifs** : modèles d'ordre du jour ; pièces jointes (lot 7, documents) ; votes ; signature du compte rendu ; rappels d'échéance des actions et conversion en tâches (lot 6 : chaque action deviendra une tâche, la table garde une place pour le lien) ; réunion sans évènement ; invités externes ; édition simultanée en direct (dernier enregistrement gagnant, voir 5.2).

**Anti-objectifs**
- Une personne qui n'est pas participante qui lit l'ordre du jour, les notes, les décisions ou les actions d'une réunion (y compris par le registre des décisions ou par l'URL).
- Un compte rendu diffusé modifié sans trace.
- Une rafale de notifications pendant la rédaction (les actions ne sont notifiées qu'à la diffusion).
- Du contenu de réunion perdu par une modification de la série dans le calendrier.

## 3. Contraintes

Celles du lot 5a : mutualisé Likuid, PHP natif, sans processus permanent ; CSP stricte ; fonctionne sans JavaScript (le JavaScript ne fait qu'améliorer : ajout de lignes, confirmation) ; WCAG AA, cibles 44 px ; ~50 utilisateurs ; dates en UTC, affichage dans `app.timezone`.

## 4. Approches

| Choix | Option retenue | Option écartée | Raison |
|---|---|---|---|
| Lien avec le calendrier | **Contenu de réunion rattaché 1:1 à un évènement** (créé quand l'organisateur clique « Préparer la réunion ») | Module de réunions séparé avec ses propres horaires et invités | Pas de double saisie ; rappels, invitations, disponibilités, export `.ics` et confidentialité réutilisés tels quels |
| Saisie du compte rendu | **Un seul formulaire par réunion** (notes, présence, décisions, actions), enregistrable plusieurs fois en brouillon | Saisie point par point en AJAX | Fonctionne sans JavaScript, simple à tester ; suffisant pour une prise de notes en séance |
| Droits | **Ceux de l'évènement** (participants) + organisateur/secrétaire pour écrire, permission `calendar.use` | Nouvelle permission `meetings.use` | Une réunion est un évènement : même public, rien de plus à administrer |

## 5. Conception

### 5.1 Données (migration 0011)

- `meetings` : `event_id` PK (FK `events` CASCADE), `secretary_id` NULL (FK `users` SET NULL), `convened_at` NULL, `minutes_status` ENUM('draft','published') DEFAULT 'draft', `published_at` NULL, `published_by` NULL, `created_at`, `updated_at`.
- `meeting_items` : `id`, `event_id` (FK `meetings` CASCADE), `position` SMALLINT, `title` VARCHAR(200), `duration_minutes` SMALLINT NULL, `presenter_id` NULL (FK `users` SET NULL), `notes` TEXT NULL ; index (`event_id`, `position`).
- `meeting_decisions` : `id`, `event_id`, `item_id` NULL (FK `meeting_items` SET NULL), `text` VARCHAR(1000), `created_at` ; index FULLTEXT inutile à cette échelle : recherche `LIKE`.
- `meeting_actions` : `id`, `event_id`, `item_id` NULL, `title` VARCHAR(255), `assignee_id` (FK `users`), `due_date` DATE NULL, `status` ENUM('open','done'), `done_at` NULL, `done_by` NULL, `notified_at` NULL, `task_id` NULL (lien du lot 6, sans FK pour l'instant), `created_by`, `created_at`, `updated_at` ; index (`assignee_id`, `status`, `due_date`).
- `event_participants` : nouvelle colonne `attendance` ENUM('present','absent','excused') NULL.
- Module `meetings` activé. Pas de nouvelle permission (`calendar.use`).
- Types de notification : `meeting.convened` (« Convocation à une réunion » ; email immédiat, alerte), `meeting.minutes` (« Compte rendu diffusé » ; email immédiat, alerte), `meeting.action` (« Action qui m'est confiée » ; email immédiat, alerte) — modifiables dans les préférences.

### 5.2 Règles

- **Qui voit** : les participants de l'évènement (organisateur compris), quelle que soit leur réponse ; personne d'autre, administrateur compris (mêmes règles que le détail d'un évènement). Contrôlé côté serveur sur chaque page et action. Le responsable d'une action retiré ensuite des participants la voit encore dans « Mes actions » (intitulé, échéance, titre et date de la réunion), sans accès à la réunion.
- **Qui écrit** : l'organisateur et le secrétaire (ordre du jour, convocation, compte rendu, diffusion). Seul l'organisateur désigne le secrétaire et rouvre un compte rendu diffusé. Les autres participants lisent ; ils marquent faites leurs propres actions.
- **Préparer** : bouton « Préparer la réunion » sur un évènement confirmé dont on est organisateur → crée la ligne `meetings`. Le bouton « Nouvelle réunion » de la page Réunions ouvre le formulaire d'évènement et mène ensuite directement à la préparation.
- **Ordre du jour** : modifiable tant que le compte rendu n'est pas diffusé ; au plus 30 points.
- **Convocation** : « Envoyer la convocation » notifie les participants qui n'ont pas décliné (organisateur exclu) avec le lien de la réunion ; possible à nouveau après modification de l'ordre du jour (« Renvoyer »). La notification ne contient que le titre et la date, jamais le contenu.
- **Compte rendu** : saisissable à partir de l'heure de début moins 1 h (on peut ouvrir la séance un peu en avance) ; enregistrement en brouillon autant de fois que voulu. Deux rédacteurs simultanés : le dernier enregistrement gagne ; pour limiter le risque, le formulaire porte la date de dernière modification et un enregistrement sur une version plus ancienne est refusé avec un message (« modifié entre-temps par X, rechargez »).
- **Diffusion** : passe `minutes_status` à `published`, notifie `meeting.minutes` aux participants qui n'ont pas décliné et `meeting.action` à chaque responsable dont l'action n'a pas encore été notifiée (`notified_at`). Diffusé → notes, présence, décisions et actions verrouillées, sauf le statut des actions.
- **Rouvrir** : organisateur seul, journalisé (`meeting.minutes_reopened`) ; repasse en brouillon ; la rediffusion envoie `meeting.minutes` (« Compte rendu mis à jour ») et ne notifie que les actions nouvelles.
- **Actions** : le responsable est un participant ; « fait » / « à refaire » par le responsable ou l'organisateur, à tout moment, journalisé dans `done_by`/`done_at`. En retard = ouverte et échéance passée (date locale).
- **Évènement annulé** : la réunion reste consultable par ses participants, en lecture seule (sauf statut des actions) ; plus de convocation.
- **Série** : chaque occurrence a sa propre réunion. Les modifications de série du lot 5a n'effacent jamais d'évènement (elles annulent), donc aucun contenu n'est perdu. « Actions ouvertes des réunions précédentes » = actions `open` des occurrences antérieures de la même série.
- **Journal d'audit** : préparation, désignation du secrétaire, convocation, diffusion, réouverture.

### 5.3 Interface

- Menu « Réunions » (`/meetings`) : onglets **À venir**, **Passées** (mes réunions, avec état du compte rendu : à rédiger / brouillon / diffusé), **Mes actions**, **Décisions** (recherche).
- Page réunion `/meetings/{id}` (id de l'évènement) : en-tête (titre, quand, lieu, organisateur, secrétaire, état) ; ordre du jour ; puis selon l'état : bouton « Rédiger le compte rendu » ou compte rendu diffusé ; actions ouvertes des réunions précédentes de la série ; bouton « Imprimer ».
- Édition de l'ordre du jour `/meetings/{id}/agenda` et du compte rendu `/meetings/{id}/minutes` : formulaires classiques ; lignes vides ajoutables sans JavaScript (bouton « Ajouter un point » qui réenregistre), avec JavaScript ajout instantané.
- Page d'évènement du calendrier : lien « Réunion » (ou bouton « Préparer la réunion » pour l'organisateur).
- Tableau de bord : encart « Mes actions » (ouvertes, en retard en premier, 5 au plus).
- Impression : feuille `@media print` (sans menus ni boutons), en-tête avec le nom de l'entreprise.

## 6. Tests attendus (Review Focus)

- Un non-participant reçoit 404 sur chaque page et action d'une réunion, et ne voit aucune de ses décisions dans le registre.
- Un participant simple ne peut ni modifier l'ordre du jour, ni le compte rendu, ni diffuser ; le secrétaire peut, mais ne peut pas rouvrir ni changer de secrétaire.
- Diffusion : notifications aux bons destinataires (pas à ceux qui ont décliné, pas d'action notifiée deux fois) ; compte rendu verrouillé ensuite ; réouverture journalisée.
- Conflit d'enregistrement détecté.
- Responsable d'action hors participants refusé ; « Mes actions » trie les retards en tête.
- Série : actions ouvertes de l'occurrence précédente visibles sur la suivante.
- Évènement annulé : lecture seule.
- Navigation de bout en bout dans Chromium (préparer, convoquer, rédiger, diffuser, marquer une action faite) et impression.

## 7. Laissé au constructeur

Disposition fine des formulaires, libellés exacts, ordre des colonnes de « Mes actions », style d'impression.
