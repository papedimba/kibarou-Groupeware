# Guide d'administration

## Rôles livrés

| Rôle | Accès par défaut |
|---|---|
| Super administrateur | Tout, y compris les rôles et les autres super administrateurs. Au moins un doit toujours rester actif. |
| Administrateur | Administration : utilisateurs, services, fonctions, sessions, journal d'audit, paramètres. Ne peut ni attribuer ni modifier un super administrateur. |
| Directeur, Chef de service | Consultation des utilisateurs (servira à l'annuaire) ; droits métier ajoutés avec les prochains modules. |
| Collaborateur | Utilisateur standard. |

Les rôles sont personnalisables (**Administration › Rôles et permissions**, super administrateur uniquement) :
créez un rôle, cochez ses permissions, puis attribuez-le. Les rôles système ne peuvent pas être supprimés ;
un rôle encore attribué non plus. Un utilisateur peut cumuler plusieurs rôles : ses permissions s'additionnent.

## Créer un compte

**Administration › Utilisateurs › Nouvel utilisateur**, puis renseignez l'identité, le service, la fonction,
le responsable et au moins un rôle.
- **Par défaut**, un email d'activation (valable 72 h) est mis en file : l'utilisateur choisit lui-même son mot de passe.
- **Si l'email ne fonctionne pas encore**, cliquez sur « Générer » (ou saisissez un mot de passe temporaire).
  Après l'enregistrement, un récapitulatif affiche l'adresse de connexion, l'identifiant et le mot de passe, avec
  « Copier » et « Imprimer ». Il résiste à une actualisation de la page, puis disparaît définitivement après
  « Terminé » ou au bout de 10 minutes. Remettez-le de vive voix ou sur papier, jamais par messagerie.
  L'utilisateur devra changer ce mot de passe à sa première connexion. Récapitulatif perdu : utilisez
  « Lien de réinitialisation » sur la fiche.
- Le rôle « Collaborateur » est coché par défaut.

Statuts affichés : **Actif**, **Pas encore connecté** (compte créé, jamais utilisé), **Désactivé**.

## Départ ou suspension d'un collaborateur
Ouvrez sa fiche puis **Désactiver** : il ne peut plus se connecter et toutes ses sessions sont fermées immédiatement.
L'historique (audit, et plus tard ses messages et documents) est conservé. **Activer** rétablit l'accès.

## Mot de passe oublié
L'utilisateur clique sur « Mot de passe oublié ? » depuis la page de connexion. Un administrateur peut aussi
envoyer un lien depuis la fiche (**Lien de réinitialisation**).
Sans email disponible (email pas encore configuré, boîte inaccessible), le bouton **Mot de passe temporaire** de la fiche
génère un mot de passe à remettre de vive voix ou sur papier : l'ancien ne fonctionne plus, les sessions ouvertes et les
liens en cours sont annulés, et la personne choisit son propre mot de passe à la connexion suivante. Un administrateur
ne peut pas le faire sur un super administrateur, ni sur son propre compte (*Mon profil › Mot de passe*). Action tracée
dans le journal d'audit (sans le mot de passe).

## Compte bloqué
Après 5 échecs en 15 minutes, la connexion est refusée pendant 15 minutes. Le blocage se lève seul ; une
réinitialisation de mot de passe le lève immédiatement.

## Double authentification
Facultative pour tous. Chacun l'active dans **Mon profil › Double authentification** (Google ou Microsoft Authenticator,
QR code) et reçoit 10 codes de secours à garder. « Se souvenir de cet appareil 30 jours » évite le code sur un téléphone personnel.
**Téléphone perdu** : la personne se connecte avec un code de secours, puis désactive et réactive la 2FA avec son nouveau téléphone.
Sans code de secours : un **super administrateur**, après avoir vérifié l'identité de la personne (en personne ou par téléphone),
clique **Retirer la double authentification** sur sa fiche (audité, la personne est prévenue). Recommandé : l'activer pour tous les administrateurs.

## Sauvegardes
**Administration › Sauvegardes** (super administrateur seulement) : sauvegarde automatique de la base chaque nuit, chiffrée,
14 jours + une par semaine sur 8 semaines. Téléchargement et clé de chiffrement : mot de passe redemandé, audité.
Restauration : voir `docs/DEPLOYMENT.md` §8. Les fichiers (pièces jointes, documents, photos) sont sauvegardés par l'hébergeur (JetBackup).

