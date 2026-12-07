# Lot 10 — Durcissement et mise en production : plan

Conception : `docs/superpowers/specs/2026-12-07-durcissement-10-design.md`.

1. Migration 0018 (colonnes TOTP, codes de secours, appareils de confiance, permission `backups.manage`).
2. `AppKey` (clé maîtresse : `APP_KEY` ou `storage/private/app.key`, chiffrement AES-256-GCM par usage).
3. `BackupService` (export PHP, gzip, chiffrement, rotation 14 + 8, restauration) ; `cron:run` nocturne ; commandes console ; page Sauvegardes.
4. `SystemMonitor` (état du système, alertes CRON et sauvegarde une fois par jour).
5. Service worker : coque en cache, page hors ligne ; test Playwright hors ligne.
6. `TwoFactorService` (RFC 6238, anti-rejeu, codes de secours, appareils de confiance) ; étape `/login/code` ; page Mon profil › Double authentification ; retrait par super administrateur ; tests PHPUnit et Playwright.
7. Test de charge `tests/load/poll.php` ; `composer audit` ; revue de sécurité indépendante puis passe de corrections.
8. Documentation (DEPLOYMENT, SECURITY, ADMINISTRATION, PLAN) ; SQL `livraison/11-maj-durcissement.sql` vérifié en mode strict ; paquet zip.
