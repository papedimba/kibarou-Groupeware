# Lot 16 — Comptes créés à partir des boîtes mail : conception

Statut : 4 choix approuvés le 07/12/2026 ; livré et vérifié en production.
Demande : « possible de créer automatiquement tous les utilisateurs via leur email kibarou ? » (07/12/2026).

## Choix validés
1. Page *Administration › Utilisateurs › Importer depuis les boîtes mail* (super administrateur) : boîtes du domaine sans compte, à cocher.
2. Prénom et nom déduits de l'adresse (`moussa.traore`, `jean-marc.kouame`), modifiables avant validation ; boîtes d'un seul mot décochées d'office.
3. Rôle commun (par défaut Collaborateur) et service commun facultatif.
4. Aucun mot de passe : invitation habituelle envoyée dans la boîte ; création au journal d'audit (`user.created`).

## Technique
Liste via UAPI `Email::list_pops` avec le jeton cPanel du lot 14. À l'envoi, la liste est relue : seules les boîtes encore libres
listées par cPanel sont créées. Pas de migration.