## Sessions
Chaque utilisateur voit ses sessions ouvertes dans **Mon profil** et peut fermer celles des autres appareils.
L'administrateur (permission `sessions.manage`) peut tout fermer depuis la fiche d'un utilisateur. Changer les rôles
d'un utilisateur ferme ses sessions, pour que ses nouveaux droits s'appliquent tout de suite.

## Annuaire, organigramme et présence

- **Annuaire** (menu « Annuaire ») : tous les collaborateurs actifs, recherche instantanée par nom, fonction, service ou chantier.
- **Organigramme** : construit à partir des services (*Administration › Services*) : renseignez pour chaque service son **service parent** et son **responsable**. Les collaborateurs sans service apparaissent dans « Sans service ».
- **Responsable** d'une personne = son responsable hiérarchique (fiche utilisateur) **ou** le responsable de son service. Il voit son téléphone personnel, peut modifier son statut et dispose sur l'accueil du bloc « Mon équipe aujourd'hui » (mise à jour groupée).
- **Statut du jour** : « Au bureau », « Sur chantier : … », « En déplacement », « En congé », « Absent ». Sans date de fin, il s'efface le soir ; avec une date de fin (90 jours au plus), il reste jusqu'à ce jour-là.
- **Téléphones** : le professionnel est visible de tous ; le personnel seulement de la personne, de ses responsables et des administrateurs.
- **Photos** : chacun envoie la sienne depuis *Mon profil* ; un administrateur peut l'envoyer, la remplacer ou la retirer depuis la fiche utilisateur.

## Notifications

- **Cloche** (en haut à droite) : nombre de notifications non lues ; **Mes notifications** les liste, un clic ouvre la page concernée.
- **Préférences** (*Mon profil › Notifications*) : pour chaque type, email immédiat, récapitulatif quotidien (7 h) ou pas d'email, et « Alerte sur mes appareils ». L'alerte « Mot de passe modifié » est toujours envoyée par email.
- **Alertes sur les appareils (push)** : chacun active les alertes sur chaque appareil dans *Mon profil › Notifications* (« Activer les alertes sur cet appareil »). Elles arrivent même intranet fermé ou téléphone verrouillé, sur PC et Android ; sur iPhone (iOS 16.4 ou plus), après avoir ajouté l'intranet à l'écran d'accueil (Partager → « Sur l'écran d'accueil ») et l'avoir ouvert depuis l'icône. L'alerte dit qui écrit et où, **jamais le texte d'un message**. La liste des appareils permet d'en retirer un ; la déconnexion retire l'appareil. Messagerie : une alerte à chaque message, comme WhatsApp (le téléphone garde une seule entrée par conversation, la cloche aussi), sauf pour la conversation affichée à l'écran ou lue dans les 30 dernières secondes. Une alerte non partie dans les 15 minutes est abandonnée (la cloche et l'email restent). Prérequis : HTTPS et la tâche CRON.
- Envoyées aujourd'hui : mot de passe modifié, compte réactivé, statut modifié ou effacé par un responsable.

## Messagerie

- Permission **Utiliser la messagerie** (`chat.use`), accordée par défaut aux rôles livrés ; le menu *Messagerie* affiche le nombre de messages non lus.
- **Écrire** depuis une fiche de l'annuaire ouvre la conversation privée ; *Nouvelle conversation* permet aussi de créer un groupe (nom obligatoire, 51 membres au plus).
- Dans un groupe, tout membre peut ajouter des personnes, le renommer ou le quitter. Les nouveaux venus ne voient pas les messages antérieurs.
- Les conversations sont privées : un administrateur ne peut pas les lire. Le journal d'audit enregistre la création des groupes, les ajouts et les départs, jamais le contenu.
- Un compte désactivé ne peut plus recevoir de messages ; ses messages passés restent visibles des autres membres.

### Calendrier (lot 5a)
- Menu **Calendrier** : semaine, mois, liste de **mes** évènements ; « Nouvel évènement » (invités, service entier, rappel, répétition, privé).
- Les invités répondent « J'y serai », « Peut-être » ou « Je n'y serai pas » ; l'organisateur seul modifie ou annule (« cette fois » ou « celle-ci et les suivantes » pour une série). Une série dure un an au plus ; on la prolonge en changeant sa date de fin.
- **Disponibilités** : jusqu'à dix personnes sur sept jours, « Occupé » et congés, sans le détail des évènements. Personne ne peut ouvrir l'agenda d'un collègue.
- **Rappels** : par alerte du navigateur (email désactivable ou activable dans *Mon profil › Notifications*) ; ils dépendent de la tâche planifiée.
- **Agenda sur le téléphone** (*Mon profil › Agenda sur mon téléphone*) : lien secret à coller dans Outlook, Google Agenda ou l'iPhone. En cas de lien perdu ou partagé, en créer un nouveau.

### Réunions (lot 5b)
- Menu **Réunions** : à venir, passées, **Mes actions**, **Décisions** (recherche). « Nouvelle réunion » crée l'évènement puis ouvre l'ordre du jour ; sur un évènement existant, l'organisateur choisit « Préparer la réunion ».
- L'organisateur (et le secrétaire de séance qu'il désigne) prépare l'ordre du jour, envoie la convocation, rédige le compte rendu à partir d'une heure avant le début, puis le diffuse. Diffusé, il est verrouillé ; seul l'organisateur peut le rouvrir (noté au journal d'audit).
- Seuls les participants voient une réunion, administrateur compris. Les comptes rendus en brouillon ne sont visibles que des rédacteurs.
- Une réunion annulée reste consultable mais n'est plus modifiable ; les actions peuvent toujours être marquées faites.
- À la diffusion, chaque action devient une tâche (voir ci-dessous) ; « Mes actions » ouvre les tâches issues de réunions.

