# Lot 13 — Téléphone et messagerie façon maquette : conception

Statut : 4 choix approuvés le 07/12/2026 ; livré.
Demande : maquette de 3 écrans de téléphone (Accueil, Messagerie, Conversation) envoyée le 07/12/2026.

## 1. Constat (maquette ↔ application actuelle)
Déjà en place : compteurs de l'accueil, accès rapides en tuiles colorées, carrousel d'annonces, mes tâches, recherche globale,
pièces jointes (PDF, photos), « vu par », non-lus, barre d'onglets en bas.
Écarts :
- **En-tête téléphone** : barre bleu nuit (menu, logo, cloche avec point rouge, initiales) ; « Bonjour » avec la photo de profil et la
  recherche dans le bandeau.
- **Barre du bas** : « Plus » au lieu de « Profil » ; visible aussi sur la liste des conversations (masquée aujourd'hui dans /chat).
- **Messagerie** : filtres en pastilles Toutes / Non lus (n) / Groupes / Favoris ; point vert « en ligne » ; coches ✓✓ ; bouton crayon.
- **Conversation** : mes bulles en vert clair, celles des autres en blanc sur fond gris-bleu ; carte PDF avec icône rouge ;
  en-tête avec photo, « En ligne », bouton appel ; fiche contact (e-mail, téléphone, service).
- **Mes tâches** sur l'accueil : case à cocher et pastille d'avancement en %.
- Appels vidéo/audio intégrés et messages vocaux : absents.

## 2. Choix à valider

| # | Question | Proposé | Alternative |
|---|---|---|---|
| 1 | **Haut de l'accueil sur téléphone** | Barre bleu nuit (menu, logo, cloche à point rouge, initiales) ; bandeau « Bonjour » avec photo de profil et champ de recherche, **en gardant la photo du siège** en fond | Bandeau clair de la maquette (sans photo du siège) |
| 2 | **Barre du bas** | Accueil · Messages · Agenda · Tâches · **Plus** (feuille avec tous les modules et le profil) ; affichée aussi sur la liste des conversations, masquée dans une conversation ouverte | Garder « Profil » et la barre masquée dans la messagerie |
| 3 | **Messagerie** | Filtres Toutes / Non lus / Groupes / **Favoris** (une petite migration : étoile par conversation) ; point vert « en ligne » (activité < 5 min, sans migration) ; ✓ envoyé / ✓✓ bleu lu en conversation directe ; bulles vertes ; fiche contact avec boutons Message, **Appeler (lien tel:)**, e-mail | Sans Favoris (pas de migration) |
| 4 | **Hors maquette** | Pas d'appels vidéo intégrés ni de messages vocaux dans ce lot (serveur mutualisé : pas de relais WebRTC ; le vocal peut faire un lot à part) ; tâches : **pastille d'état** (À faire, En cours…) à la place du % | Ajouter un champ « avancement % » aux tâches (migration + formulaire) |

## 3. Tests attendus
PHPUnit : filtres de la messagerie (non lus, groupes, favoris et droits), statut en ligne, coches lues, feuille « Plus » selon les droits.
Playwright : téléphone et ordinateur — aucun défilement horizontal, cibles de 44 px, contraste AA, aucune erreur console ni CSP.
