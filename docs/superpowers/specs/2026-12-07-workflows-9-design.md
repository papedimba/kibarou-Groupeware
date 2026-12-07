# Lot 9 — Workflows (demandes avec circuit de validation) : conception

Statut : proposé le 07/12/2026, en attente de validation des 4 choix.
Références : PLAN.md (lot 9 : définitions configurables, étapes, validateurs, demandes, historique ; modèles congé, matériel, véhicule, informatique) ; services et responsables (lots 1-2) ; statut du jour de l'annuaire (lot 2, « congé ») ; notifications, email et push (lots 3, 3b) ; pièces jointes contrôlées (lot 4b) ; module `workflows` déjà déclaré (désactivé) en base.

## 1. Intention

Remplacer les formulaires papier, les emails et les appels pour les demandes internes (congés, matériel, véhicule, informatique) par un seul circuit : la demande part au bon validateur, chacun sait où elle en est, et il reste une trace de qui a validé quoi et quand.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Un administrateur crée et modifie des **types de demande** : nom, icône, champs du formulaire, étapes de validation, personne prévenue à la fin.
- Quatre types fournis prêts à l'emploi : **Congé / absence**, **Matériel / fourniture**, **Véhicule**, **Informatique** (modifiables).
- Une personne remplit une demande (avec pièces jointes), la suit étape par étape, peut l'annuler tant qu'elle n'est pas terminée.
- Un validateur voit « À valider », approuve ou refuse avec un commentaire (obligatoire pour refuser), ou renvoie la demande pour complément.
- Historique complet de chaque demande ; journal d'audit pour les décisions.
- Congé approuvé : statut « Congé » posé automatiquement dans l'annuaire pour les jours concernés.

**Non-objectifs (lot 9)** : soldes de congés et compteurs RH, paie, bons de commande et budgets, réservation de véhicules avec planning, conditions complexes (« si montant > X alors… », sauf la règle simple du choix 2), délégation automatique pendant les absences, export comptable.

**Anti-objectifs**
- Une demande visible par quelqu'un qui n'est ni le demandeur, ni un validateur du circuit, ni la direction ou un administrateur.
- Une décision prise deux fois (deux validateurs qui cliquent en même temps), ou par quelqu'un qui n'est pas le validateur de l'étape.
- Une modification d'un type de demande qui change les demandes déjà en cours.

## 3. Contraintes

Celles des lots précédents (mutualisé Likuid, PHP natif, CSP stricte, sans JavaScript obligatoire, WCAG AA, 44 px, ~50 utilisateurs, CRON toutes les 5 minutes).

## 4. Choix à valider

| # | Question | Proposé | Alternative |
|---|---|---|---|
| 1 | **Qui valide une étape ?** | Chaque étape désigne **un rôle relatif ou une personne** : « responsable du service du demandeur », « responsable du service parent », « direction » (tout directeur), ou une personne nommée (ex. le responsable du parc auto). Si le demandeur est lui-même le responsable visé, l'étape passe au niveau au-dessus. | Uniquement des personnes nommées pour chaque étape |
| 2 | **Forme du circuit** | **Étapes successives** (1 à 4), chacune validée par une seule personne ; une étape peut être **sautée selon la durée** pour les congés (ex. direction seulement au-delà de 5 jours ouvrés). | Étapes en parallèle ou validations à plusieurs (« 2 sur 3 ») |
| 3 | **Formulaires** | Champs configurables simples : texte court, texte long, nombre, date, période (du… au…), liste de choix, case à cocher, pièce jointe ; champ obligatoire ou non. Le type est **figé dans la demande** au dépôt (une modification du type ne touche que les nouvelles demandes). | Formulaires codés en dur pour les 4 types, sans éditeur |
| 4 | **Alertes et délais** | Notification + email immédiat au validateur, push si activé ; demandeur prévenu à chaque décision. **Relance automatique** au validateur après 2 jours ouvrés sans réponse, puis chaque jour ouvré ; la direction peut **réattribuer** une étape bloquée. | Pas de relance automatique, seulement manuelle |

## 5. Conception

### 5.1 Données (migration 0017)

