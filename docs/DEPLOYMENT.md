# Déploiement sur l'hébergement mutualisé Likuid

Cible : `https://gw.kibarouconstruction.com`. Les points marqués **[à vérifier]** dépendent du plan Likuid
(voir PLAN.md §1).

## 1. Prérequis

- PHP ≥ 8.2 avec `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, `curl` (notifications push), `json` (et `intl` recommandé) **[à vérifier]**
- MySQL 8+ ou MariaDB 10.4+ : une base vide en `utf8mb4_unicode_ci` et un utilisateur dédié avec les droits sur cette base uniquement
- Apache avec `mod_rewrite` et `.htaccess` autorisés **[à vérifier]**
- Certificat TLS actif sur le sous-domaine (Let's Encrypt via le panneau)
- Une boîte email d'envoi (SMTP) pour `noreply@kibarouconstruction.com`

## 2. Préparer le paquet (sur un poste disposant de PHP et Composer)

```bash
git clone https://github.com/papedimba/kibarou-Groupeware.git && cd kibarou-Groupeware
composer install --no-dev --optimize-autoloader
```
Le dossier `vendor/` doit être livré avec l'application (aucune commande n'est nécessaire sur le serveur).

## 3. Envoi des fichiers

### Option A — racine web modifiable (recommandée)
1. Envoyer tout le projet (y compris `vendor/`) dans un dossier **hors** de la racine publique, ex. `~/kibarou-groupware/`.
2. Dans le panneau Likuid, faire pointer le sous-domaine `gw` vers `~/kibarou-groupware/public`.

### Option B — racine web imposée
Envoyer le projet dans la racine du sous-domaine. Le `.htaccess` racine redirige toutes les requêtes vers `public/`
et rien d'autre n'est servi. Vérifier après l'envoi que `https://gw.kibarouconstruction.com/.env` et
`/composer.json` renvoient bien une erreur 404 ou 403.

### Droits
`storage/` et ses sous-dossiers doivent être accessibles en écriture par PHP (755 pour les dossiers, 644 pour les fichiers ;
pas de 777). Le fichier `.env` : 600 ou 640.

## 4. Configuration

Copier `.env.example` en `.env` (à la racine du projet, jamais dans `public/`) et renseigner :
`APP_URL`, `DB_*`, `MAIL_*`, `APP_TIMEZONE`, et laisser `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE=true`.

**`APP_TIMEZONE` est indispensable au calendrier** (heures affichées, rappels de 7 h et de 18 h) : fuseau de l'entreprise au
format IANA : **`Africa/Abidjan`** (confirmé par l'entreprise ; UTC+0 sans heure d'été, valeur par défaut). Le changer après
des saisies décalerait l'affichage des évènements déjà enregistrés.

Rythme d'interrogation de la messagerie (facultatif, en millisecondes) : `CHAT_POLL_ACTIVE_MS` (3000), `CHAT_POLL_IDLE_MS`
(10000), `CHAT_POLL_BACKGROUND_MS` (30000). Si Likuid signale une charge trop élevée, augmenter d'abord `CHAT_POLL_IDLE_MS`.
Seuil d'alerte de l'espace occupé par les pièces jointes : `CHAT_STORAGE_WARN_MB` (2000).

## 5. Installation de la base et du premier compte

### Avec SSH
```bash
php bin/console migrate
php bin/console admin:create      # interactif : le mot de passe n'apparaît ni à l'écran ni dans l'historique
```

### Sans SSH (FTP uniquement)
1. Générer un jeton aléatoire d'au moins 32 caractères (ex. sur un poste : `php -r "echo bin2hex(random_bytes(24));"`)
   et le placer dans `.env` : `INSTALL_TOKEN=...`
2. Ouvrir `https://gw.kibarouconstruction.com/install?token=<jeton>` : les migrations s'exécutent, puis le formulaire
   de création du super administrateur s'affiche.
3. Après création, l'assistant répond 404. **Supprimer la ligne `INSTALL_TOKEN` du `.env`.**

## 6. Tâche CRON

Une seule entrée, toutes les 5 minutes **[à vérifier : syntaxe et chemin de PHP dans le panneau Likuid]** :
```
*/5 * * * * /usr/bin/php /home/<compte>/kibarou-groupware/bin/console cron:run >/dev/null 2>&1
```
Elle envoie les emails en file et applique la politique de conservation. Si elle ne tourne pas depuis plus de
30 minutes, le tableau de bord d'administration affiche une alerte.

## 6 bis. Mise en ligne en un clic (GitHub Actions, SSH)

