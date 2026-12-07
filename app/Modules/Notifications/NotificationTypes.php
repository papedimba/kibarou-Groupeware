<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

/**
 * Catalogue des types de notification. Chaque lot ajoute les siens ici.
 * Règle par défaut : email immédiat pour une demande à valider, une validation ou un rejet,
 * une convocation à une réunion, une alerte de sécurité ; récapitulatif quotidien pour le reste.
 */
final class NotificationTypes
{
    private const TYPES = [
        'security.password_changed' => ['label' => 'Mot de passe modifié', 'email' => 'immediate', 'browser' => false, 'mandatory' => true],
        'security.2fa_changed' => ['label' => 'Double authentification modifiée', 'email' => 'immediate', 'browser' => false, 'mandatory' => true],
        'account.enabled' => ['label' => 'Compte réactivé', 'email' => 'immediate', 'browser' => false, 'mandatory' => false],
        'presence.changed' => ['label' => 'Statut modifié par un responsable', 'email' => 'digest', 'browser' => true, 'mandatory' => false],
        'chat.message' => ['label' => 'Nouveau message', 'email' => 'digest', 'browser' => true, 'mandatory' => false],
        'calendar.invited' => ['label' => 'Invitation à un évènement', 'email' => 'immediate', 'browser' => true, 'mandatory' => false],
        'calendar.updated' => ['label' => 'Évènement modifié', 'email' => 'immediate', 'browser' => true, 'mandatory' => false],
        'calendar.cancelled' => ['label' => 'Évènement annulé', 'email' => 'immediate', 'browser' => true, 'mandatory' => false],
        'calendar.reminder' => ['label' => 'Rappel d\'évènement', 'email' => 'off', 'browser' => true, 'mandatory' => false],
        'calendar.response' => ['label' => 'Réponse à mon invitation', 'email' => 'digest', 'browser' => false, 'mandatory' => false],
        'meeting.convened' => ['label' => 'Convocation à une réunion', 'email' => 'immediate', 'browser' => true, 'mandatory' => false],
        'meeting.minutes' => ['label' => 'Compte rendu de réunion diffusé', 'email' => 'immediate', 'browser' => true, 'mandatory' => false],
        'task.assigned' => ['label' => 'Tâche qui m\'est confiée', 'email' => 'immediate', 'browser' => true, 'mandatory' => false],
        'task.comment' => ['label' => 'Commentaire sur une tâche', 'email' => 'digest', 'browser' => true, 'mandatory' => false],
        'task.done' => ['label' => 'Tâche terminée', 'email' => 'digest', 'browser' => true, 'mandatory' => false],
        'project.added' => ['label' => 'Ajout à un projet', 'email' => 'digest', 'browser' => true, 'mandatory' => false],
        'project.milestone' => ['label' => 'Jalon de projet atteint', 'email' => 'off', 'browser' => true, 'mandatory' => false],
        'project.milestone_due' => ['label' => 'Jalon à atteindre demain (chef de projet)', 'email' => 'off', 'browser' => true, 'mandatory' => false],
        'document.added' => ['label' => 'Fichier ajouté dans un dossier suivi', 'email' => 'digest', 'browser' => true, 'mandatory' => false],
        'announcement.published' => ['label' => 'Nouvelle annonce', 'email' => 'digest', 'browser' => true, 'mandatory' => false],
        'announcement.important' => ['label' => 'Annonce importante à confirmer', 'email' => 'immediate', 'browser' => true, 'mandatory' => true],
        'announcement.reminder' => ['label' => 'Rappel d\'une annonce non lue', 'email' => 'immediate', 'browser' => true, 'mandatory' => false],
        'workflow.to_approve' => ['label' => 'Demande à valider', 'email' => 'immediate', 'browser' => true, 'mandatory' => true],
        'workflow.decided' => ['label' => 'Décision sur une demande', 'email' => 'immediate', 'browser' => true, 'mandatory' => false],
        'workflow.reminder' => ['label' => 'Rappel d\'une demande à valider', 'email' => 'immediate', 'browser' => true, 'mandatory' => false],
        'task.due' => ['label' => 'Tâche à rendre aujourd\'hui', 'email' => 'off', 'browser' => true, 'mandatory' => false],
    ];

    /** @return array<string,array{label:string,email:string,browser:bool,mandatory:bool}> */
    public static function all(): array
    {
        return self::TYPES;
    }

    /** @return array{label:string,email:string,browser:bool,mandatory:bool} */
    public static function get(string $type): array
    {
        return self::TYPES[$type] ?? throw new \InvalidArgumentException("Type de notification inconnu : $type");
    }
}
