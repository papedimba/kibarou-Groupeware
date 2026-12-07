# Lot 14 — Webmail dans l'intranet : conception

Statut : 4 choix approuvés le 07/12/2026 (domaine kibarouconstruction.com, webmail https://webmail.kibarouconstruction.com) ; livré.
Demande : « Possible d'inclure la messagerie webmail ? » (07/12/2026).

## 1. Constat
Les boîtes mail professionnelles sont hébergées sur le même cPanel Likuid que l'intranet ; le webmail (Roundcube) y est déjà fourni.
Recréer un client mail complet dans l'intranet (lecture IMAP, envoi, pièces jointes, dossiers) serait un très gros chantier, et
obligerait à conserver le mot de passe de chaque boîte : à écarter. Le plus utile : ouvrir le webmail depuis l'intranet, déjà connecté.

## 2. Choix à valider

| # | Question | Proposé | Alternative |
|---|---|---|---|
| 1 | **Niveau d'intégration** | Tuile « Webmail » (accueil, menu, feuille « Plus ») qui ouvre le webmail de cPanel **déjà connecté**, sans retaper le mot de passe : l'intranet demande à cPanel une session pour la boîte de la personne (API cPanel `Session::create_webmail_session_for_mail_user`), dans un nouvel onglet | Lien simple vers le webmail : chacun se connecte avec son mot de passe mail |
| 2 | **Quelle boîte pour qui** | La boîte = l'e-mail du compte intranet s'il est sur le domaine de l'entreprise ; l'administrateur peut indiquer une autre boîte dans la fiche utilisateur (petite migration). Pas de boîte : pas de tuile | Toujours l'e-mail du compte, sans réglage |
| 3 | **Compteur de mails non lus** | Pas dans ce lot : il faudrait lire chaque boîte (IMAP), donc garder les mots de passe | Lot à part si besoin |
| 4 | **Sécurité** | Un jeton d'API cPanel stocké seulement dans le `.env` du serveur (jamais en base ni à l'écran), que vous créez vous-même dans cPanel ; chaque ouverture du webmail inscrite au journal d'audit ; une personne n'ouvre que sa propre boîte | Pas de jeton : lien simple (choix 1, alternative) |

## 3. À vérifier avant de coder
- Que le cPanel de Likuid propose bien cette fonction d'API (versions récentes de cPanel) et accepte les jetons d'API : un essai avec
  votre jeton suffit ; sinon on bascule sur le lien simple.
- Le domaine des boîtes (ex. `@kibarouconstruction.com`) et l'adresse du webmail.

## 4. Tests attendus
PHPUnit : tuile visible seulement avec une boîte ; une personne ne peut ouvrir que sa boîte ; appel cPanel simulé (succès, erreur,
jeton absent → lien simple) ; audit écrit ; jeton jamais présent dans une page. Playwright : tuile et ouverture dans un nouvel onglet.
