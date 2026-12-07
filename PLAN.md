# PLAN — Kibarou Groupware

## 1. Rapport d'analyse initial (07/11/2026)

### État du dépôt
Le dépôt `papedimba/kibarou-Groupeware` était **vide** : aucun commit, aucun fichier, aucun schéma SQL, aucun README.
Il n'y avait donc rien à corriger, à conserver ou à supprimer : le projet démarre de zéro.

### Contraintes Likuid : ce qui est vérifié et ce qui ne l'est pas
Aucune documentation publique ne détaille les limites du plan mutualisé Likuid. Les points suivants sont des **hypothèses
à confirmer auprès de Likuid (support ou panneau d'administration)** avant la mise en production :

| Point | Hypothèse retenue | Impact si faux | Vérification |
|---|---|---|---|
| Version PHP ≥ 8.2 sélectionnable | Oui | Bloquant (le code utilise PHP 8.2) | Panneau d'administration |
| Extensions pdo_mysql, mbstring, fileinfo, openssl, intl | Présentes | Bloquant | `phpinfo()` temporaire |
| MySQL 8 ou MariaDB ≥ 10.4 | Oui | Faible (SQL compatible avec les deux) | Panneau |
| `mod_rewrite` + `.htaccess` autorisés | Oui | Bloquant (routage) | Test d'une URL propre |
| Racine web modifiable vers `public/` | Inconnu | Moyen : un `.htaccess` racine sert de filet de sécurité | Panneau |
| CRON en ligne de commande PHP, toutes les 5 min | Oui (« disponible ») | Moyen : emails et nettoyage retardés | Panneau CRON |
| SSH | Non confirmé | Faible : un assistant d'installation web est prévu | Support |
| SMTP sortant (port 587) | Oui | Moyen : emails en échec, l'application continue | Test `cron:run` |
| Limites CPU, processus, connexions SQL simultanées, requêtes/heure | **Inconnues** | Fort pour la messagerie (polling) | Support Likuid : demander les valeurs chiffrées |

> « Illimité » n'est jamais interprété comme une absence de limite. Le polling de la messagerie (lot 4) sera dimensionné
> à partir des valeurs chiffrées obtenues ; voir `docs/ARCHITECTURE.md` §5.

### Choix structurants
- **PHP natif structuré (MVC léger)** plutôt que Laravel : déploiement FTP simple, aucune commande requise en production,
  empreinte mémoire faible. Voir [ADR 0001](docs/ADR/0001-php-natif-sans-framework.md).
- **Sessions en base de données** : révocation des sessions et liste des appareils connectés. Voir [ADR 0002](docs/ADR/0002-sessions-en-base.md).
- **Emails et notifications en file d'attente, traités par CRON**. Voir [ADR 0003](docs/ADR/0003-file-emails-cron.md).
- **Messagerie par polling HTTP adaptatif** derrière une interface de transport remplaçable. Voir [ADR 0004](docs/ADR/0004-messagerie-polling.md).
- **Assets auto-hébergés et CSP stricte** (aucun CDN, aucun script inline). Voir [ADR 0005](docs/ADR/0005-csp-stricte-assets-locaux.md).

## 2. Lots fonctionnels

Légende : ✅ terminé et testé · 🔜 prochain · ⏳ planifié

| Lot | Contenu | État |
|---|---|---|
| **1. Socle + authentification + administration** | Routeur, configuration, PDO, migrations, sessions en base, CSRF, en-têtes de sécurité, erreurs ; connexion, déconnexion, réinitialisation, limitation des tentatives, changement de mot de passe imposé ; utilisateurs, services, fonctions, rôles et permissions, sessions, audit, tableau de bord admin ; file d'emails + CRON ; installation CLI et web | ✅ |
| 2. Annuaire + profil enrichi | Annuaire, fiche, organigramme par service, présence (statut déclaré + en ligne), deux téléphones, photo privée | ✅ |
| 3. Notifications | Centrale, cloche, préférences, alertes navigateur PC/Android, emails immédiats et récapitulatif à 7 h | ✅ |
| 4a. Messagerie : privé et groupes | Conversations privées, groupes, non-lus, interrogation adaptative, brouillons, envoi sans JavaScript | ✅ |
| 4b. Messagerie : le confort | Pièces jointes (photos réduites, .docx, .xlsx, PDF), réponses citées, réactions, modification et suppression sous 15 minutes, envoi sans doublon | ✅ |
| 4c. Messagerie : l'organisation | Salons, salons de service, alertes par conversation, accusés de lecture, recherche (indicateur de saisie reporté au lot 10) | ✅ |
| 5a. Calendrier | Agenda personnel (semaine, mois, liste), invitations et réponses, rappels, séries, disponibilités, export et abonnement iCalendar | ✅ |
| 5b. Réunions | Convocations, ordre du jour, comptes rendus, décisions, actions (reliées aux tâches au lot 6) | ✅ |
| 6a. Tâches | Tâches, Kanban, commentaires, pièces jointes, historique ; actions de réunion devenues tâches | ✅ |
| 6b. Projets | Projets, membres, jalons, avancement ; tâches rattachées | ✅ |
| 7. Documents | Dossiers, versions, permissions, corbeille, téléchargement sécurisé, recherche | ✅ |
| 8. Annonces | Ciblage par service, publication différée, expiration, accusés de lecture | ✅ |
| 9. Workflows | Définitions configurables (étapes, validateurs), demandes, historique ; modèles congé, matériel, véhicule, informatique | ✅ |
| 3b. Notifications push | Alertes téléphone verrouillé / navigateur fermé (Web Push), sans texte des messages ; installation sur l'écran d'accueil | ✅ |
| 10. Durcissement + mise en production | Double authentification facultative, sauvegardes chiffrées automatiques, état du système et alertes, page hors ligne, revue de sécurité, test de charge du polling | ✅ |
| 11. Nouvel accueil | Bandeau « Bonjour », 4 compteurs, accès rapides, agenda du jour, annonces en carrousel, tâches, activité, collègues du service ; recherche globale ; barre d'onglets sur téléphone | ✅ |
| 12. Design commun des pages | Bandeau bleu nuit et compteurs qui filtrent sur les listes, icône colorée du module partout, onglets en pastilles ; logo Kibarou Construction (connexion, menu, icônes) | ✅ |
| 13. Téléphone et messagerie (maquette) | En-tête bleu nuit, « Bonjour » avec photo et recherche, barre du bas avec « Plus » ; messagerie : filtres et favoris, en ligne, coches de lecture, bulles vertes, fiche contact avec appel | ✅ |
| 14. Webmail | Tuile « Webmail » (accueil, menu, « Plus ») qui ouvre le webmail cPanel connecté directement (API cPanel), sinon lien simple ; boîte réglable par l'administrateur | ✅ |
| 15. Mails non lus | Pastille du nombre de mails non lus sur la tuile Webmail (comptage du Maildir, sans mot de passe ni lecture des mails) | ✅ |
| 16. Comptes depuis les boîtes mail | Page d'import (super administrateur) : boîtes cPanel du domaine sans compte, noms déduits, rôle et service communs, invitations | ✅ |

Ordre justifié : l'annuaire et les notifications sont des dépendances de la messagerie, des tâches et des workflows.

## 3. Règles de passage d'un lot au suivant
1. Tous les tests PHPUnit passent (`composer test`) sur MySQL/MariaDB réel.
2. Le test de fumée Playwright passe (`tests/e2e/smoke.js`).
3. Documentation mise à jour (DATABASE, SECURITY, DEPLOYMENT si concernés).
4. Aucune régression sur les lots précédents.

## 4. Journal des lots

### Lot 1 — terminé le 07/11/2026
- 53 tests PHPUnit (unitaires + intégration de bout en bout sur MariaDB 10.11) : tous verts.
- Test de fumée Playwright (Chromium, bureau + mobile) : vert, aucune erreur console ni violation CSP.
- Limites connues :
  - PHPStan n'a pas pu être installé (téléchargement bloqué par le réseau de l'environnement de développement) :
    la vérification statique s'est limitée à `php -l`. À ajouter dans un environnement disposant d'un accès complet.
  - La suppression définitive et l'anonymisation des comptes ne sont pas implémentées : un compte se désactive
    (la colonne `deleted_at` est prévue pour l'anonymisation RGPD d'un lot ultérieur).
  - Pas de double authentification (2FA) : recommandée pour les super administrateurs dans le lot 10.

