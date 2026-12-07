# Lot 15 — Pastille des mails non lus sur la tuile Webmail : conception

Statut : 4 choix approuvés le 07/12/2026 ; livré, compteur actif en production.
Demande : « si des mails sont reçus, la tuile webmail aura une notification ? » (07/12/2026).

## Choix validés
1. Pastille rouge avec le nombre de non-lus de la boîte de réception (tuile de l'accueil, menu, feuille « Plus »).
2. Mise à jour toutes les minutes avec les notifications existantes (`/api/notifications`, champ `mail_unread`).
3. Pas de notification dans la cloche ni de push par mail.
4. Chacun ne voit que sa boîte ; l'intranet compte des fichiers du Maildir (`new/`, et `cur/` sans drapeau `S`), sans lire aucun mail.

## Réglage
`WEBMAIL_MAILDIR` (facultatif) : dossier des boîtes, par défaut `../mail` à côté du dossier de l'application
(`/home/kibarouc/mail` chez Likuid). L'état du système dit si le compteur peut lire ce dossier.
