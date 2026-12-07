# Lot 10 — Durcissement et mise en production : conception

Statut : approuvé le 07/12/2026 — choix 2, 3 et 4 tels que proposés ; choix 1 modifié : double authentification **facultative pour tous** (aucune obligation, y compris pour les administrateurs).
Références : PLAN.md (lot 10 : revue de sécurité, tests de charge du polling, sauvegardes automatisées, PWA hors ligne) ; docs/SECURITY.md (points ouverts : 2FA des super administrateurs, IP derrière un proxy, `composer audit`) ; docs/DEPLOYMENT.md §8 (script de sauvegarde chiffrée promis) ; indicateur « en train d'écrire » reporté au lot 10 (lot 4c).

## 1. Intention

Rendre l'intranet sûr à exploiter au quotidien par une petite équipe sans informaticien dédié : un compte administrateur volé ne suffit plus à tout prendre, la base est sauvegardée chaque nuit sans intervention, l'application s'ouvre proprement sur un téléphone sans réseau de chantier, et l'administrateur voit d'un coup d'œil si tout tourne.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Double authentification (application d'authentification, codes à 6 chiffres) avec codes de secours.
- Sauvegarde automatique et chiffrée de la base chaque nuit, conservée sur le serveur hors du dossier web, téléchargeable par un super administrateur ; procédure de restauration écrite et testée.
- Application installée : la coque (styles, scripts, icônes) est gardée sur l'appareil ; sans réseau, une page « Hors ligne » claire au lieu de l'erreur du navigateur.
- Page **État du système** pour les administrateurs : dernière exécution de `cron:run`, emails en attente ou en échec, dernière sauvegarde, espace occupé, version des migrations, réglages à risque (mode debug, HTTPS).
- Revue de sécurité complète et indépendante de toute l'application, avec passe de corrections ; `composer audit` ; test de charge du polling (50 utilisateurs simultanés) avec mesure des temps de réponse.

**Non-objectifs (lot 10)** : consultation hors ligne des données (messages, documents), service temps réel (WebSocket), indicateur « en train d'écrire » (abandonné : le polling à 60 s le rendrait faux), connexion unique (SSO), sauvegarde des fichiers par l'application (voir choix 2).

**Anti-objectifs**
- Un administrateur bloqué hors de l'application sans recours (perte du téléphone).
- Une sauvegarde lisible par quelqu'un qui récupère le fichier sans la clé, ou téléchargeable par une URL publique.
- Des données d'utilisateur gardées en cache sur un téléphone partagé.

## 3. Contraintes

Mutualisé Likuid : pas d'accès root, `exec()`/`mysqldump` peut-être indisponibles (la sauvegarde doit fonctionner en PHP pur), CRON toutes les 5 minutes, quota disque. PHP natif, CSP stricte, WCAG AA, 44 px.

## 4. Choix à valider

| # | Question | Proposé | Alternative |
|---|---|---|---|
| 1 | **Double authentification** | **Obligatoire pour les administrateurs et super administrateurs**, facultative pour tous les autres (activable dans « Mon profil »). Application d'authentification (Google Authenticator, Microsoft Authenticator…) ; 10 codes de secours à usage unique ; option « Se souvenir de cet appareil 30 jours ». Un super administrateur peut réinitialiser la 2FA d'un compte (audit). | Code envoyé par email à chaque connexion |
| 2 | **Sauvegardes** | **Base de données chaque nuit**, chiffrée (AES-256, clé dans `.env`), gardée 14 jours + une par semaine pendant 8 semaines, dans `storage/backups/` ; liste et téléchargement par un super administrateur. **Fichiers** (`storage/private/`) : par la sauvegarde de l'hébergeur (JetBackup cPanel), procédure documentée. | L'application archive aussi les fichiers chaque semaine (lourd sur le quota) |
| 3 | **Hors ligne** | Coque de l'application en cache + page « Vous êtes hors ligne » ; **aucune donnée** d'utilisateur gardée sur l'appareil. | Garder les dernières pages consultées pour les relire hors ligne |
| 4 | **Surveillance** | Page **État du système** (cron, emails, sauvegarde, disque, réglages) + **alerte par email aux super administrateurs** si la tâche planifiée ne tourne plus depuis 1 heure, ou si la sauvegarde de la nuit a échoué. | Page d'état seule, sans alerte |

## 5. Conception

### 5.1 Double authentification
- Migration 0018 : `users.totp_secret` (chiffré avec `APP_KEY`), `users.totp_enabled_at`, table `user_recovery_codes` (hachés), table `trusted_devices` (jeton haché, expiration 30 jours).
- TOTP RFC 6238 (SHA-1, 30 s, 6 chiffres, tolérance ±1 pas) implémenté en PHP (pas de dépendance), anti-rejeu : un code déjà utilisé est refusé.
- Connexion : mot de passe correct → si 2FA active (et appareil non reconnu), étape « Code de vérification » (session intermédiaire, 5 minutes, 5 essais). Personne n'est obligé de l'activer ; la page État du système indique les administrateurs qui ne l'ont pas activée (recommandation).
- QR code dessiné dans le navigateur par une bibliothèque embarquée (qrcode-generator, MIT, sans service externe) + clé affichée pour saisie manuelle.

### 5.2 Sauvegardes
- `cron:run` : une fois par nuit (après 2 h, heure de Bamako), export SQL en PHP (structure + données, par lots), compressé (gzip) puis chiffré (`openssl_encrypt` AES-256-GCM, clé dérivée de `APP_KEY` du `.env` ou, à défaut, de `storage/private/app.key` créé automatiquement) ; rotation automatique.
- Outil de restauration : `php bin/console backup:restore <fichier>` (déchiffre et importe) et `backup:decrypt` (pour importer via phpMyAdmin).
- Page *Administration › Sauvegardes* (super administrateur ; mot de passe redemandé avant un téléchargement) : liste, taille, téléchargement, « Lancer une sauvegarde maintenant ».

### 5.3 Hors ligne
- `sw.js` : précache de la coque versionnée (CSS, JS, icônes, page hors ligne) ; navigation réseau d'abord, page hors ligne en cas d'échec ; jamais de mise en cache des pages ni des réponses de l'API ; nettoyage des anciens caches à l'activation.

### 5.4 État du système
- `cron:run` enregistre son heure de passage ; la page lit : dernier passage, emails en file / en échec (24 h), dernière sauvegarde, taille de la base et de `storage/private/` par dossier, dernière migration, `APP_DEBUG`, HTTPS, version PHP, extensions requises.
- Alerte : email aux super administrateurs (au plus une fois par jour et par problème).

### 5.5 Revue et charge
- Revue de sécurité indépendante de l'ensemble (authentification, droits par module, téléchargements, uploads, CSP, sessions, injections) puis passe de corrections.
- Script de charge `tests/load/poll.php` : 50 sessions qui interrogent `/api/notifications` en parallèle, rapport des temps (médiane, 95e centile) ; résultat noté dans PLAN.md.
- `composer audit` ; documentation : mise en production pas à pas (checklist DEPLOYMENT.md mise à jour), restauration.

## 6. Tests attendus

- TOTP : vecteurs de la RFC 6238 ; anti-rejeu ; codes de secours à usage unique ; appareil de confiance ; réinitialisation auditée.
- Sauvegarde : export → chiffrement → déchiffrement → import sur une base vide redonne les mêmes données ; rotation ; téléchargement refusé sans super administrateur.
- Service worker : page hors ligne servie sans réseau, aucune page de données en cache (Playwright, mode hors ligne).
- État du système : affichage et alerte (une fois par jour).
- Parcours Playwright : activation de la 2FA, connexion avec code, code de secours.

## 7. Laissé au constructeur

Disposition, libellés, ordre de l'export SQL, taille des lots.