### Corrections UX du lot 1 — 07/11/2026
- Revue Impeccable (critique en deux évaluations indépendantes) : 23/40, 1 P0 et 4 P1. Plan : `docs/superpowers/plans/2026-11-07-corrections-ux-lot1.md`.
- Corrigé : tableaux en cartes sur mobile ; cibles tactiles ≥ 44 px, texte 16 px sur mobile, contrastes AA ; journal d'audit en français ;
  création de compte sûre (récapitulatif unique, statut réel, confirmations nommées, anti double envoi, « Afficher » le mot de passe) ;
  accueil utile et erreurs 403/404 dans l'interface ; finition (surfaces navigateur, contrastes résiduels).
- Détecteur Impeccable sur le HTML rendu : 84 signalements → 1 avis volontaire (tirets « — » des cellules vides).
- Tests : 68 PHPUnit, test de fumée Playwright étendu (cibles tactiles, contrastes, statut visible sur mobile, confirmation, double envoi).

### Lot 2 — Annuaire, organigramme et présence — 08/11/2026
- Conception : `docs/superpowers/specs/2026-11-07-annuaire-presence-design.md` ; plan : `docs/superpowers/plans/2026-11-07-lot2-annuaire-presence.md`.
- Livré : annuaire avec recherche instantanée (accents ignorés), fiche, organigramme par service, statut déclaré du jour (bureau, chantier, déplacement, congé, absent) avec mise à jour groupée par le responsable, pastille « en ligne », téléphones professionnel / personnel, photo de profil réencodée et privée, nettoyage nocturne.
- Tests : 108 PHPUnit, test de fumée Playwright étendu ; détecteur Impeccable sans signalement sur les nouvelles pages.
- À vérifier chez Likuid : extension GD avec WebP (checklist de mise en production).

