# Lot 8 — Annonces : conception

Statut : rédigé le 07/12/2026 ; en attente d'approbation.
Références : PLAN.md (lot 8 : ciblage par service, publication différée, expiration, accusés de lecture) ; services et sous-services (lots 1-2) ; notifications, récapitulatif email et push (lots 3, 3b) ; pièces jointes contrôlées de la messagerie (lot 4b) ; module `announcements` déjà déclaré (désactivé) en base.

## 1. Intention

Remplacer le panneau d'affichage, l'email « à tous » et le message WhatsApp de la direction par un seul canal officiel : une annonce arrive aux bonnes personnes, reste visible le temps utile, et l'auteur sait qui l'a lue — surtout pour une consigne de sécurité de chantier ou une note de service.

## 2. Objectifs, non-objectifs, anti-objectifs

**Objectifs**
- Rédiger une annonce (titre, texte, pièces jointes), l'enregistrer en brouillon, la publier tout de suite ou à une date et heure choisies, avec une date d'expiration facultative.
- Cibler : toute l'entreprise ou un ou plusieurs services.
- Annonce **importante** : demande à chaque destinataire de confirmer « J'ai pris connaissance ».
- Accueil : les annonces en cours en tête de page ; une annonce importante non confirmée reste en bandeau jusqu'à la confirmation.
- Menu **Annonces** : en cours, archives (expirées), mes brouillons et programmées ; recherche dans les titres et textes.
- Suivi pour l'auteur : nombre de destinataires, lus, confirmés, liste des personnes qui n'ont pas encore lu ou confirmé ; bouton « Relancer » (une notification de rappel aux retardataires).
- Épingler une annonce en tête (durée limitée par l'expiration).
- Modifier une annonce publiée (mention « modifiée le… ») ; la retirer (dépubliée, gardée pour l'auteur et l'audit).

**Non-objectifs (lot 8)** : commentaires et réactions (la messagerie s'en charge), sondages, traduction, annonces vers l'extérieur, ciblage par rôle ou par fonction, éditeur de mise en forme riche (texte simple avec liens et retours à la ligne, comme la messagerie).

**Anti-objectifs**
- Une annonce visible (ou une pièce jointe téléchargeable) par quelqu'un hors du public visé.
- Une annonce programmée qui part en avance, ou deux fois.
- Le texte de l'annonce dans un email ou une notification push (seulement le titre, comme pour la messagerie).

## 3. Contraintes

Celles des lots précédents (mutualisé Likuid, PHP natif, CSP stricte, sans JavaScript obligatoire, WCAG AA, 44 px, ~50 utilisateurs). La publication différée s'appuie sur `cron:run` (toutes les 5 minutes) : une annonce programmée part au plus 5 minutes après l'heure prévue.

## 4. Choix à valider

| # | Question | Proposé | Alternative |
|---|---|---|---|
| 1 | **Qui publie ?** | **Direction et administrateurs** pour toute l'entreprise ou n'importe quel service (permission `announcements.publish_all`) ; **chef de service** pour son service et ses sous-services seulement (`announcements.publish`). Les collaborateurs lisent. | Tout le monde propose, un responsable valide avant publication |
| 2 | **Ciblage** | Toute l'entreprise, ou un ou plusieurs services — **un service inclut ses sous-services**. Le public est figé au moment de la publication (un nouvel arrivant dans le service voit quand même les annonces en cours du service). | Liste de personnes au choix en plus des services |
| 3 | **Lecture et confirmation** | Lecture enregistrée automatiquement à l'ouverture de l'annonce ; pour une annonce **importante**, bouton « J'ai pris connaissance » obligatoire, bandeau à l'accueil jusqu'à confirmation. L'auteur et la direction voient qui a lu / confirmé. | Seulement un compteur de lectures, sans noms |
| 4 | **Alertes** | Annonce normale : notification dans l'application et email en récapitulatif quotidien. Annonce importante : notification push et **email immédiat** (titre seulement), non désactivables par l'utilisateur. | Email immédiat pour toutes les annonces |

## 5. Conception

### 5.1 Données (migration 0016)

- `announcements` : `id`, `title` (150), `body` (texte, 10 000 caractères), `important`, `pinned`, `audience` ENUM('all','departments'), `status` ENUM('draft','scheduled','published','withdrawn'), `publish_at`, `published_at`, `expires_at` NULL, `author_id`, `edited_at`, `reminded_at`, `created_at`, `updated_at`.
- `announcement_departments` : (`announcement_id`, `department_id`) — services choisis.
- `announcement_recipients` : (`announcement_id`, `user_id`) PK, `read_at` NULL, `acknowledged_at` NULL — public calculé et figé à la publication (sous-services inclus, comptes actifs).
- `announcement_attachments` : comme les pièces jointes des tâches (photos réduites, PDF, .docx, .xlsx ; 6 Mo ; 5 au plus).
- Permissions `announcements.publish` (chef de service), `announcements.publish_all` (administrateur, directeur) ; tous les rôles lisent (`announcements.view`) ; module `announcements` activé ; types de notification `announcement.published` (récapitulatif), `announcement.important` (immédiat, obligatoire), `announcement.reminder`.

### 5.2 Règles

- Lecture : destinataire, auteur, ou `announcements.publish_all` ; 404 sinon (page, pièce jointe, recherche).
- Nouveaux comptes : ajoutés au public des annonces en cours qui les visent (entreprise ou leur service) lors du rapprochement de `cron:run`, sans notification rétroactive pour les annonces de plus de 7 jours.
- Publication différée : `cron:run` publie les annonces dont l'heure est passée, une seule fois (verrou sur la ligne) ; heure saisie et affichée à l'heure de Bamako.
- Expiration : l'annonce passe en archives, sort de l'accueil et des bandeaux ; elle reste consultable par son public.
- Modification après publication : titre, texte, pièces jointes, expiration, épinglage ; le public ne change pas ; pas de nouvelle notification (sauf passage en « importante », qui demande alors confirmation à tous).
- Retrait : l'annonce disparaît pour le public ; noté au journal d'audit.
- Relance : seulement pour une annonce publiée et non expirée, au plus une fois par 24 h.

### 5.3 Interface

- **Accueil** : bandeau des annonces importantes non confirmées (bouton « J'ai pris connaissance ») ; carte « Annonces » avec les 3 plus récentes (épinglées d'abord), pastille « Nouveau » pour les non lues.
- **Menu Annonces** (pastille du nombre non lu) : onglets « En cours », « Archives », et pour les rédacteurs « Mes brouillons et programmées » ; bouton « Nouvelle annonce ».
- **Formulaire** : titre, texte, pièces jointes, public (Toute l'entreprise / services à cocher, limités à ce que l'on peut viser), importante, épinglée, publication (maintenant / à une date), expiration ; « Enregistrer le brouillon » ou « Publier » / « Programmer ».
- **Annonce** : texte, pièces jointes, auteur, date ; pour l'auteur et la direction, bloc « Suivi » (lus, confirmés, listes nominatives, « Relancer »).

## 6. Tests attendus

- Droits de publication (chef de service limité à ses services et sous-services) ; lecture 404 hors public, pièces jointes comprises.
- Public figé, sous-services inclus, comptes inactifs exclus ; nouvel arrivant ajouté.
- Publication programmée exactement une fois par `cron:run`, jamais avant l'heure ; expiration.
- Lecture automatique, confirmation, bandeau qui disparaît ; relance limitée.
- Notifications : type selon l'importance, sans le texte ; pas à l'auteur.
- Parcours Playwright ordinateur et téléphone : publier une annonce importante pour un service, la confirmer sur téléphone, suivi de l'auteur.

## 7. Laissé au constructeur

Disposition, libellés, icônes, longueur des extraits à l'accueil.
