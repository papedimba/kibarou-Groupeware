# Lot 7 — Documents : plan

Conception : `docs/superpowers/specs/2026-12-06-documents-7-design.md` (approuvée).

1. Migration 0015 : `doc_spaces`, `doc_space_members`, `doc_folders`, `doc_files`, `doc_versions`, `doc_uploads`, `doc_follows`, `doc_history` ; espace Entreprise ; permissions `documents.use`, `documents.manage_company` ; module activé.
2. `DocumentService` (tests d'abord : `DocumentServiceTest`) : rôle effectif par sorte d'espace et archivage ; dossiers (profondeur, doublons, déplacement) ; fichiers (contrôle du type, stockage, versions, rétablissement) ; corbeille, restauration, purge ; envoi découpé ; recherche, récents ; suivi et notifications.
3. Cœur : `Request::body()` (corps brut), `Response::$file` (envoi en flux, jamais en mémoire).
4. `DocumentController`, routes, vues `documents/*`, `documents.js` (envoi découpé, progression, reprise, glisser-déposer), CSS, menu.
5. Projet : « Documents du projet » ; administration : espace disque par espace ; `cron:run` : purge ; notification `document.added` ; audit `document.purged`.
6. `DocumentPagesTest`, parcours `tests/e2e/documents.js` ; documentation ; relecture indépendante ; livraison (zip + `8-maj-documents.sql`).
