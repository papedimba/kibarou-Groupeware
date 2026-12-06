# Lot 7 — Documents : conception

Statut : approuvé le 06/12/2026 (4 choix validés). Morceaux de 4 Mo au lieu de 5 (limite courante de 8 Mo des requêtes).
Références : PLAN.md (lot 7 : dossiers, versions, permissions, corbeille, téléchargement sécurisé, recherche) ; services et responsables (lots 1-2) ; projets (lot 6b) ; pièces jointes de la messagerie (lot 4b : contrôle des types, photos réduites, téléchargement contrôlé) ; module `documents` déjà déclaré (désactivé) en base.

## 1. Intention

Un seul endroit pour les fichiers de l'entreprise (plans, devis, contrats, procédures, photos de chantier), rangés là où l'équipe les cherche, avec la bonne version sous la main et sans pièce jointe d'email perdue. Les droits suivent l'organisation déjà en place : services et projets.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- **Espaces** (racines) qui portent les droits, avec des **dossiers** et sous-dossiers dedans (profondeur limitée à 8).
- **Fichiers** : envoi (plusieurs à la fois, glisser-déposer sur ordinateur), renommer, déplacer dans le même espace, description courte.
- **Versions** : « Nouvelle version » sur un fichier garde l'historique (qui, quand, taille, note facultative) ; chaque version reste téléchargeable ; on peut rétablir une ancienne version (elle devient la plus récente).
- **Corbeille** par espace : supprimer un fichier ou un dossier l'y envoie ; restauration pendant 30 jours ; ensuite suppression définitive par `cron:run`.
- **Téléchargement sécurisé** : fichiers hors de `public/`, droits vérifiés à chaque téléchargement, nom d'origine ; images affichées avec vignette ; PDF ouvert dans le navigateur (voir choix 4) ; tout le reste toujours téléchargé, jamais exécuté.
- **Recherche** dans les noms et descriptions des fichiers et dossiers des espaces que l'on voit.
- Journal par fichier (envoi, versions, renommage, déplacement, suppression, restauration) ; suppressions définitives à l'audit.
- **Récents** : page « Récents » (derniers fichiers ajoutés ou modifiés dans mes espaces).
- Notifications : **suivre un dossier** (facultatif) → alerte quand un fichier y est ajouté ou une nouvelle version déposée (email en récapitulatif).

**Non-objectifs (lot 7)** : édition en ligne, aperçu des documents Office, recherche dans le contenu des fichiers (pas d'outil d'extraction sur l'hébergement mutualisé), liens de partage publics vers l'extérieur, droits fichier par fichier, verrouillage/extraction, signature électronique, synchronisation avec un poste.

**Anti-objectifs**
- Un fichier lisible (ou une vignette, un nom dans la recherche) par quelqu'un qui n'a pas droit à son espace.
- Un fichier envoyé qui s'exécute sur le serveur ou dans le navigateur (HTML, SVG, scripts).
- Un fichier perdu par erreur : rien ne disparaît sans passer par la corbeille.

## 3. Contraintes

Celles des lots précédents (mutualisé Likuid, PHP natif, CSP stricte, sans JavaScript obligatoire, WCAG AA, 44 px, ~50 utilisateurs). En plus : **limite d'envoi de l'hébergement inconnue** (`upload_max_filesize`, souvent 8 à 64 Mo) et **quota disque inconnu** — à vérifier chez Likuid ; l'administration affiche l'espace occupé.

## 4. Choix à valider

| # | Question | Proposé | Alternative |
|---|---|---|---|
| 1 | **Quels espaces ?** | Trois sortes : **Entreprise** (tout le monde lit ; direction et administrateurs écrivent), **un espace par service** (créé automatiquement, comme les salons de service : les membres du service écrivent, le chef de service gère), **un espace par projet** (créé à la demande du chef de projet : les membres du projet écrivent, le chef gère). Plus des **espaces libres** créés par l'administrateur avec leurs membres. | Une seule arborescence avec des droits dossier par dossier |
| 2 | **Droits dans un espace** | Trois niveaux au niveau de l'espace, hérités par tous ses dossiers : **lecture**, **contribution** (envoyer, nouvelle version, renommer, déplacer, mettre à la corbeille ses propres fichiers), **gestion** (tout, y compris la corbeille de l'espace et les membres d'un espace libre). Pas de droit propre à un sous-dossier. | Droits par dossier (plus fin, beaucoup plus complexe à comprendre et à vérifier) |
| 3 | **Taille des fichiers** | **100 Mo par fichier** grâce à l'envoi découpé en morceaux de 5 Mo (indépendant de la limite de l'hébergement) ; sans JavaScript, envoi direct limité par l'hébergement. | Limite de l'hébergement seulement (souvent 8 à 64 Mo : gênant pour les plans) |
| 4 | **Types acceptés et ouverture** | Liste fermée : PDF ; Word, Excel, PowerPoint (récents et anciens) ; OpenDocument ; images JPG/PNG/WebP/HEIC ; **plans DWG/DXF** ; ZIP ; texte et CSV. Refusés : exécutables, scripts, HTML, SVG. Les **PDF s'ouvrent dans le navigateur** (en-têtes de sécurité stricts) ; le reste est téléchargé. | Tout télécharger, PDF compris (comme la messagerie) |