### Lot 3 — Notifications — 08/11/2026
- Conception : `docs/superpowers/specs/2026-11-08-notifications-design.md` ; plan : `docs/superpowers/plans/2026-11-08-lot3-notifications.md`.
- Livré : centrale d'envoi et catalogue des types, cloche et page « Mes notifications », préférences par type et par canal, interrogation passive toutes les 60 s, alertes navigateur sur PC et Android (service worker d'affichage), emails immédiats et récapitulatif quotidien à 7 h, branchements mot de passe / réactivation / statut, nettoyage.
- Tests : 146 PHPUnit ; test de fumée Playwright sur Chromium complet (alerte réellement affichée) ; détecteur Impeccable sans signalement.

### Lot 4a — Messagerie : conversations privées et groupes — 08/11/2026
- Conception : `docs/superpowers/specs/2026-11-08-messagerie-4a-design.md` ; plan : `docs/superpowers/plans/2026-11-08-lot4a-messagerie.md`.
- Livré : conversations privées (une par paire) et groupes (ajout, départ, renommage), journal d'évènements, non-lus par conversation et dans le menu, écrans PC (deux colonnes) et téléphone (liste puis conversation plein écran), envoi sans rechargement avec reprise après échec réseau, brouillons, envoi sans JavaScript, notifications sans contenu, limite de débit, session non prolongée par l'interrogation.
- Correctif au passage : alerte du navigateur perdue si le service worker n'était pas encore prêt (lot 3).
- Tests : 185 PHPUnit ; test de fumée Playwright avec échange réel entre deux comptes, texte non envoyé conservé, session expirée signalée.
- Relecture finale indépendante : 2 points importants et 7 mineurs vérifiés ; corrigés sauf trois mineurs reportés (course ajout de membre / message simultané, double envoi possible si « Réessayer » précède la confirmation, test du doublon de création concurrente indirect).
- À mesurer chez Likuid : charge de l'interrogation (checklist de mise en production).

### Lot 4b — Messagerie : le confort — 08/11/2026
- Conception : `docs/superpowers/specs/2026-11-08-messagerie-4b-design.md` ; plan : `docs/superpowers/plans/2026-11-08-lot4b-messagerie.md`.
- Livré : photos (réduites dans le navigateur puis réencodées, seule la version réduite est gardée), fichiers .docx/.xlsx contrôlés sans macros, PDF, anciens .doc/.xls refusés ; envoi fichier par fichier avec progression et reprise ; aperçu avant envoi ; visionneuse ; réponses citées ; six réactions ; modification et suppression de ses messages sous 15 minutes ; envoi sans doublon (identifiant créé par le navigateur) ; espace disque des pièces jointes dans l'administration ; nettoyage des fichiers abandonnés.
- Tests : 206 PHPUnit ; test de fumée Playwright à deux comptes (photo réduite avant envoi, réponse, réaction, modification, suppression, pas de doublon).
- À vérifier chez Likuid : extensions `zip`, `fileinfo`, `exif` ; quota disque (checklist de mise en production).

### Lot 4c — Messagerie : l'organisation — 08/11/2026
- Conception : `docs/superpowers/specs/2026-11-08-messagerie-4c-design.md` ; plan : `docs/superpowers/plans/2026-11-08-lot4c-messagerie.md`.
- Livré : salons ouverts (rejoindre, quitter, historique complet sans avalanche de non-lus, archivage en lecture seule, droits de gestion par créateur et par la direction) ; salons de service tenus à jour d'après l'annuaire ; alertes réglables par conversation ; accusés de lecture « Vu » / « Vu par N » ; recherche dans le texte et les noms de fichiers avec ouverture sur le message.
- Tests : 226 PHPUnit ; test de fumée Playwright à deux comptes (rejoindre un salon et lire l’historique, recherche, « Vu ») ; régressions de la messagerie.
- Décision : pas d'indicateur « en train d'écrire » (reporté au lot 10, avec un éventuel service temps réel).
- Après mise en production : lancer `php bin/console cron:run` une fois pour créer les salons de service.

