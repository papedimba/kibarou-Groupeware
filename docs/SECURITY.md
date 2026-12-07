# Sécurité

Référentiel : OWASP Top 10 (2021) et OWASP ASVS niveau 2, adaptés à un intranet de 50 utilisateurs.

## Mesures implémentées (lot 1)

| Risque | Mesure | Où |
|---|---|---|
| Vol de mots de passe | `password_hash()` (bcrypt, coût par défaut), `password_verify()`, nouveau hachage automatique à la connexion si l'algorithme change ; 10 caractères minimum, au moins une lettre et un chiffre, pas l'identifiant ; 72 octets maximum (limite bcrypt) | `AuthService`, `PasswordPolicy` |
| Force brute | 5 échecs par email ou 20 par IP en 15 minutes → refus (429), même avec le bon mot de passe ; temps de réponse homogène (hash factice) | `AuthService::guardThrottle` |
| Énumération de comptes | Message unique « Email ou mot de passe incorrect » ; réponse identique au « mot de passe oublié », que le compte existe ou non | `AuthService`, `AuthController` |
| Fixation et vol de session | Régénération de l'identifiant à la connexion ; cookie `HttpOnly`, `Secure`, `SameSite=Lax` ; seule l'empreinte SHA-256 du jeton est stockée ; expiration après 2 h d'inactivité et 12 h maximum ; sessions fermées à la désactivation, au changement de rôles, au changement de mot de passe | `Session`, `UserService` |
| CSRF | Jeton de 256 bits par session, vérifié en temps constant sur **toute** requête non-GET (champ `_csrf` ou en-tête `X-CSRF-Token`) | `Middleware::csrf` |
| XSS | Échappement systématique `e()` (ENT_QUOTES + ENT_SUBSTITUTE) ; CSP stricte sans `unsafe-inline` ni `unsafe-eval` ; aucun script ou style inline | Vues, `SecurityHeaders` |
| Injection SQL | Requêtes préparées PDO, émulation désactivée ; les recherches `LIKE` échappent `%` et `_` | `Database`, repositories |
| Contrôle d'accès | Permissions vérifiées côté serveur pour chaque route (`perm:`) ; règles par ressource dans les services (un administrateur ne peut ni attribuer `super_admin` ni modifier un super administrateur ; personne ne se désactive soi-même ; au moins un super administrateur actif) ; paramètres d'URL `{id}` limités aux entiers ; un identifiant n'est jamais une preuve d'autorisation | `routes/web.php`, `UserService` |
| Redirection ouverte | Après connexion, seuls les chemins internes sont acceptés | `AuthController::login` |
| Réinitialisation | Jeton aléatoire de 256 bits, empreinte seule en base, usage unique (`FOR UPDATE`), 60 min (72 h pour une activation), 3 demandes par heure, toutes les sessions fermées après réinitialisation | `PasswordResetService` |
| Divulgation d'informations | Erreurs 500 génériques avec référence ; détails uniquement dans `storage/logs` ; `display_errors=0` ; `expose_php=0` | `ErrorHandler`, `public/index.php` |
| Exposition de fichiers | Seul `public/` est servi ; `.htaccess` racine qui redirige vers `public/` ; `Require all denied` dans `app/`, `config/`, `storage/`… ; fichiers cachés, `.env`, `.sql`, `.log` refusés | `.htaccess` |
| Clickjacking, détournement MIME | `frame-ancestors 'none'`, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy: same-origin`, `Permissions-Policy`, HSTS, `Cache-Control: no-store` | `SecurityHeaders` |
| Traçabilité | Journal d'audit : connexions (réussies, échouées, bloquées), déconnexions, création ou modification de comptes et de rôles, activations, révocations, réinitialisations | `AuditLogger` |
| Photos de profil | Taille mesurée (≤ 5 Mo), type détecté par `finfo` (JPEG, PNG, WebP), dimensions ≤ 6000 px, décodage GD obligatoire puis réencodage WebP 256×256 (supprime EXIF/GPS et tout contenu non image) ; stockage `storage/private/avatars`, nom aléatoire ; servies uniquement aux détenteurs de `directory.view` | `AvatarService`, `DirectoryController::photo` |
| Numéro personnel et statut | Visibilité et modification contrôlées côté serveur à chaque requête (la personne, son responsable recalculé à partir de l'organisation courante, `users.manage`) ; mise à jour groupée en tout ou rien ; modifications par un tiers journalisées | `DirectoryController`, `PresenceService` |
| Notifications | Chaque lecture ou ouverture vérifie le destinataire (404 sinon) ; liens internes uniquement ; aucun envoi SMTP pendant une requête ; alerte de sécurité « mot de passe modifié » non désactivable (sauf premier changement imposé) | `Notifier`, `NotificationsController` |
| Interrogation en arrière-plan | Les appels `/api/*` sont « passifs » : ils ne prolongent pas la session (l'expiration après 2 h d'inactivité réelle reste effective) et ne consomment pas les messages flash ; 401/403 JSON arrêtent le script | `Session::start(…, passive)`, `Middleware` |
| Service worker | `/sw.js` limité à l'affichage des alertes et au clic (liens internes) ; CSP `worker-src 'self'` | `public/sw.js`, `SecurityHeaders` |
| Mot de passe temporaire | Jamais journalisé ni stocké en clair : conservé 10 minutes au plus dans la session, chiffré (libsodium secretbox) avec une clé dérivée du jeton du cookie, que la base ne contient pas ; effacé par « Terminé » | `Session::seal`, `UsersController::handover` |
| Installation | Pas de mot de passe dans le code ; premier super administrateur créé en CLI interactif, ou par l'assistant web protégé par `INSTALL_TOKEN` (32 caractères minimum), qui répond 404 dès qu'un super administrateur existe | `Installer` |

## Politique de conservation (appliquée par `cron:run`, toutes les 5 minutes)

| Donnée | Durée |
|---|---|
| Sessions | 2 h d'inactivité, 12 h maximum |
| Tentatives de connexion | 90 jours |
| Liens de réinitialisation | 1 jour après expiration ou utilisation |
| Emails envoyés ou en échec | 30 jours |
| Journal d'audit | 730 jours (`AUDIT_RETENTION_DAYS`) |
| Journaux techniques (`storage/logs`) | Rotation quotidienne ; purge manuelle ou par l'hébergeur (à automatiser au lot 10) |

## Uploads (à partir du lot 2)
Les fichiers iront sous `storage/private/`, hors de la racine web, avec un nom aléatoire et sans extension exécutable.
Contrôles : liste blanche d'extensions **et** de types MIME détectés par `finfo` (jamais celui envoyé par le navigateur),
taille maximale, nom d'origine assaini et stocké en base uniquement, réencodage des images, puis vérification de
l'autorisation à chaque téléchargement (`Content-Disposition: attachment`, `nosniff`).

## Messagerie (lot 4a)
- Conversations **strictement privées** : seuls les membres lisent une conversation (404 sinon), aucun accès administrateur
  au contenu ; un membre ajouté ne voit rien de ce qui précède son arrivée ; un membre parti ne voit plus rien.
- Contenu affiché échappé ; seuls les liens `http(s)` sont rendus cliquables (`rel="noopener noreferrer"`), côté serveur
  comme côté navigateur (construction DOM, jamais `innerHTML`).
- Jeton CSRF exigé sur toutes les écritures, y compris l'API JSON (en-tête `X-CSRF-Token`).
- Limite de 30 messages par minute et par personne (429) ; messages refusés vers un compte désactivé.
- Notifications et emails sans contenu de message ; audit des actions de groupe sans contenu.

## Calendrier (lot 5a)
- On ne lit le titre, le lieu ou la description d'un évènement que si l'on y participe (page, export, notifications sans
  description) ; les autres ne voient qu'« Occupé » dans les disponibilités, et rien pour un évènement privé.
- Seul l'organisateur modifie ou annule ; chacun ne répond que pour soi.
- Lien d'abonnement : 32 octets aléatoires, seule l'empreinte est stockée, lien montré une seule fois, régénération qui
  invalide l'ancien (auditée), 60 requêtes par heure ; il donne accès à l'agenda sans mot de passe (avertissement affiché).

## Salons, accusés de lecture et recherche (lot 4c)
- Un salon est ouvert à toute l'entreprise par nature (on le rejoint et on y lit tout l'historique) ; les conversations
  privées et les groupes restent strictement privés.
- Recherche limitée aux conversations dont on est membre actif, aux messages postérieurs à son arrivée (sauf salons, à
  historique complet) et non supprimés ; caractères `%` et `_` cherchés littéralement ; extrait échappé avant surlignage.
- Positions de lecture renvoyées seulement à un membre actif de la conversation demandée.
- Gestion d'un salon : administrateurs et directeurs sur tous ; chef de service sur ceux qu'il a créés ; actions auditées
  sans contenu. Un salon de service ne se gère pas à la main : il suit l'annuaire.

## Pièces jointes de la messagerie (lot 4b)
- Liste blanche contrôlée sur le **contenu réel** (`finfo`) : photos JPEG/PNG/WebP, `.docx`, `.xlsx`, PDF. Les `.docx`/`.xlsx`
  sont ouverts (`ZipArchive`) : il faut un vrai document Word ou Excel, et tout fichier contenant des macros (`vbaProject.bin`)
  est refusé ; sans l'extension zip, ces formats sont refusés. Anciens `.doc`/`.xls` refusés (macros non détectables simplement).
- Photos décodées puis réencodées en WebP (métadonnées EXIF et GPS supprimées) ; seule la version réduite est conservée.
- Stockage hors de la racine web, nom aléatoire sans extension exécutable ; nom d'origine assaini, gardé en base pour l'affichage.
- Téléchargement : membre actif, message postérieur à son arrivée et non supprimé, sinon 404 ; fichiers toujours servis en
  `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`, cache privé.
- Une pièce jointe ne peut être rattachée qu'au message de son expéditeur, dans sa conversation, une seule fois (verrou en base).
- 6 Mo par fichier, 10 par message, 30 fichiers par minute et par personne.
- Modification et suppression : auteur seulement, 15 minutes au plus après l'envoi, contrôlé par le serveur.

## Durcissement (lot 10)
- **Double authentification facultative** (application TOTP, RFC 6238, SHA-1, 30 s, ±1 pas). Secret chiffré (AES-256-GCM,
  clé de l'application) ; un code déjà utilisé est refusé (`totp_last_step`) ; 10 codes de secours stockés hachés (SHA-256),
  à usage unique ; appareil de confiance 30 jours (cookie `kb_device` HttpOnly, seule l'empreinte du jeton en base).
  Étape de connexion : après le mot de passe, nouvelle session non connectée, 5 minutes et 5 codes au plus ; chaque code faux
  compte comme un échec de connexion (même blocage que le mot de passe). Désactivation : mot de passe + code. Un super
  administrateur peut la retirer d'un compte (audit `user.2fa_reset`, la personne est prévenue). Désactiver ou retirer
  la 2FA oublie aussi les appareils de confiance et les codes de secours. La page « État du système » liste les administrateurs sans 2FA.
- **Sauvegardes** chiffrées (AES-256-GCM, clé dérivée de `APP_KEY` ou `storage/private/app.key`, fichiers 0600) hors du dossier web ;
  téléchargement réservé au super administrateur (`backups.manage`), mot de passe redemandé, chaque téléchargement audité ;
  nom de fichier vérifié par motif strict (pas de chemin). Les sessions ne sont jamais sauvegardées (structure seulement).
- **Hors ligne** : le service worker ne garde que la coque (CSS, JS, polices, icônes, page hors ligne) ; jamais une page,
  une réponse de l'API, une photo ni un fichier (vérifié par `tests/e2e/offline.js`).
- **Surveillance** : alerte email aux super administrateurs si `cron:run` est arrêté depuis plus d'une heure ou si la
  sauvegarde de la nuit échoue (une par jour et par problème).
- `composer audit` (07/12/2026) : aucune vulnérabilité connue.

## Points ouverts / recommandations
- **2FA** : facultative par choix (lot 10) ; fortement recommandée aux super administrateurs.
- **Blocage par email** : 5 échecs (mot de passe ou code) bloquent le compte 15 minutes depuis toutes les adresses IP ;
  quelqu'un qui connaît l'email d'un collègue peut donc le gêner. Compromis accepté (lot 10) ; le journal d'audit montre les tentatives.
- **Changement de mot de passe** (*Mon profil*) : l'ancien mot de passe est vérifié sans limite de tentatives (session déjà ouverte).
- **Adresse IP derrière un proxy** : seul `REMOTE_ADDR` est pris en compte. Si Likuid place un reverse proxy devant
  PHP, la limitation par IP doit lire l'en-tête du proxy de confiance (à vérifier lors du déploiement).
- **PHPStan** à ajouter en CI (non installable dans l'environnement de développement actuel).
- Sauvegardes chiffrées hors serveur : voir `docs/DEPLOYMENT.md`.
- Revue de dépendances : `composer audit` avant chaque mise en production.
