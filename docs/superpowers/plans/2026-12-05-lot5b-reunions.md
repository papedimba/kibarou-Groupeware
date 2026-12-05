# Lot 5b — Réunions : plan d'implémentation

**Goal :** contenu de réunion rattaché à un évènement du calendrier : ordre du jour, convocation, secrétaire, compte rendu (notes, présence, décisions, actions), diffusion, « Mes actions », registre des décisions, impression.

**Architecture :** module `app/Modules/Meetings/` : `MeetingService` (règles, droits, notifications, audit) et `MeetingController` ; `App::meetings()` ; vues `app/Views/meetings/` ; migration `0011`.

**Spec :** `docs/superpowers/specs/2026-12-05-reunions-5b-design.md` (approuvée le 05/12/2026 : « Oui »).

## Global Constraints

- Lecture : participants de l'évènement seulement, sinon 404 (même l'administrateur). Écriture : organisateur ou secrétaire ; secrétaire et réouverture : organisateur seul.
- Compte rendu diffusé verrouillé, sauf statut des actions. Actions notifiées une seule fois, à la diffusion.
- Conflit d'enregistrement : `updated_at` envoyé par le formulaire ; version dépassée → refus.
- Évènement annulé : lecture seule (sauf statut des actions).
- Aucun script ni style inline ; fonctionne sans JavaScript ; WCAG AA ; textes en français.
- Fin : `vendor/bin/phpunit`, `node tests/e2e/smoke.js`, `node tests/e2e/chat-regressions.js`, parcours Playwright des réunions verts.

## Tâches

- [x] 1. Migration 0011, types de notification, libellés d'audit, `App::meetings()`.
- [x] 2. `MeetingService` + `tests/Integration/MeetingServiceTest.php` (droits, ordre du jour, convocation, compte rendu, diffusion, réouverture, conflit, actions, série, annulé).
- [x] 3. Routes, `MeetingController`, vues (liste à onglets, réunion, ordre du jour, compte rendu, impression), lien depuis la page d'évènement, menu, encart du tableau de bord + `tests/Integration/MeetingPagesTest.php` (404 non-participant, registre filtré).
- [x] 4. Parcours Playwright, documentation (PLAN.md, ADMINISTRATION.md), revue finale indépendante, corrections, paquet de livraison.
