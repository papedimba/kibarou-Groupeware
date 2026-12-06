# Lot 8 — Annonces : plan

Conception : `docs/superpowers/specs/2026-12-07-annonces-8-design.md` (approuvée).

1. Migration 0016 : `announcements`, `announcement_departments`, `announcement_recipients`, `announcement_attachments` ; permissions `announcements.view`, `announcements.publish`, `announcements.publish_all` ; module activé.
2. `AnnouncementService` (tests d'abord : `AnnouncementServiceTest`) : services visables, enregistrement (brouillon, publication, programmation, modification), public figé, lecture et confirmation, relance, retrait, `runScheduled` (publication une seule fois, nouveaux arrivants), pièces jointes (contrôle de la messagerie, dossier `announcements`).
3. Notifications `announcement.published`, `announcement.important` (obligatoire), `announcement.reminder` ; audit `announcement.withdrawn` ; `cron:run`.
4. `AnnouncementController`, routes, vues `announcements/*`, menu avec pastille, accueil (bandeau, carte), CSS.
5. `AnnouncementPagesTest`, parcours `tests/e2e/announcements.js` ; documentation ; relecture indépendante ; livraison (zip + `9-maj-annonces.sql`).