## 5. Conception

### 5.1 Données (migration 0015)

- `doc_spaces` : `id`, `kind` ENUM('company','department','project','custom'), `name`, `department_id` NULL, `project_id` NULL, `created_by`, `archived_at` NULL, `created_at`.
- `doc_space_members` (espaces libres) : (`space_id`, `user_id`) PK, `role` ENUM('read','write','manage').
- `doc_folders` : `id`, `space_id`, `parent_id` NULL, `name`, `deleted_at`, `deleted_by`, `created_by`, `created_at` ; nom unique parmi les dossiers non supprimés d'un même parent.
- `doc_files` : `id`, `space_id`, `folder_id` NULL, `name`, `description` NULL, `current_version_id`, `created_by`, `updated_at`, `deleted_at`, `deleted_by` ; index plein texte (`name`, `description`).
- `doc_versions` : `id`, `file_id`, `number`, `stored_path`, `thumb_path` NULL, `mime`, `size`, `sha256`, `note` NULL, `uploaded_by`, `created_at`.
- `doc_uploads` (envoi découpé en cours) : `id` (jeton), `user_id`, `space_id`, `folder_id`, `name`, `size`, `received`, `created_at` ; nettoyés après 24 h.
- `doc_follows` : (`folder_id`, `user_id`) ; `doc_history` (même forme que les autres journaux).
- Permission `documents.use` (tous les rôles) ; module `documents` activé ; type de notification `document.added`.

### 5.2 Règles

- **Droits effectifs** dans un espace : Entreprise → lecture pour tous, gestion pour `documents.manage_company` (direction, administrateur) ; Service → contribution pour les membres actifs du service, gestion pour son responsable ; Projet → contribution pour les membres, gestion pour le chef de projet, lecture pour `projects.view_all` ; Libre → rôle de `doc_space_members`. Les administrateurs n'ont pas d'accès implicite aux espaces de service, de projet ou libres (même règle que la messagerie).
- Contrôle côté serveur sur chaque page, recherche, vignette, téléchargement et version ; 404 sinon.
- **Contrôle des fichiers** : type vérifié sur le contenu (`fileinfo`) et l'extension, ensemble cohérent ; nom nettoyé ; stockage sous un nom aléatoire dans `storage/private/documents/` ; empreinte SHA-256.
- **Envoi découpé** : morceaux de 5 Mo, reprise possible si un morceau échoue, taille totale annoncée vérifiée, fichier assemblé puis contrôlé comme un envoi normal.
- **Corbeille** : un dossier supprimé emporte son contenu ; restauration à l'emplacement d'origine (ou à la racine si le dossier parent n'existe plus) ; purge à 30 jours.
- **Projet supprimé** ou **service désactivé** : l'espace passe en lecture seule pour ses gestionnaires (archivé), jamais supprimé automatiquement.
- **Notifications** : seulement aux personnes qui suivent le dossier, jamais à soi-même, sans le contenu.

### 5.3 Interface

- Menu **Documents** : colonne des espaces (Entreprise, mes services, mes projets, espaces libres), puis le contenu du dossier courant en liste (nom, taille, date, auteur, version) avec fil d'Ariane ; sur téléphone, une seule colonne.
- Actions : « Envoyer des fichiers », « Nouveau dossier », menu de chaque élément (télécharger, nouvelle version, renommer, déplacer, historique, corbeille) selon les droits.
- Fiche fichier : aperçu (image ou PDF), versions, journal.
- Recherche en haut de la page ; onglets « Récents » et « Corbeille » (gestionnaires).
- Projet (lot 6b) : lien « Documents du projet » ; administration : espace disque occupé par espace.

## 6. Tests attendus

- Non-autorisé → 404 partout (dossier, fichier, version, vignette, recherche, envoi) ; droits effectifs pour chaque sorte d'espace et chaque niveau.
- Refus des types interdits (HTML, SVG, exécutable renommé en .pdf) ; nom de fichier hostile neutralisé.
- Envoi découpé : assemblage exact (SHA-256), reprise, refus si la taille annoncée est dépassée, nettoyage des envois abandonnés.
- Versions : numérotation, téléchargement d'une ancienne version, rétablissement.
- Corbeille : suppression d'un dossier avec contenu, restauration, purge à 30 jours (fichiers supprimés du disque).
- Recherche limitée aux espaces visibles.
- Parcours Playwright ordinateur et téléphone : créer un dossier, envoyer un gros fichier découpé, nouvelle version, rechercher, corbeille et restauration.

## 7. Laissé au constructeur

Disposition, libellés, icônes par type de fichier, ordre de tri par défaut (dossiers d'abord, puis nom).
