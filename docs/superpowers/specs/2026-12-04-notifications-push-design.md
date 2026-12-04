# Lot 3b — Notifications push : conception

Statut : rédigé le 04/12/2026 ; en attente d'approbation.
Références : lot 3 (Notifier, préférences « alerte du navigateur », `/sw.js`) ; lot 4c (alertes par conversation) ; PLAN.md lot 10 (PWA), dont ce lot avance une partie.

## 1. Intention

Être alerté d'un nouveau message (et des autres notifications qui ont l'alerte activée) **comme avec WhatsApp** : téléphone verrouillé, navigateur fermé. Aujourd'hui l'alerte n'apparaît que si l'intranet est ouvert et visible.

Décision de l'utilisateur (« option A ») : la notification dit **qui** écrit et **où**, jamais le texte du message. C'est déjà la forme des notifications existantes : « Nouveau message de Awa Koné dans Chantier Cocody ».

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Notifications push (Web Push, RFC 8030/8291/8292) sur Android, PC (Chrome, Edge, Firefox) et iPhone (iOS 16.4+, intranet ajouté à l'écran d'accueil).
- Activation par appareil depuis *Mon profil › Notifications* ; désactivation ; liste « Appareils qui reçoivent les alertes » avec suppression.
- Mêmes règles qu'aujourd'hui : un type est envoyé en push si son « alerte du navigateur » est cochée ; une conversation dont les alertes sont coupées n'envoie rien ; une seule notification par conversation tant qu'elle n'est pas lue (règle du lot 4a).
- Toucher la notification ouvre la page concernée (conversation, évènement).
- Installable sur l'écran d'accueil (manifeste minimal + icônes), condition d'Apple pour le push sur iPhone.

**Non-objectifs** : aperçu du texte des messages (option B écartée) ; mode hors ligne / cache (lot 10) ; notifications natives d'application mobile ; badges de compteur sur l'icône.

**Anti-objectifs**
- Le texte d'un message qui sort du serveur.
- Un serveur qui envoie des requêtes à une adresse choisie par un utilisateur (SSRF) : seuls les services push connus sont acceptés.
- Une alerte en double (push + alerte de l'onglet ouvert) ou une alerte reçue sur l'appareil d'une autre personne après changement d'utilisateur.
- L'envoi d'un message ralenti par les envois push.

## 3. Contraintes

Mutualisé Likuid, PHP natif, pas de processus permanent ; HTTPS obligatoire (déjà exigé) ; CSP stricte ; extensions supposées : openssl, curl (vérifiées par le workflow de déploiement).

## 4. Approche

| Choix | Retenu | Écarté | Raison |
|---|---|---|---|
| Envoi | **Implémentation native** (openssl + curl, ~200 lignes) : clé VAPID ES256, chiffrement aes128gcm, envois parallèles `curl_multi` | Bibliothèque `minishlink/web-push` | Elle ajoute 17 paquets et exige un client HTTP supplémentaire ; tout le nécessaire est dans PHP 8.2. Correction vérifiée par le **vecteur de test officiel de la RFC 8291** (annexe A). |
| Moment de l'envoi | **Après la réponse** (`fastcgi_finish_request` / `litespeed_finish_request`), rattrapage par `cron:run` | Envoi pendant la requête ; CRON seul | L'expéditeur n'attend pas ; le CRON seul donnerait jusqu'à 5 min de retard. |
| Clés VAPID | **Générées automatiquement** au premier besoin, stockées dans `settings` | Saisie dans `.env` | Aucune manipulation pour l'administrateur. Une fuite de la base permettrait seulement d'envoyer des alertes aux abonnés. |

## 5. Conception

### 5.1 Données (migration 0010)
- `push_subscriptions` : `id`, `user_id` (FK CASCADE), `endpoint` VARCHAR(500), `endpoint_hash` CHAR(64) UNIQUE, `p256dh` VARCHAR(100), `auth` VARCHAR(40), `device_label` VARCHAR(100) (déduit du navigateur : « Chrome sur Android »…), `created_at`, `last_success_at` NULL.
- `notifications.push_status` ENUM('none','pending','sent') DEFAULT 'none' + index (`push_status`, `created_at`).

### 5.2 Règles
- **Abonnement** : `POST /api/push/subscriptions` (session + CSRF) ; l'endpoint doit être en `https://` sur un hôte connu : `fcm.googleapis.com`, `updates.push.services.mozilla.com`, `*.push.apple.com`, `*.notify.windows.com`. Un endpoint déjà connu est **réattribué** à l'utilisateur courant (appareil partagé : l'ancien titulaire ne reçoit plus rien). Au plus 10 appareils par personne (le plus ancien est retiré).
- **Désabonnement** : `DELETE` (même appareil) ; suppression depuis la liste des appareils ; **à la déconnexion**, l'abonnement de l'appareil est supprimé (le navigateur l'envoie avec le formulaire de déconnexion).
- **File** : `Notifier::notify` marque `push_status = 'pending'` si l'alerte du type est active et que la personne a au moins un appareil. Envoi après la réponse ; `cron:run` envoie le reste. Une notification de plus de 15 minutes n'est plus envoyée (marquée `sent`).
- **Contenu chiffré** : `{"title":"Kibarou Groupware","body":<titre de la notification>,"url":<lien interne>,"tag":"kb-<id>"}`. TTL 1 h ; urgence `normal` (`high` pour `calendar.reminder`).
- **Résultats** : 201 → `last_success_at` ; 404/410 → abonnement supprimé ; autre erreur → journal, pas de nouvel essai.
- **Pas de doublon** : l'onglet ouvert et le push utilisent la même étiquette `kb-<id>` : le second remplace le premier sans nouvelle sonnerie.
- **Audit** : ajout et suppression d'un appareil (sans endpoint).

### 5.3 Interface
- *Mon profil › Notifications* : bouton « Activer les alertes sur cet appareil » (permission + abonnement) ; « Désactiver sur cet appareil » ; liste des appareils (libellé, date d'ajout, dernière réception, bouton Retirer).
- iPhone hors écran d'accueil : explication « Partager → Sur l'écran d'accueil, puis ouvrez l'intranet depuis l'icône ».
- `/manifest.webmanifest` (nom, icônes 192/512 et `apple-touch-icon` 180, `display: standalone`, couleur Kibarou).
- `/sw.js` : évènement `push` → `showNotification` ; clic inchangé.

## 6. Tests attendus (Review Focus)
1. Chiffrement : sortie identique au vecteur de la RFC 8291 (annexe A) ; JWT VAPID vérifiable avec la clé publique.
2. SSRF : endpoint `http://`, IP, hôte inconnu, `fcm.googleapis.com.evil.com` → refusés.
3. Pas de texte de message dans le contenu envoyé ; type dont l'alerte est décochée, conversation coupée → rien.
4. 410 → abonnement supprimé ; notification de plus de 15 min → non envoyée ; envoi unique.
5. Appareil réattribué au nouvel utilisateur ; déconnexion → abonnement supprimé.

## 7. Laissé au constructeur
Découpage en tâches, noms des classes (`app/Modules/Notifications/Push*`), libellés d'appareils, icônes (dérivées du logo existant).