### Lot 5a — Calendrier — 08/11/2026
- Conception : `docs/superpowers/specs/2026-11-08-calendrier-5a-design.md` ; plan : `docs/superpowers/plans/2026-11-08-lot5a-calendrier.md`.
- Livré : agenda personnel (semaine, mois, liste) ; évènements avec invitations de personnes ou de services, réponses, notifications sans description ; rappels (alerte navigateur, journée entière à 7 h ou la veille à 18 h) ; séries (jours ouvrés, hebdomadaire, mensuelle ; « cette fois » ou « et les suivantes » ; prolongation) ; disponibilités de dix personnes sans détail ; export .ics et abonnement par lien secret.
- Décisions : personne n'ouvre l'agenda d'un collègue (seulement les disponibilités) ; congés = statut du jour de l'annuaire ; pas d'agendas d'équipe.
- Tests : 260 PHPUnit ; test de fumée à deux comptes (invitation, réponse, disponibilités sans détail).
- Relecture finale indépendante : 5 points importants et 7 mineurs vérifiés ; importants corrigés, mineurs reportés (voir le bilan du lot).
- Fuseau horaire de l'entreprise confirmé : Abidjan (`APP_TIMEZONE=Africa/Abidjan`, valeur par défaut).

### Lot 3b — Notifications push — 04/12/2026
- Conception : `docs/superpowers/specs/2026-12-04-notifications-push-design.md` (option A de l'utilisateur : qui écrit et où, jamais le texte).
- Livré : abonnement par appareil, liste et retrait des appareils, retrait à la déconnexion ; envoi après la réponse et rattrapage par `cron:run` ; manifeste et icônes (écran d'accueil, condition du push sur iPhone).
- Choix : Web Push implémenté avec openssl + curl (pas de bibliothèque : 17 paquets évités), vérifié par le vecteur de la RFC 8291 ; clés VAPID générées automatiquement (`settings`) ; envoi limité aux services push connus (pas de SSRF).
- Tests : 271 PHPUnit ; dans Chromium, affichage d'un push par le service worker, parcours activation → liste → déconnexion avec un service push simulé. Vérifié en production le 05/12/2026 sur Android (Chrome) avec « Envoyer une alerte de test ». Non testé : iPhone.
- Relecture finale indépendante : 1 point important (adresse d'abonnement contenant un octet nul : envoi du lot interrompu) et 5 mineurs ; tous corrigés (273 tests).
- Aussi : PHPMailer 7.4 (8 failles publiées corrigées) ; page 503 explicite quand la base est injoignable (au lieu d'une erreur 419).

### Lot 5b — Réunions — 05/12/2026
- Conception : `docs/superpowers/specs/2026-12-05-reunions-5b-design.md` (approuvée telle quelle) ; plan : `docs/superpowers/plans/2026-12-05-lot5b-reunions.md`.
- Livré : réunion = évènement du calendrier + contenu (migration 0011) ; ordre du jour, convocation, secrétaire de séance, compte rendu (notes, présence, décisions, actions), diffusion verrouillée et réouverture journalisée ; « Mes actions » (aussi sur l'accueil), registre des décisions, actions ouvertes des séances précédentes d'une série, impression.
- Choix : participants seulement (administrateur compris) ; actions notifiées une fois, à la diffusion ; conflit de rédaction détecté par numéro de version ; pas de JavaScript obligatoire (lignes vides ajoutées par « Enregistrer et ajouter des lignes »).
- Accepté : après réouverture, le responsable voit déjà dans « Mes actions » les retouches de son action avant la rediffusion.
- Tests : 293 PHPUnit ; parcours Playwright `tests/e2e/meetings.js` (ordinateur et téléphone, impression, cibles 44 px).
- Relecture finale indépendante : 1 point important (actions des séances précédentes visibles en brouillon ou par une personne non invitée à ces séances) et 4 mineurs ; tous corrigés sauf celui accepté ci-dessus.
- Aussi : l'anti double envoi garde la valeur du bouton cliqué ; avatar à initiales non étiré dans les listes de participants.

### Lot 6a — Tâches — 06/12/2026
- Conception : `docs/superpowers/specs/2026-12-06-taches-6a-design.md` (approuvée avec les deux choix proposés : le responsable hiérarchique lit et commente les tâches de son équipe ; une tâche se confie à tout collègue actif) ; plan : `docs/superpowers/plans/2026-12-06-lot6a-taches.md`.
- Livré (migration 0013) : tâches (responsable, échéance, priorité, état, observateurs), onglets Mes tâches / Confiées / Mon équipe / Terminées, liste regroupée par échéance et Kanban (glisser-déposer par la poignée, souris et doigt, ou menu « Déplacer »), commentaires avec pièces jointes (stockage de la messagerie), historique, rappel du jour à 7 h (`cron:run`), encart « Mes tâches » de l'accueil.
- Réunions : à la diffusion, chaque action devient une tâche (rediffusion = mise à jour, pas de doublon) ; « Fait » sur la réunion et état de la tâche restent identiques ; « Mes actions » mène aux tâches issues de réunions ; actions déjà diffusées converties par la migration.
- Choix : pas d'ordre manuel dans une colonne (tri par échéance puis priorité) ; bascule Liste/Kanban mémorisée pour la session.
- Relecture finale indépendante : 3 points importants (rediffusion bloquée après suppression d'une tâche issue de réunion ; compte rendu rouvert non enregistrable si la tâche a été confiée hors des participants ; conversion des actions de plus de 200 caractères) et 4 mineurs (titre long d'action tronqué, motif de refus d'une pièce jointe non affiché, état inconnu en erreur 500, fichiers orphelins si l'enregistrement échoue) ; tous corrigés, avec tests.
- Tests : 302 PHPUnit ; parcours Playwright `tests/e2e/tasks.js` (création, glisser-déposer, menu, commentaire avec photo sur téléphone, terminer, historique) et `meetings.js` adapté.

### Lot 6b — Projets — 06/12/2026
- Conception : `docs/superpowers/specs/2026-12-06-projets-6b-design.md` (approuvée avec les 4 choix proposés : création par administrateur, directeur et chef de service ; lecture par les membres, plus direction et administration via `projects.view_all` ; un membre voit toutes les tâches du projet, le chef de projet les modifie toutes ; un responsable non membre devient membre) ; plan : `docs/superpowers/plans/2026-12-06-lot6b-projets.md`.
- Livré (migration 0014) : projets (code, client, lieu, dates, état, chef, membres), jalons (atteint, rappel au chef la veille à 7 h par `cron:run`), avancement calculé (projet et jalon), journal du projet ; onglets Vue d'ensemble / Tâches (liste et Kanban, filtres responsable et jalon) / Jalons ; champs Projet et Jalon des tâches, filtre Projet du menu Tâches, nom du projet sur les cartes.
- Choix : un jalon est marqué atteint par le chef de projet (pas automatiquement) ; suppression d'un projet seulement sans tâche ouverte.
- Relecture finale indépendante : 1 point important (le créateur d'un projet confié à un autre chef ne pouvait plus l'ouvrir ni changer de chef : il reste désormais membre et ne peut que changer de chef) et 4 mineurs (tâches d'un projet supprimé encore visibles par ses membres : elles quittent le projet ; « Terminées » listait les tâches de tous les projets visibles ; la direction en lecture seule pouvait commenter ; un responsable pouvait rattacher la tâche d'un autre à un projet) ; tous corrigés, avec tests.
- Tests : 308 PHPUnit ; parcours Playwright `tests/e2e/projects.js` (ordinateur et téléphone).
### Lot 7 — Documents — 06/12/2026
- Conception : `docs/superpowers/specs/2026-12-06-documents-7-design.md` (approuvée avec les 4 choix proposés : espaces Entreprise, service, projet et libres ; droits lecture / contribution / gestion posés sur l'espace ; 100 Mo par fichier par envoi découpé ; liste fermée de types, PDF ouverts dans le navigateur) ; plan : `docs/superpowers/plans/2026-12-06-lot7-documents.md`.
- Livré (migration 0015) : espaces (service créé automatiquement, projet à la demande du chef, libres par un administrateur avec leurs membres), dossiers (8 niveaux), fichiers versionnés (même nom = nouvelle version, rétablissement), envoi découpé avec reprise et glisser-déposer, corbeille 30 jours (purge par `cron:run`, audit), recherche dans les noms et descriptions, récents, suivi d'un dossier (`document.added`), journal par fichier, lien depuis le projet, espace disque en administration.
- Choix : morceaux de 4 Mo (sous la limite courante de 8 Mo des requêtes) ; l'archivage d'un espace est calculé (service inactif, projet supprimé) plutôt que stocké.
- Relecture finale indépendante : aucune fuite de droits ; 2 points importants (un morceau d'envoi arrivé en retard pouvait laisser un trou rempli de zéros : la taille réelle du fichier fait désormais foi sous verrou ; un échec de vignette laissait un fichier orphelin sur le disque) et 6 mineurs (restauration d'un dossier ressortant le contenu d'un sous-dossier encore à la corbeille ; double entrée d'audit à la purge ; taille des morceaux adaptée au `post_max_size` de l'hébergement ; profondeur vérifiée à la restauration ; 10 envois ouverts au plus par personne ; règle des macros des anciens formats documentée) ; tous traités, avec tests. PDF : politique de sécurité adaptée pour le lecteur du navigateur.
- Tests : PHPUnit `DocumentServiceTest`, `DocumentPagesTest` ; parcours Playwright `tests/e2e/documents.js` (fichier de 9 Mo en 3 morceaux, ordinateur et téléphone).
### Lot 8 — Annonces — 07/12/2026
- Conception : `docs/superpowers/specs/2026-12-07-annonces-8-design.md` (approuvée avec les 4 choix proposés : direction pour tous, chef de service pour son service ; ciblage entreprise ou services, sous-services compris ; lecture notée à l'ouverture et confirmation des annonces importantes, avec noms ; alertes immédiates et obligatoires pour les importantes, récapitulatif sinon).
- Livré (migration 0016) : annonces (brouillon, publication immédiate ou programmée, expiration, épinglage, pièces jointes contrôlées), public figé et nouveaux arrivants ajoutés par `cron:run`, bandeau et carte à l'accueil, pastille du menu, recherche, suivi et relance (une par 24 h), retrait (audit).
- Tests : PHPUnit `AnnouncementServiceTest`, `AnnouncementPagesTest` ; parcours Playwright `tests/e2e/announcements.js` (ordinateur et téléphone).
- Relecture indépendante, corrigé : un chef de service ne vise que les services qu'il dirige (à défaut le sien), sous-services compris ; publication sans public reprise par `cron:run`, nouveaux arrivants jamais notifiés en double ni l'auteur ; limite de 5 pièces jointes non contournable ; passage en « importante » sans notifier l'auteur ; relance unique même en double clic, comptes désactivés exclus du suivi et des relances ; retrait sûr face à une publication programmée simultanée ; dates impossibles refusées (`testReviewFixes`).

### Lot 9 — Workflows (demandes) — 07/12/2026
- Conception : `docs/superpowers/specs/2026-12-07-workflows-9-design.md` (approuvée avec les 4 choix proposés : validateur par étape relatif ou nommé ; étapes successives avec étape conditionnée à la durée ; formulaires configurables figés au dépôt ; alertes immédiates, relance après 2 jours ouvrés, réattribution par la direction).
- Livré (migration 0017) : types de demande configurables (4 fournis), dépôt avec pièces jointes, circuit étape par étape (approuver, refuser, renvoyer pour complément, annuler, réattribuer), historique et frise des étapes, pastille du menu et carte d'accueil, relances par `cron:run`, statut « Congé » dans l'annuaire, journal d'audit.
- Tests : PHPUnit `WorkflowServiceTest`, `WorkflowPagesTest` ; parcours Playwright `tests/e2e/workflows.js` (ordinateur et téléphone).
- Relecture indépendante, corrigé : demande d'un validateur désactivé reprise par la direction (plus de demande bloquée sans alerte) ; validateurs limités aux comptes qui ont accès aux demandes ; personne ne valide deux fois la même demande ; un congé approuvé ne raccourcit plus un congé déjà posé ; pièces jointes retirées supprimées seulement après enregistrement ; champs falsifiés refusés sans erreur ; messages « déjà traitée » affichés (`testReviewFixes`). Laissé tel quel (conforme à la conception) : après un renvoi pour complément, les validations précédentes restent acquises.

### Lot 10 — Durcissement et mise en production — 07/12/2026
- Conception : `docs/superpowers/specs/2026-12-07-durcissement-10-design.md` (choix 2, 3 et 4 approuvés tels que proposés ; choix 1 modifié : double authentification **facultative pour tous**) ; plan : `docs/superpowers/plans/2026-12-07-lot10-durcissement.md`.
- Livré (migration 0018) : double authentification par application (QR code, 10 codes de secours, appareil de confiance 30 jours, retrait par un super administrateur) ; sauvegarde de la base chaque nuit en PHP pur, compressée et chiffrée, 14 jours + 8 semaines, page *Administration › Sauvegardes* (mot de passe et code redemandés), commandes `backup:run`, `backup:decrypt`, `backup:restore` ; « État du système » et alertes email (tâche planifiée arrêtée, sauvegarde en échec) ; coque hors ligne et page « Vous êtes hors ligne » sans aucune donnée en cache.
- Indicateur « en train d'écrire » : abandonné (faux avec un polling à 60 s).
- Charge (`tests/load/poll.php`, serveur PHP intégré à 8 processus, MariaDB locale) : 50 sessions interrogeant `/api/notifications` toutes à la même seconde, 10 tours, 500 requêtes : 0 erreur, médiane 27 ms, 95e centile 55 à 63 ms, max 67 à 102 ms. En usage réel (une interrogation par minute et par onglet visible), 50 personnes ≈ 1 requête par seconde. À remesurer sur Likuid avant l'ouverture.
- `composer audit` : aucune vulnérabilité connue.
- Revue de sécurité indépendante de toute l'application : rien de critique (sessions, 2FA, droits par module, CSRF, SQL, XSS, téléchargements, push, service worker jugés sains). Corrigé : une sauvegarde contenant certains caractères (😅, saut de page) ne se restaurait pas ; mot de passe redemandé (téléchargement, 2FA) soumis au même blocage que la connexion et code exigé pour télécharger une sauvegarde si la 2FA est active ; mot de passe exigé pour activer la 2FA ; sauvegardes réservées au super administrateur même si la permission est donnée à un autre rôle ; plus aucun export en clair sur le disque pendant la sauvegarde (`testReviewFixes`). Accepté : 5 échecs bloquent un email 15 minutes, quelle que soit l'adresse IP (protège contre la devinette, au prix d'un blocage possible par un collègue malveillant).
- Tests : 332 PHPUnit ; Playwright `tests/e2e/two-factor.js` (téléphone), `tests/e2e/offline.js`, `smoke.js`.

### Lot 11 — Nouvel accueil — 07/12/2026
- Conception : `docs/superpowers/specs/2026-12-07-accueil-11-design.md` (4 choix approuvés tels que proposés) ; plan : `docs/superpowers/plans/2026-12-07-lot11-accueil.md`. Aucune migration.
- Livré : accueil d'après la maquette (bandeau avec statut du jour, compteurs Messages / Rendez-vous / Tâches / Demandes, accès rapides selon les droits, agenda du jour, annonces en carrousel sans défilement automatique, 5 tâches avec « Terminer », activité récente, collègues du service avec « Écrire ») ; recherche globale `/search` (personnes, messages, documents, tâches, annonces, chacun selon les droits) ; barre d'onglets en bas sur téléphone. Photo du bandeau : `public/assets/img/home-hero.webp` (dégradé en attendant).
- Revue indépendante : 3 points importants corrigés (une invitation refusée restait dans « Mon agenda » ; le panneau du statut était coupé par le bandeau et débordait sur téléphone ; le statut ne se rouvrait pas en cas d'erreur de saisie) et mineurs traités (boutons collants des réunions masqués par la barre d'onglets, chiffres « 01 » lus « zéro un », liens de 44 px sur téléphone, code mort retiré). Accepté : quelques requêtes de comptage en plus sur l'accueil.
- Tests : 332 PHPUnit (dont `GlobalSearchTest`) ; Playwright `tests/e2e/home.js` (ordinateur et téléphone), `smoke.js`, `workflows.js`, `meetings.js`, `tasks.js`, `announcements.js`.

### Lot 12 — Design commun des pages et logo — 07/12/2026
- Conception : `docs/superpowers/specs/2026-12-07-design-pages-12-design.md` (4 choix approuvés ; écarts listés en fin de document). Aucune migration.
- Livré : en-tête de toutes les pages avec l'icône colorée du module (`module_meta()`, une seule table, aussi lue par l'accueil) ; bandeau bleu nuit
  sur les listes des modules et de l'administration ; compteurs qui filtrent : Tâches (en retard, aujourd'hui, à faire), Demandes (à valider,
  à compléter, en attente, approuvées), Annonces (non lues, à confirmer), Projets (en cours, en retard), Réunions (à venir, comptes rendus à
  rédiger), Documents (cette semaine) ; onglets en pastilles ; titres de cartes dans le style de l'accueil. Logo Kibarou Construction sur la
  connexion et la page hors ligne, immeubles dans le menu, icônes d'application et favicon.
- Revue indépendante : 4 points importants corrigés (contour de focus invisible sur le bandeau ; onglets qui coupaient leur contour de focus ;
  « Comptes rendus à rédiger » comptait des réunions où la personne n'est ni organisatrice ni secrétaire ; compteurs des annonces et des
  réunions sans filtre correspondant) ; mineurs traités (comptages en une requête, demandes renvoyées comptées, libellé « À faire » aligné sur
  la liste, double icône sur les fiches avec photo, libellés courts et impression du bandeau, onglets qui reviennent à la ligne sur ordinateur).
- Tests : 335 PHPUnit (dont `PageDesignTest`) ; Playwright `tests/e2e/pages.js` (26 pages, ordinateur et téléphone) et tous les parcours existants.
- Photo du bandeau de l'accueil (07/12) : façade du siège, `public/assets/img/home-hero.webp` (1600 × 536, 92 Ko) ; voile plus marqué sur téléphone et bouton du statut assombri pour rester lisibles.

### Lot 13 — Téléphone et messagerie façon maquette — 07/12/2026
- Conception : `docs/superpowers/specs/2026-12-07-mobile-13-design.md` (4 choix approuvés). Migration `0019_chat_favorites.sql` (étoile par membre).
- Livré : sur téléphone, en-tête bleu nuit avec le logo ; bandeau « Bonjour » avec photo de profil et recherche (photo du siège conservée) ;
  accès rapides sur 3 colonnes ; barre du bas Accueil · Messages · Agenda · Tâches · Plus (feuille avec les autres modules selon les droits),
  visible sur la liste des conversations et masquée dans une conversation. Messagerie : filtres Toutes / Non lus / Groupes / Favoris, point
  « en ligne » (activité < 5 min), ✓ envoyé et ✓✓ bleu lu en privé, mes bulles en vert, fiche contact (e-mail, téléphone, service) et bouton
  Appeler (lien tel:). Mes tâches de l'accueil : pastille d'état colorée.
- Hors lot (choix 4) : appels vidéo intégrés, messages vocaux, avancement en %.
- Revue indépendante : aucun problème de sécurité ; 1 point important corrigé (contour de focus blanc invisible dans le menu du profil sur
  téléphone) ; mineurs traités (coches masquées sur un message supprimé, filtre conservé par l'étoile et le retour, liste et pastille
  « Non lus » tenues à jour en direct, cibles de 44 px, `aria-haspopup` sur « Plus », point « en ligne » réservé à qui voit l'annuaire).
- Tests : 337 PHPUnit (dont `MobileChatTest`) ; Playwright `pages.js` (ajout messagerie et feuille « Plus »), `smoke.js`, `home.js`,
  `chat-regressions.js`, `announcements.js`, `offline.js`.

### Lot 14 — Webmail — 07/12/2026
- Conception : `docs/superpowers/specs/2026-12-07-webmail-14-design.md` (4 choix approuvés ; domaine `kibarouconstruction.com`, webmail
  `https://webmail.kibarouconstruction.com`). Migration `0020_webmail.sql` (`users.mailbox`, boîte facultative).
- Livré : `/webmail` ouvre la boîte de la personne connectée (jamais une autre) ; avec `CPANEL_URL`, `CPANEL_USER`, `CPANEL_TOKEN` dans `.env`,
  l'intranet demande une session à cPanel (`Session::create_webmail_session_for_mail_user`) et envoie le navigateur sur
  `WEBMAIL_URL/cpsess…/login/` ; sans jeton ou en cas d'erreur cPanel : simple lien (erreur écrite dans le journal). Audit `webmail.opened`.
  Tuile seulement pour les boîtes du domaine ; l'administrateur peut indiquer une autre boîte @domaine dans la fiche utilisateur.
- Non vérifié : la fonction d'API sur le cPanel de Likuid (documentation cPanel inaccessible depuis l'environnement de développement) ;
  parcours testé de bout en bout contre un faux cPanel local. À l'essai en production : si le lien arrive sur l'écran de connexion
  du webmail, le jeton ou la fonction d'API ne sont pas acceptés (voir le journal de l'application).
- Revue indépendante : 2 points importants corrigés (un administrateur pouvait rattacher à un compte, même le sien, la boîte d'un collègue et
  l'ouvrir sans mot de passe → réglage réservé au super administrateur, boîte unique par compte, avant/après au journal ; enregistrer une
  fiche sans webmail configuré effaçait la boîte → conservée) ; mineurs : lien venu d'un autre site sans session cPanel, CSP dérivée de
  la politique commune, « nouvel onglet » annoncé partout.
- Limite connue : l'email du compte ouvre aussi sa boîte ; un administrateur qui change l'email d'un compte vers une boîte libre du domaine
  lui en donne l'accès (tracé au journal avec avant/après).
- Tests : 342 PHPUnit (dont `WebmailTest`) ; Playwright `pages.js`, `smoke.js`, `home.js`, `chat-regressions.js`.
- Mise en production (07/12, mises à jour 14b à 14g) : cPanel capte l'adresse `/webmail` sur tous ses domaines → route renommée `/courriel` ;
  lien venu d'un autre site : page « Ouvrir mes mails » au lieu d'un renvoi silencieux ; arrivée directe dans Roundcube (`goto_uri`).
  Connexion directe vérifiée en production par l'utilisateur.

### Lot 15 — Mails non lus sur la tuile Webmail — 07/12/2026
- Conception : `docs/superpowers/specs/2026-12-07-mail-badge-15-design.md` (4 choix approuvés). Pas de migration.
- Livré : pastille rouge (tuile de l'accueil, menu, « Plus ») mise à jour avec l'interrogation des notifications (`mail_unread`) ; comptage de
  `new/` et de `cur/` sans drapeau `S` dans `WEBMAIL_MAILDIR` (par défaut `../mail`) ; état du système : compteur actif ou non.
- Revue indépendante : rien de bloquant ; corrigé : nombre masqué aux lecteurs d'écran (le libellé caché suffit), commentaire de `module_meta`.
- Limite : le compte principal cPanel (boîte rangée à la racine de `mail/`) n'a pas de pastille.
- Tests : 345 PHPUnit ; vérifié en production par l'utilisateur.

### Lot 16 — Comptes créés à partir des boîtes mail — 07/12/2026
- Conception : `docs/superpowers/specs/2026-12-07-import-boites-16-design.md` (4 choix approuvés). Pas de migration.
- Livré : *Administration › Utilisateurs › Importer depuis les boîtes mail* (super administrateur, jeton cPanel requis) ; UAPI `Email::list_pops` ;
  boîtes déjà prises (email ou boîte webmail d'un compte) exclues ; boîtes d'un seul mot décochées ; invitation par email, audit `user.created`.
- Revue indépendante : corrigé : rôle super administrateur exclu de l'import, rôle et service vérifiés une fois, erreur technique d'une boîte
  sans arrêter les autres, même boîte envoyée deux fois ignorée. Accepté : synchronisation des salons de service à chaque compte créé.
- Non vérifié : droit du jeton cPanel de Likuid à lister les boîtes (la page affiche le refus de cPanel s'il y a lieu).
- Tests : 347 PHPUnit ; page vérifiée sur téléphone et ordinateur contre un faux cPanel local.