### Tâches (lot 6a)
- Menu **Tâches** (permission `tasks.use`, donnée à tous les rôles livrés) : Mes tâches, Confiées, Mon équipe (si l'on encadre quelqu'un), Terminées ; affichage liste ou Kanban.
- Voient une tâche : son créateur, son responsable, ses observateurs et le responsable hiérarchique du responsable (même équipe que la présence). Personne d'autre, administrateur compris.
- Créateur et responsable la modifient et changent son état ; seul le créateur change de responsable ou la supprime (journal d'audit). Les autres la lisent et la commentent.
- Rappel le jour de l'échéance, à partir de 7 h, envoyé par `cron:run`. Les notifications ne contiennent jamais la description ni le texte des commentaires.
- Pièces jointes des commentaires : mêmes formats et contrôles que la messagerie, stockées dans `storage/private/tasks/`.

### Projets (lot 6b)
- Menu **Projets**. Créent un projet : les rôles qui ont `projects.create` (administrateur, directeur, chef de service). Voient un projet et toutes ses tâches : ses membres (le chef de projet en est un) et les rôles qui ont `projects.view_all` (administrateur, directeur), en lecture.
- Le chef de projet gère le projet (informations, état, membres, jalons) et modifie toutes ses tâches ; un administrateur aussi. Changer de chef : le créateur, le chef actuel ou un administrateur.
- Confier une tâche du projet à un non-membre l'ajoute au projet (noté au journal du projet). Un membre qui a des tâches ouvertes ne peut pas être retiré.
- L'avancement est calculé (tâches terminées / tâches du projet). Rappel au chef de projet la veille d'un jalon non atteint, à partir de 7 h (`cron:run`).
- Un projet terminé ne reçoit plus de tâche ni de jalon (le rouvrir en changeant son état). Suppression : sans tâche ouverte, notée au journal d'audit.

### Demandes et circuits de validation (lot 9)
- Menu **Demandes** (pastille du nombre de demandes à valider) : « Mes demandes », « À valider », et « Toutes » pour les rôles qui ont `workflows.oversee` (administrateur, directeur). Tout le monde dépose des demandes (`workflows.use`).
- **Types de demande** (*Administration › Types de demande*, permission `workflows.manage`, administrateur) : nom, icône, champs (texte, texte long, nombre, date, période, liste de choix, case à cocher, pièce jointe), 1 à 4 étapes, personne prévenue quand la demande est approuvée, case « Congé ». Quatre types sont fournis : Congé / absence, Matériel / fourniture, Véhicule, Informatique. Une modification ne touche que les nouvelles demandes.
- **Validateur d'une étape** : responsable du service du demandeur (à défaut celui du service au-dessus), responsable du service parent, direction (toute personne qui a `workflows.oversee`, sauf le demandeur), ou une personne nommée (inactive → la direction). Personne n'est son propre validateur : la demande monte d'un niveau ; personne ne valide deux fois la même demande (l'étape suivante qui retomberait sur la même personne est sautée) ; sans validateur possible, l'étape est sautée (notée dans l'historique). Si toutes les étapes sont sautées faute de validateur (par exemple un directeur seul à la direction, sans super administrateur actif), la demande est approuvée automatiquement. Un validateur désactivé est remplacé par la direction pour les demandes en attente. Pour que les demandes arrivent au bon responsable, renseignez le **responsable de chaque service** (*Administration › Services*).
- « Jours ouvrés minimum » : l'étape n'est demandée que si la période de la demande compte au moins ce nombre de jours ouvrés (exemple fourni : direction au-delà de 5 jours de congé).
- Le validateur approuve, refuse ou renvoie pour complément (commentaire obligatoire pour refuser ou renvoyer) ; le demandeur est prévenu à chaque décision et peut annuler tant que la demande n'est pas terminée (ou un congé approuvé qui n'a pas commencé). Sans décision après 2 jours ouvrés, `cron:run` relance le validateur, puis chaque jour ouvré. La direction peut **réattribuer** une étape bloquée (sauf pour ses propres demandes). Décisions, annulations et réattributions sont notées au journal d'audit.
- **Congé approuvé** : statut « Congé » posé dans l'annuaire du premier au dernier jour (par `cron:run` le premier jour pour un congé futur) ; retiré si le congé est annulé avant.
- Pièces jointes : comme les tâches (photos, PDF, .docx, .xlsx ; 6 Mo ; 5 par demande), dans `storage/private/workflows/` (à inclure dans les sauvegardes).

