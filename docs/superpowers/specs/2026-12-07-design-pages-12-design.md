# Lot 12 — Même design que l'accueil sur toutes les pages : conception

Statut : proposé le 07/12/2026, en attente de validation.
Demande : « pour les autres pages, respecter le même design que la page d'accueil ».
Référence : accueil du lot 11 ; captures des pages actuelles (Tâches, Documents, Demandes, Calendrier).

## 1. Constat
Les pages partagent déjà le menu, l'en-tête et la recherche de l'accueil. Ce qui leur manque, c'est la signature de l'accueil :
- titre nu en noir (`<h1>`), sans le bandeau bleu nuit ni l'icône colorée du module ;
- aucun chiffre-clé en haut de page (l'accueil en a 4) ;
- onglets soulignés et listes en lignes simples, alors que l'accueil utilise des cartes blanches arrondies avec un titre à icône ;
- couleurs des modules (bleu Messagerie, vert Calendrier, orange Tâches, violet Demandes…) visibles seulement sur l'accueil.

## 2. Objectifs, non-objectifs
**Objectifs** : un en-tête de page commun, aux couleurs du module ; les mêmes cartes, onglets et badges partout ; aucun changement de
fonctionnement (mêmes liens, mêmes formulaires, mêmes droits).
**Non-objectifs** : changer les écrans de la messagerie (déjà conçus comme une application), refaire le calendrier (grille), nouveaux
filtres ou fonctions.

## 3. Contraintes
CSP stricte, WCAG AA (contraste, 44 px), téléphone d'abord, une seule page serveur ; un **partial commun** (`partials/page_head`) plutôt
que 50 copies, pour que les pages restent cohérentes par la suite.

## 4. Choix à valider

| # | Question | Proposé | Alternative |
|---|---|---|---|
| 1 | **En-tête des pages** | **Bandeau compact bleu nuit** (même dégradé que l'accueil, ~96 px) : icône colorée du module, titre, phrase d'aide d'une ligne, bouton principal (« Nouvelle tâche »…) à droite. Les formulaires et pages de détail gardent un en-tête blanc simple avec l'icône colorée, pour ne pas écraser le contenu. | Grand bandeau comme l'accueil sur toutes les pages (repousse le contenu, surtout sur téléphone) |
| 2 | **Chiffres-clés en haut des listes** | Oui, **2 à 4 cartes-compteurs cliquables** dans le bandeau, qui filtrent la liste : Tâches (en retard · aujourd'hui · à faire), Demandes (à valider · en attente · approuvées ce mois), Documents (récents cette semaine), Annonces (non lues · à confirmer), Projets (en cours · en retard), Réunions (à venir · comptes rendus à faire). | Pas de compteurs hors de l'accueil |
| 3 | **Onglets** | **Pastilles arrondies** (comme les boutons du carrousel) avec le nombre entre parenthèses, au lieu du soulignement ; défilables sur téléphone. | Garder les onglets soulignés actuels |
| 4 | **Étendue** | **Tous les modules et l'administration** en un seul lot (en-tête, cartes, onglets, badges) ; messagerie : en-tête seulement sur ses pages annexes (recherche, salons) ; calendrier : en-tête et navigation, grille inchangée. | Modules seulement ; l'administration plus tard |

## 5. Conception
- **Partial `page_head`** : `icon`, `tone` (couleur du module, la même que sur la tuile de l'accueil), `title`, `lead`, `actions`, `counters`,
  `variant` (`band` pour les listes, `plain` pour les formulaires et les détails). Fil d'Ariane inchangé.
- **Couleurs** : une seule table module → icône + couleur (`config/modules.php`), lue par l'accueil, le menu et les en-têtes.
- **Cartes** : listes et formulaires dans `.card` arrondie (déjà le cas) avec le titre de section `.kb-home-card-title` (icône + titre).
- **Badges d'état** harmonisés (même pastille que « Information » sur l'accueil) : à faire, en cours, terminée, en attente, approuvée…
- **Téléphone** : bandeau de 72 px, compteurs en ligne défilable, bouton principal en icône + texte court.
- Pages d'erreur, connexion et installation : inchangées.

## 6. Tests attendus
PHPUnit : chaque page de module affiche son en-tête (titre, compteurs justes et filtrés par droits) ; un compteur pointe vers la
liste filtrée correspondante. Playwright : tour de toutes les pages sur ordinateur et téléphone — aucun défilement horizontal, cibles de
44 px, contraste, aucune erreur console ni CSP ; captures avant/après.
