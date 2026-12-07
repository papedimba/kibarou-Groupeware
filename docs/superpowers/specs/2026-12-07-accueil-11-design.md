# Lot 11 — Nouvel accueil (tableau de bord) : conception

Statut : proposé le 07/12/2026, en attente de validation.
Référence : maquette fournie par l'utilisateur (ordinateur + téléphone) ; accueil actuel (`app/Views/dashboard/index.php`).

## 1. Intention
Faire de l'accueil le point de départ de la journée : en un coup d'œil, ce qui attend la personne (messages, rendez-vous,
tâches, demandes, annonces) et qui est là aujourd'hui ; en un geste, le module voulu. Sur téléphone, une barre d'onglets en bas
comme dans une application.

## 2. Objectifs, non-objectifs
**Objectifs**
- Bandeau « Bonjour, Prénom » avec 4 compteurs cliquables.
- Accès rapides (tuiles colorées par module, selon les droits de la personne).
- Mon agenda du jour, Annonces (carrousel des dernières), Mes tâches, Activité récente, Équipe en ligne (avec bouton « Écrire »).
- Statut du jour (« Où êtes-vous aujourd'hui ? ») gardé, en version compacte dans le bandeau.
- Téléphone : barre d'onglets en bas (Accueil, Messages, Agenda, Tâches, Profil), pastilles de non-lus.
- Retrait du texte périmé « Bientôt : … ».

**Non-objectifs** : personnalisation des tuiles (« Personnaliser » de la maquette), widgets déplaçables, nouveau module « Équipes »
(la maquette l'affiche : chez nous ce sont l'Annuaire et les Projets), météo ou chiffres d'affaires.

## 3. Contraintes
CSP stricte, aucune ressource externe, WCAG AA (contraste, 44 px), chargement rapide sur mobile (une seule page serveur,
aucune requête de plus que le polling actuel), le nom reste « Kibarou Groupware ».

## 4. Choix à valider

| # | Question | Proposé | Alternative |
|---|---|---|---|
| 1 | **Photo du bandeau** | **Une vraie photo de Kibarou** (siège ou chantier) que vous m'envoyez, compressée (WebP, ~80 Ko) ; en attendant, dégradé bleu nuit de la charte. | Pas de photo, dégradé seul |
| 2 | **Les 4 compteurs** | Messages non lus · Rendez-vous aujourd'hui · Tâches en cours · **Demandes à traiter** (validateur) ou **Mes demandes en cours** (autres). « Documents partagés » de la maquette remplacé : ce chiffre ne demande aucune action. | Exactement ceux de la maquette (documents ajoutés cette semaine en 4e) |
| 3 | **Barre de recherche en haut** | **Recherche globale** : personnes, messages, documents, tâches, annonces, chacun selon les droits ; résultats groupés par type. | Pas de recherche globale pour l'instant (chaque module garde la sienne) |
| 4 | **Pourcentages des tâches** | Les tâches n'ont pas d'avancement en % : on affiche **l'état et l'échéance** (« En retard », « Aujourd'hui », « 08/12 ») au lieu d'un faux pourcentage. | Ajouter un champ « Avancement % » aux tâches (saisi par le responsable) |

## 5. Conception
- **Bandeau** : salutation, date du jour, statut du jour compact (menu déroulant), 4 cartes-compteurs (lien vers le module filtré).
- **Accès rapides** : Messagerie, Calendrier, Tâches, Documents, Réunions, Demandes (+ Projets, Annonces, Annuaire si place), selon `can()`.
- **Mon agenda** : évènements du jour (heure, titre, lieu), « Voir l'agenda ».
- **Annonces** : 3 dernières en carrousel accessible (boutons précédent/suivant, pas de défilement automatique), importantes non confirmées en premier.
- **Mes tâches** : 5 prochaines, case « Terminer » directe, état et échéance.
- **Activité récente** : 6 dernières notifications de la personne (déjà filtrées par ses droits), avec icône par type et « il y a 10 min ».
- **Équipe en ligne** : collègues de mon service connectés ou au bureau aujourd'hui (présence existante), bouton « Écrire » vers la conversation privée.
- **Téléphone** : barre d'onglets fixe en bas (5 entrées, 56 px, zone de sécurité de l'iPhone), menu ☰ conservé pour le reste ; compteurs en grille 4 × 1.
- Les blocs vides disparaissent (pas de carte « Aucune tâche » qui encombre) ; un bloc sans droit n'est jamais affiché.

## 6. Tests attendus
PHPUnit : compteurs justes et filtrés par droits (personne sans messagerie, validateur vs non), recherche globale sans fuite
(message d'une conversation dont on n'est pas membre, document d'un espace interdit). Playwright : ordinateur et téléphone,
barre d'onglets, carrousel au clavier, contraste, 44 px, aucune erreur console ni CSP.