### Annonces (lot 8)
- Menu **Annonces** (pastille du nombre non lu). Publient : les rôles qui ont `announcements.publish_all` (administrateur, directeur) pour toute l'entreprise ou n'importe quel service ; les rôles qui ont `announcements.publish` (chef de service) pour les services qu'ils dirigent (à défaut le leur), sous-services compris. Tout le monde lit (`announcements.view`).
- Le public est calculé à la publication (comptes actifs, sous-services compris) puis figé ; un nouvel arrivant est ajouté aux annonces en cours qui le concernent par `cron:run` (prévenu si l'annonce a moins de 7 jours).
- Annonce **importante** : confirmation « J'ai pris connaissance » demandée à chacun, bandeau à l'accueil jusqu'à confirmation ; alerte et email immédiats, non désactivables. Annonce normale : alerte et email en récapitulatif.
- Publication programmée : envoyée par `cron:run` (au plus 5 minutes après l'heure prévue). Expiration : l'annonce passe en archives à la fin du jour choisi.
- L'auteur et la direction voient le suivi (lus, confirmés, noms des retardataires) et peuvent relancer une fois par 24 h. Retrait d'une annonce publiée : noté au journal d'audit.

### Documents (lot 7)
- Menu **Documents**. Les droits se posent sur l'espace et valent pour tous ses dossiers : **Lecture**, **Contribution** (envoyer, nouvelle version, renommer, déplacer, mettre ses propres fichiers à la corbeille), **Gestion** (tout, dont la corbeille).
- **Entreprise** : tout le monde lit ; gèrent les rôles qui ont `documents.manage_company` (administrateur, directeur). **Service** : créé automatiquement ; les membres du service contribuent, son responsable gère. **Projet** : créé par le chef de projet (bouton « Créer les documents du projet ») ; les membres contribuent, le chef gère, `projects.view_all` lit. **Espace libre** : créé par un administrateur, qui en choisit les membres et leur accès (bouton « Membres »).
- Les administrateurs n'ont pas d'accès implicite aux espaces de service, de projet ou libres. Un service désactivé ou un projet supprimé rend son espace archivé (lecture seule), jamais supprimé.
- Fichiers : 100 Mo au maximum, envoyés en morceaux de 4 Mo (indépendant de `upload_max_filesize`, mais `post_max_size` doit rester d'au moins 5 Mo). Sans JavaScript, l'envoi direct est limité par l'hébergement. Types acceptés : PDF, Word, Excel, PowerPoint (récents et anciens), OpenDocument, JPG/PNG/WebP/HEIC, DWG/DXF, ZIP, texte, CSV ; type vérifié sur le contenu (les anciens formats .doc/.xls/.ppt peuvent contenir des macros : ils sont toujours téléchargés, jamais ouverts par le serveur ; Office les bloque à l'ouverture). PDF et photos s'ouvrent dans le navigateur, le reste est toujours téléchargé.
- Corbeille (gestionnaires) : restauration pendant 30 jours, puis suppression définitive par `cron:run` ; toute suppression définitive est notée au journal d'audit. Les envois interrompus sont nettoyés après 24 h.
- Fichiers stockés dans `storage/private/documents/` (à inclure dans les sauvegardes). L'espace occupé par espace s'affiche sur la vue d'ensemble de l'administration : surveillez-le face au quota de l'hébergement.

### Salons et salons de service (lot 4c)
- **Salons** (*Messagerie › Salons*) : ouverts à toute l'entreprise, typiquement un par chantier ou par thème. Chacun les rejoint ou les quitte librement et lit tout l'historique en arrivant. Les alertes y sont coupées par défaut ; chacun peut les activer par l'interrupteur « Alertes » d'une conversation.
- **Créer un salon** : administrateurs, directeurs et chefs de service (permission « Gérer les salons »). **Modifier, archiver, rouvrir** : administrateurs et directeurs sur tous les salons ; un chef de service sur ceux qu'il a créés. Un salon archivé reste lisible (et peut être rejoint) mais n'accepte plus de messages ; il n'est jamais supprimé.
- **Salons de service** : un par service actif, automatique. Les membres suivent l'annuaire (changer le service d'une personne la fait changer de salon, désactiver un compte l'en retire) ; le salon prend le nom du service et est archivé si le service est désactivé. La tâche planifiée rattrape toute différence toutes les 5 minutes.
- **Accusés de lecture** : « Vu » en conversation privée, « Vu par N » (avec les noms) en groupe et en salon.
- **Recherche** : champ « Rechercher dans mes messages » en haut de la liste ; texte et noms de fichiers, dans ce que chacun a le droit de lire.

### Pièces jointes, réponses, réactions (lot 4b)
- Chacun peut joindre des photos, des fichiers Word (.docx), Excel (.xlsx) ou PDF, jusqu'à 10 par message et 6 Mo par fichier. Les photos sont réduites automatiquement. Les anciens formats .doc et .xls sont refusés : il faut enregistrer le fichier en .docx ou .xlsx.
- Répondre, réagir, modifier ou supprimer : bouton « … » au survol sur PC, appui long sur téléphone. Modifier et supprimer ne sont possibles que sur ses propres messages, pendant 15 minutes.
- **Espace disque** : *Vue d'ensemble* affiche la place occupée par les pièces jointes, avec une alerte au-delà du seuil `CHAT_STORAGE_WARN_MB` (2 000 Mo par défaut). Les fichiers ne sont pas purgés automatiquement : ils disparaissent avec la suppression de leur message.

## Accueil
Chaque personne voit à l'accueil ses compteurs (messages non lus, rendez-vous du jour, tâches en cours, demandes), ses
raccourcis, son agenda du jour, les dernières annonces, ses tâches, son activité récente et les collègues de son service
présents aujourd'hui ; uniquement pour les modules auxquels son rôle donne accès. Sur téléphone, une barre d'onglets en bas
mène à l'accueil, à la messagerie, à l'agenda, aux tâches et au profil. La loupe (ou la barre de recherche en haut) cherche
dans les personnes, messages, documents, tâches et annonces, toujours selon les droits de chacun.
**Photo du bandeau** : déposer une photo de l'entreprise en `public/assets/img/home-hero.webp` (format WebP, environ 1600 × 500 px,
moins de 150 Ko) ; sans ce fichier, un dégradé bleu nuit s'affiche.

## Surveillance
L'**Accueil** d'un administrateur affiche des raccourcis et trois alertes : comptes pas encore connectés, échecs de connexion sur 24 h, emails en échec. **Administration › Vue d'ensemble** : utilisateurs actifs, connectés, échecs de connexion sur 24 h, emails en échec,
et **État du système** : tâche planifiée, sauvegarde, clé de chiffrement, emails, mises à jour SQL, réglages de sécurité, PHP,
espace disque, administrateurs sans double authentification. Les super administrateurs reçoivent un email si la tâche
planifiée est arrêtée depuis plus d'une heure ou si la sauvegarde de la nuit a échoué (au plus un par jour). **Journal d'audit** : toutes les actions sensibles, en français, filtrables par type d'action.
Une tentative de connexion refusée apparaît « Par : Inconnu » : le nom affiché dans « Concerne » est le compte visé, pas l'auteur.