Le bouton **Actions › Déployer › Run workflow** (fichier `.github/workflows/deploy.yml`) lance les tests, construit
l'application sans les outils de développement, envoie les fichiers par SSH (`rsync`) puis exécute
`bin/console migrate` et `cron:run` sur le serveur. Le `.env` et le contenu de `storage/` du serveur ne sont jamais
écrasés ni supprimés. Si un test échoue, rien n'est envoyé.

**Préparation, une seule fois :**
1. **Première installation** faite à la main (§3 à §6) : base, `.env`, premier super administrateur, CRON.
2. **Clé SSH dédiée au déploiement**, créée sur votre poste (jamais celle de votre compte personnel) :
   `ssh-keygen -t ed25519 -C deploiement-kibarou -f kibarou_deploy` → ajouter `kibarou_deploy.pub` aux clés autorisées du
   compte SSH dans le panneau Likuid.
3. **Empreinte du serveur** : `ssh-keyscan -p <port> <hôte>` ; comparer avec l'empreinte affichée par Likuid avant de
   l'utiliser.
4. **Secrets GitHub** (Settings › Secrets and variables › Actions › New repository secret) — jamais dans un message ni
   dans le code :

| Secret | Contenu |
|---|---|
| `SSH_HOST` | Nom du serveur SSH Likuid |
| `SSH_USER` | Identifiant SSH |
| `SSH_PORT` | Port SSH (facultatif, 22 par défaut) |
| `SSH_PRIVATE_KEY` | Contenu du fichier `kibarou_deploy` (clé privée) |
| `SSH_KNOWN_HOSTS` | Résultat de `ssh-keyscan` (étape 3) |
| `DEPLOY_PATH` | Dossier de l'application sur le serveur, ex. `/home/<compte>/kibarou-groupware` (celui qui contient `public/`) |
| `PHP_BIN` | Commande PHP 8.2+ du serveur si `php` n'est pas la bonne version, ex. `/usr/local/bin/php8.2` (facultatif) |

5. Le bouton n'apparaît dans l'onglet *Actions* que lorsque le fichier du workflow est sur la **branche principale** du dépôt.
   Au moment du clic, choisir la branche à déployer.