- `wf_types` : `id`, `name`, `icon`, `description`, `fields` (JSON), `steps` (JSON : liste d'étapes `{label, approver: manager|parent_manager|direction|user, user_id?, min_days?}`), `notify_user_id` NULL (prévenu à la fin, ex. services généraux), `is_active`, `sort`, horodatages.
- `wf_requests` : `id`, `type_id`, `type_snapshot` (JSON : champs et étapes figés), `requester_id`, `title` (résumé calculé), `data` (JSON des réponses), `status` ENUM('pending','returned','approved','rejected','cancelled'), `current_step`, `current_approver_id`, `step_since`, `reminded_at`, `decided_at`, horodatages.
- `wf_events` : historique (`request_id`, `user_id`, `action` ENUM('submitted','approved','rejected','returned','resubmitted','cancelled','reassigned','skipped','reminded'), `step`, `comment`, `created_at`).
- `wf_attachments` : comme les pièces jointes des tâches (6 Mo, 5 au plus).
- Permissions : `workflows.use` (tous les rôles), `workflows.manage` (administrateur : types de demande), `workflows.oversee` (administrateur, directeur : voir toutes les demandes, réattribuer) ; module `workflows` activé ; types de notification `workflow.to_approve` (immédiat, obligatoire), `workflow.decided` (immédiat), `workflow.reminder`.
- Les 4 types fournis sont insérés par la migration.

### 5.2 Règles

- **Résolution du validateur** au moment où l'étape commence : responsable du service du demandeur (`departments.manager_user_id`), sinon remontée au service parent ; « direction » = premier directeur actif (tout directeur peut décider) ; personne nommée inactive → la direction. Le demandeur n'est jamais son propre validateur (passage au niveau au-dessus, noté « étape sautée » dans l'historique).
- **Décision** : seulement par le validateur courant (ou la direction pour une étape « direction »), sous verrou sur la ligne ; refus et renvoi demandent un commentaire.
- **Renvoi pour complément** : la demande revient au demandeur, qui la corrige et la renvoie ; le circuit reprend à l'étape qui l'a renvoyée.
- **Congé approuvé** : statut « Congé » écrit dans l'annuaire pour chaque jour de la période (sans écraser un statut déjà saisi pour un jour passé) ; annulation d'un congé approuvé à venir → statut retiré.
- **Relance** : `cron:run` relance le validateur après 2 jours ouvrés (lundi-vendredi) sans décision, puis chaque jour ouvré, au plus une fois par jour.
- **Lecture** : demandeur, validateurs passés et courant, personne prévenue à la fin, `workflows.oversee` ; 404 sinon (pièces jointes comprises).

### 5.3 Interface

- **Menu Demandes** (pastille du nombre « à valider ») : onglets « Mes demandes », « À valider », et pour la direction « Toutes ».
- **Nouvelle demande** : choix du type (cartes avec icône), puis formulaire généré.
- **Demande** : réponses, pièces jointes, frise des étapes (faite / en cours / à venir, avec qui et quand), historique ; boutons « Approuver », « Refuser », « Renvoyer pour complément » pour le validateur ; « Annuler » pour le demandeur ; « Réattribuer » pour la direction.
- **Administration > Types de demande** : liste, création, modification (champs et étapes), activation.
- **Accueil** : carte « À valider » si la personne a des demandes en attente de sa décision.

## 6. Tests attendus

- Résolution des validateurs (responsable, parent, direction, personne nommée, demandeur responsable lui-même, personne inactive).
- Circuit complet : approbation étape par étape, refus, renvoi et reprise, annulation ; étape sautée selon la durée du congé.
- Décision unique sous concurrence ; décision refusée à un non-validateur ; lecture 404 hors circuit.
- Type modifié : les demandes en cours gardent leur circuit.
- Congé approuvé → statut d'annuaire ; annulé → retiré.
- Relance après 2 jours ouvrés, une fois par jour.
- Parcours Playwright ordinateur et téléphone : demande de congé, validation par le responsable sur téléphone, suivi par le demandeur.

## 7. Laissé au constructeur

Disposition, libellés, icônes, détail des champs des 4 types fournis.
