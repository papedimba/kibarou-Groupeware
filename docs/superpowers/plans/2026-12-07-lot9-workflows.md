# Lot 9 — Workflows : plan

1. Migration 0017 : `wf_types` (champs et étapes en JSON, 4 types fournis), `wf_requests` (copie du type, réponses, étape et validateur en cours, période), `wf_participants`, `wf_events`, `wf_attachments` ; permissions `workflows.use|oversee|manage` ; module activé.
2. `WorkflowService` : types (édition contrôlée), dépôt et renvoi après complément, résolution du validateur (responsable avec remontée, parent, direction, personne nommée ; jamais le demandeur), décision sous verrou, annulation, réattribution, lecture limitée au circuit, relances (2 jours ouvrés, une par jour), statut « Congé ».
3. Branchements : conteneur, types de notification, libellés d'audit, `cron:run`, pastille du menu, carte d'accueil, pièces jointes (zone `workflows`).
4. Contrôleur, routes, vues (liste, choix, formulaire généré, demande, types) ; CSS « Demandes (lot 9) ».
5. Tests PHPUnit (service, pages) puis parcours Playwright ordinateur et téléphone ; documentation ; relecture indépendante ; paquet.