**En cas de problème** : le journal de l'exécution indique l'étape en échec (tests, connexion, envoi, migration).
Pour revenir en arrière, relancer le bouton sur la version précédente (les migrations ne sont pas annulées : elles ne font
qu'ajouter des tables ou des colonnes).

## 7. Mises à jour

1. **Sauvegarder la base et les fichiers** (§8).
2. Préparer le nouveau paquet (`composer install --no-dev`), l'envoyer en écrasant `app/`, `config/`, `database/`,
   `public/`, `routes/`, `vendor/`, `bin/` (ne jamais écraser `.env` ni `storage/`).
3. Appliquer les migrations : `php bin/console migrate` (SSH), ou temporairement via CRON
   (`php .../bin/console migrate` une fois). L'assistant `/install` n'applique les migrations que lors de l'installation initiale.

## 8. Sauvegarde et restauration

**À sauvegarder** : la base de données, `storage/private/` (fichiers des utilisateurs), `.env` et la **clé de chiffrement**.

- **Base (automatique, lot 10)** : `cron:run` fait chaque nuit, après 2 h (heure de `APP_TIMEZONE`), un export SQL en PHP
  (sans `mysqldump`), compressé puis chiffré (AES-256-GCM), dans `storage/private/backups/`. Conservation : les 14 dernières,
  puis une par semaine sur 8 semaines. En cas d'échec, les super administrateurs reçoivent un email (une fois par jour).
  *Administration › Sauvegardes* (super administrateur, mot de passe redemandé) : liste, téléchargement, « Lancer maintenant ».
- **Clé de chiffrement** : `APP_KEY` du `.env` (64 caractères hexadécimaux) ou, à défaut, `storage/private/app.key`
  (créé automatiquement). **Sans elle, les sauvegardes sont illisibles** : téléchargez-la une fois depuis
  *Administration › Sauvegardes* et gardez-la hors du serveur (coffre de mots de passe, clé USB au bureau), **séparément**
  des fichiers de sauvegarde. Elle chiffre aussi les secrets de double authentification : ne jamais la changer.
- **Fichiers** (`storage/private/`) : par la sauvegarde de l'hébergeur (JetBackup dans cPanel : *Fichiers › JetBackup*).
  Vérifier dans cPanel que les sauvegardes du compte sont actives, leur fréquence et leur durée de conservation **[à confirmer avec Likuid]**,
  et rapatrier au moins une fois par mois une archive de `storage/private/` hors serveur.
- **Rapatriement hors serveur** : télécharger chaque semaine la dernière sauvegarde de la base (page Sauvegardes) sur un poste du bureau.

**Restauration** (à tester au moins une fois par trimestre, sur une base de recette si possible) :
1. Mettre l'application en maintenance (renommer temporairement `public/index.php`).
2. Avec SSH : `php bin/console backup:restore storage/private/backups/kibarou-AAAAMMJJ-HHMMSS.sql.gz.kb`
   (demande de taper `RESTAURER` ; remplace toutes les tables présentes dans la sauvegarde).
   Sans SSH : sur un poste avec PHP, l'application et la clé (`APP_KEY` dans `.env`), `php bin/console backup:decrypt <fichier.kb> sauvegarde.sql`,
   puis import de `sauvegarde.sql` dans phpMyAdmin. **Supprimer** `sauvegarde.sql` (en clair) aussitôt après.
3. Restaurer `storage/private/` depuis JetBackup (même date que la base, autant que possible) et `.env`.
4. `php bin/console migrate` si la sauvegarde est antérieure à une mise à jour.
5. Remettre `index.php` et vérifier la connexion d'un administrateur. Les sessions ne sont pas sauvegardées : tout le monde se reconnecte.

## 9. Checklist de mise en production

- [ ] PHP ≥ 8.2 et extensions vérifiés (`phpinfo()` temporaire, **supprimé** ensuite)
- [ ] Limites d'envoi : `upload_max_filesize` ≥ 6M et `post_max_size` ≥ 8M (fichier `public/.user.ini` fourni ; sinon à régler dans le panneau Likuid)
- [ ] Extension GD avec prise en charge WebP active (photos de profil et de la messagerie) ; sans elle, l'envoi de photo est refusé avec un message clair
- [ ] Extensions `fileinfo`, `exif` et `zip` actives (contrôle des pièces jointes ; sans `zip`, les .docx/.xlsx sont refusés)
- [ ] `php bin/console cron:run` exécuté une fois après la migration 0008 : les salons de service sont créés
- [ ] Quota disque de l'hébergement connu et seuil `CHAT_STORAGE_WARN_MB` réglé en conséquence ; `storage/private/chat` inclus dans la sauvegarde
- [ ] Limites Likuid obtenues par écrit (CPU, processus, connexions SQL, requêtes/heure) et reportées dans PLAN.md
- [ ] HTTPS actif, redirection HTTP → HTTPS effective, HSTS présent (indispensable aussi aux alertes du navigateur et au service worker `/sw.js`)
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE=true`
- [ ] `/.env`, `/composer.json`, `/storage/logs/`, `/database/` inaccessibles depuis le web (403/404)
- [ ] Base créée en utf8mb4 avec un utilisateur aux droits limités à cette base
- [ ] Premier super administrateur créé ; `INSTALL_TOKEN` supprimé du `.env`
- [ ] CRON configuré ; « dernière exécution » visible et récente dans l'administration
- [ ] Email de test reçu (réinitialisation de mot de passe d'un compte de test)
- [ ] Services, fonctions et comptes réels créés (aucune donnée de démonstration : `seed:demo` est refusé en production)
- [ ] Migration 0018 appliquée ; *Administration › Sauvegardes* : « Lancer une sauvegarde maintenant » réussit
- [ ] Clé de chiffrement téléchargée et rangée hors du serveur, séparément des sauvegardes
- [ ] Le lendemain : sauvegarde de la nuit présente ; page *Administration* « État du système » sans point rouge
- [ ] JetBackup (fichiers) actif dans cPanel, fréquence et conservation notées ; restauration testée (§8)
- [ ] Double authentification activée par chaque super administrateur (*Mon profil › Double authentification*)
- [ ] `composer audit` sans vulnérabilité connue
- [ ] Charge de la messagerie mesurée en recette (requêtes/minute dans les journaux d'accès avec 10 à 20 personnes connectées) et comparée aux limites Likuid ; rythme `CHAT_POLL_*` ajusté si besoin
- [ ] Test de fumée Playwright exécuté contre l'environnement de recette (avec `KB_DEMO_EMAIL` / `KB_DEMO_PASSWORD` pour l'échange à deux comptes)

## 10. Développement local

```bash
composer install
cp .env.example .env    # APP_ENV=local, APP_DEBUG=true, SESSION_SECURE=false, DB_* locaux
php bin/console migrate && php bin/console admin:create && php bin/console seed:demo
php -S 127.0.0.1:8080 -t public tests/e2e/router.php
composer test           # nécessite une base de test (voir phpunit.xml : TEST_DB_*)
```
