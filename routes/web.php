<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Admin\AdminController;
use App\Modules\Announcements\AnnouncementController;
use App\Modules\Auth\AuthController;
use App\Modules\Dashboard\DashboardController;
use App\Modules\Calendar\CalendarController;
use App\Modules\Calendar\EventController;
use App\Modules\Calendar\FeedController;
use App\Modules\Meetings\MeetingController;
use App\Modules\Chat\ChannelController;
use App\Modules\Chat\ChatController;
use App\Modules\Directory\DirectoryController;
use App\Modules\Documents\DocumentController;
use App\Modules\Directory\PresenceController;
use App\Modules\Install\InstallController;
use App\Modules\Notifications\NotificationsController;
use App\Modules\Organization\OrganizationController;
use App\Modules\Roles\RolesController;
use App\Modules\Projects\ProjectController;
use App\Modules\Tasks\TaskController;
use App\Modules\Users\ProfileController;
use App\Modules\Users\UsersController;
use App\Modules\Workflows\WorkflowController;

return static function (Router $r): void {
    // Installation initiale (FTP sans SSH) : 404 sans INSTALL_TOKEN valide ou si déjà installé.
    $r->get('/install', [InstallController::class, 'show'], ['install']);
    $r->post('/install', [InstallController::class, 'store'], ['install']);

    $r->group(['guest'], static function (Router $r) {
        $r->get('/login', [AuthController::class, 'showLogin']);
        $r->post('/login', [AuthController::class, 'login']);
        $r->get('/login/code', [AuthController::class, 'showCode']);
        $r->post('/login/code', [AuthController::class, 'code']);
        $r->get('/password/forgot', [AuthController::class, 'showForgot']);
        $r->post('/password/forgot', [AuthController::class, 'forgot']);
        $r->get('/password/reset/{token:token}', [AuthController::class, 'showReset']);
        $r->post('/password/reset/{token:token}', [AuthController::class, 'reset']);
    });

    // Abonnement iCalendar : authentifié par le jeton secret, sans session (applications d'agenda).
    $r->get('/calendar/feed/{token:token}.ics', [FeedController::class, 'feed']);

    $r->group(['auth'], static function (Router $r) {
        $r->post('/logout', [AuthController::class, 'logout']);
        $r->get('/', [DashboardController::class, 'index']);
        $r->get('/search', [\App\Modules\Search\SearchController::class, 'index']);
        // /webmail est intercepté par cPanel (renvoi vers sa page de connexion) avant d'atteindre l'intranet.
        $r->get('/courriel', [\App\Modules\Webmail\WebmailController::class, 'open']);

        $r->get('/notifications', [NotificationsController::class, 'index']);
        $r->get('/api/notifications', [NotificationsController::class, 'poll']);
        $r->post('/notifications/read-all', [NotificationsController::class, 'readAll']);
        $r->post('/notifications/{id}/open', [NotificationsController::class, 'open']);
        $r->get('/profile/notifications', [NotificationsController::class, 'preferences']);
        $r->post('/profile/notifications', [NotificationsController::class, 'savePreferences']);
        $r->post('/profile/notifications/test', [NotificationsController::class, 'pushTest']);
        $r->post('/profile/notifications/devices/{id}/delete', [NotificationsController::class, 'removeDevice']);
        $r->post('/api/push/subscribe', [NotificationsController::class, 'pushSubscribe']);
        $r->post('/api/push/unsubscribe', [NotificationsController::class, 'pushUnsubscribe']);

        $r->get('/profile', [ProfileController::class, 'show']);
        $r->post('/profile', [ProfileController::class, 'update']);
        $r->get('/profile/password', [ProfileController::class, 'passwordForm']);
        $r->post('/profile/password', [ProfileController::class, 'changePassword']);
        $r->post('/profile/sessions/revoke', [ProfileController::class, 'revokeSession']);
        $r->get('/profile/security', [ProfileController::class, 'security']);
        $r->post('/profile/security/enable', [ProfileController::class, 'enableTwoFactor']);
        $r->post('/profile/security/disable', [ProfileController::class, 'disableTwoFactor']);
        $r->post('/profile/security/codes', [ProfileController::class, 'regenerateCodes']);
        $r->post('/profile/security/devices/forget', [ProfileController::class, 'forgetDevices']);
        // Photo : sa propre photo toujours, celles des autres avec directory.view (contrôlé dans le contrôleur).
        $r->get('/directory/{id}/photo', [DirectoryController::class, 'photo']);
        $r->post('/profile/photo', [ProfileController::class, 'uploadPhoto']);
        $r->post('/profile/photo/delete', [ProfileController::class, 'deletePhoto']);

        $r->group(['perm:directory.view'], static function (Router $r) {
            $r->get('/directory', [DirectoryController::class, 'index']);
            $r->get('/directory/org', [DirectoryController::class, 'org']);
            $r->get('/directory/{id}', [DirectoryController::class, 'show']);
            $r->post('/presence', [PresenceController::class, 'update']);
            $r->post('/presence/clear', [PresenceController::class, 'clear']);
            $r->post('/presence/team', [PresenceController::class, 'team']);
        });

        $r->group(['perm:calendar.use'], static function (Router $r) {
            $r->get('/calendar', [CalendarController::class, 'index']);
            $r->get('/calendar/availability', [CalendarController::class, 'availability']);
            $r->get('/calendar/events/{id}.ics', [FeedController::class, 'download']);
            $r->get('/profile/calendar', [FeedController::class, 'settings']);
            $r->post('/profile/calendar/feed', [FeedController::class, 'generate']);
            $r->get('/calendar/events/new', [EventController::class, 'newForm']);
            $r->post('/calendar/events', [EventController::class, 'create']);
            $r->get('/calendar/events/{id}', [EventController::class, 'show']);
            $r->get('/calendar/events/{id}/edit', [EventController::class, 'editForm']);
            $r->post('/calendar/events/{id}', [EventController::class, 'update']);
            $r->post('/calendar/events/{id}/cancel', [EventController::class, 'cancel']);
            $r->post('/calendar/events/{id}/respond', [EventController::class, 'respond']);
            $r->post('/calendar/events/{id}/reminder', [EventController::class, 'reminder']);
            $r->post('/calendar/events/{id}/meeting', [MeetingController::class, 'prepare']);

            $r->get('/meetings', [MeetingController::class, 'index']);
            $r->get('/meetings/actions', [MeetingController::class, 'actions']);
            $r->get('/meetings/decisions', [MeetingController::class, 'decisions']);
            $r->post('/meetings/actions/{id}', [MeetingController::class, 'actionDone']);
            $r->get('/meetings/{id}', [MeetingController::class, 'show']);
            $r->get('/meetings/{id}/agenda', [MeetingController::class, 'agendaForm']);
            $r->post('/meetings/{id}/agenda', [MeetingController::class, 'saveAgenda']);
            $r->post('/meetings/{id}/secretary', [MeetingController::class, 'secretary']);
            $r->post('/meetings/{id}/convene', [MeetingController::class, 'convene']);
            $r->get('/meetings/{id}/minutes', [MeetingController::class, 'minutesForm']);
            $r->post('/meetings/{id}/minutes', [MeetingController::class, 'saveMinutes']);
            $r->post('/meetings/{id}/reopen', [MeetingController::class, 'reopen']);
        });

        $r->group(['perm:tasks.use'], static function (Router $r) {
            $r->get('/tasks', [TaskController::class, 'index']);
            $r->get('/tasks/new', [TaskController::class, 'newForm']);
            $r->post('/tasks', [TaskController::class, 'create']);
            $r->get('/tasks/attachments/{id}', [TaskController::class, 'attachment']);
            $r->get('/tasks/attachments/{id}/thumb', [TaskController::class, 'thumb']);
            $r->get('/tasks/{id}', [TaskController::class, 'show']);
            $r->get('/tasks/{id}/edit', [TaskController::class, 'editForm']);
            $r->post('/tasks/{id}', [TaskController::class, 'update']);
            $r->post('/tasks/{id}/status', [TaskController::class, 'status']);
            $r->post('/tasks/{id}/delete', [TaskController::class, 'delete']);
            $r->post('/tasks/{id}/comments', [TaskController::class, 'comment']);

            $r->get('/projects', [ProjectController::class, 'index']);
            $r->get('/projects/new', [ProjectController::class, 'newForm']);
            $r->post('/projects', [ProjectController::class, 'create']);
            $r->post('/projects/milestones/{id}', [ProjectController::class, 'updateMilestone']);
            $r->post('/projects/milestones/{id}/reached', [ProjectController::class, 'milestoneReached']);
            $r->post('/projects/milestones/{id}/delete', [ProjectController::class, 'deleteMilestone']);
            $r->get('/projects/{id}', [ProjectController::class, 'show']);
            $r->get('/projects/{id}/edit', [ProjectController::class, 'editForm']);
            $r->post('/projects/{id}', [ProjectController::class, 'update']);
            $r->post('/projects/{id}/delete', [ProjectController::class, 'delete']);
            $r->post('/projects/{id}/milestones', [ProjectController::class, 'addMilestone']);
        });

        $r->group(['perm:announcements.view'], static function (Router $r) {
            $a = AnnouncementController::class;
            $r->get('/announcements', [$a, 'index']);
            $r->get('/announcements/new', [$a, 'newForm']);
            $r->post('/announcements', [$a, 'create']);
            $r->get('/announcements/attachments/{id}', [$a, 'attachment']);
            $r->get('/announcements/attachments/{id}/thumb', [$a, 'thumb']);
            $r->get('/announcements/{id}', [$a, 'show']);
            $r->get('/announcements/{id}/edit', [$a, 'editForm']);
            $r->post('/announcements/{id}', [$a, 'update']);
            $r->post('/announcements/{id}/acknowledge', [$a, 'acknowledge']);
            $r->post('/announcements/{id}/remind', [$a, 'remind']);
            $r->post('/announcements/{id}/withdraw', [$a, 'withdraw']);
        });

        $r->group(['perm:workflows.use'], static function (Router $r) {
            $w = WorkflowController::class;
            $r->get('/workflows', [$w, 'index']);
            $r->get('/workflows/new', [$w, 'choose']);
            $r->get('/workflows/new/{id}', [$w, 'newForm']);
            $r->post('/workflows/new/{id}', [$w, 'create']);
            $r->get('/workflows/attachments/{id}', [$w, 'attachment']);
            $r->get('/workflows/attachments/{id}/thumb', [$w, 'thumb']);
            $r->get('/workflows/{id}', [$w, 'show']);
            $r->get('/workflows/{id}/edit', [$w, 'editForm']);
            $r->post('/workflows/{id}', [$w, 'update']);
            $r->post('/workflows/{id}/decide', [$w, 'decide']);
            $r->post('/workflows/{id}/cancel', [$w, 'cancel']);
            $r->post('/workflows/{id}/reassign', [$w, 'reassign']);
        });

        $r->group(['perm:workflows.manage'], static function (Router $r) {
            $w = WorkflowController::class;
            $r->get('/admin/workflow-types', [$w, 'types']);
            $r->get('/admin/workflow-types/new', [$w, 'typeForm']);
            $r->post('/admin/workflow-types', [$w, 'saveType']);
            $r->get('/admin/workflow-types/{id}', [$w, 'typeForm']);
            $r->post('/admin/workflow-types/{id}', [$w, 'saveType']);
        });

        $r->group(['perm:documents.use'], static function (Router $r) {
            $d = DocumentController::class;
            $r->get('/documents', [$d, 'index']);
            $r->get('/documents/search', [$d, 'search']);
            $r->get('/documents/spaces/new', [$d, 'newSpace']);
            $r->post('/documents/spaces', [$d, 'createSpace']);
            $r->get('/documents/spaces/{id}', [$d, 'space']);
            $r->get('/documents/spaces/{id}/trash', [$d, 'trash']);
            $r->get('/documents/spaces/{id}/settings', [$d, 'settings']);
            $r->post('/documents/spaces/{id}/settings', [$d, 'saveSettings']);
            $r->post('/documents/spaces/{id}/folders', [$d, 'createFolder']);
            $r->post('/documents/spaces/{id}/upload', [$d, 'upload']);
            $r->post('/documents/spaces/{id}/follow', [$d, 'follow']);
            $r->post('/documents/folders/{id}', [$d, 'renameFolder']);
            $r->post('/documents/folders/{id}/move', [$d, 'moveFolder']);
            $r->post('/documents/folders/{id}/delete', [$d, 'deleteFolder']);
            $r->get('/documents/files/{id}', [$d, 'file']);
            $r->get('/documents/files/{id}/download', [$d, 'download']);
            $r->get('/documents/files/{id}/view', [$d, 'open']);
            $r->get('/documents/files/{id}/thumb', [$d, 'thumb']);
            $r->post('/documents/files/{id}', [$d, 'updateFile']);
            $r->post('/documents/files/{id}/move', [$d, 'moveFile']);
            $r->post('/documents/files/{id}/delete', [$d, 'deleteFile']);
            $r->post('/documents/files/{id}/versions', [$d, 'newVersion']);
            $r->get('/documents/versions/{id}/download', [$d, 'downloadVersion']);
            $r->post('/documents/versions/{id}/restore', [$d, 'restoreVersion']);
            $r->post('/documents/uploads', [$d, 'startUpload']);
            $r->post('/documents/uploads/{id}/chunk', [$d, 'chunk']);
            $r->post('/documents/uploads/{id}/finish', [$d, 'finishUpload']);
            $r->post('/documents/trash/files/{id}/restore', [$d, 'restoreFile']);
            $r->post('/documents/trash/files/{id}/purge', [$d, 'purgeFile']);
            $r->post('/documents/trash/folders/{id}/restore', [$d, 'restoreFolder']);
            $r->post('/documents/trash/folders/{id}/purge', [$d, 'purgeFolder']);
            $r->post('/projects/{id}/documents', [$d, 'projectSpace']);
        });

        $r->group(['perm:chat.use'], static function (Router $r) {
            $r->get('/chat', [ChatController::class, 'index']);
            $r->get('/chat/new', [ChatController::class, 'newForm']);
            $r->post('/chat/new', [ChatController::class, 'create']);
            $r->get('/chat/with/{userId}', [ChatController::class, 'with']);
            $r->get('/chat/search', [ChatController::class, 'search']);
            $r->get('/chat/channels', [ChannelController::class, 'index']);
            $r->get('/chat/channels/new', [ChannelController::class, 'newForm']);
            $r->post('/chat/channels', [ChannelController::class, 'create']);
            $r->get('/chat/channels/{id}/edit', [ChannelController::class, 'editForm']);
            $r->post('/chat/channels/{id}', [ChannelController::class, 'update']);
            $r->post('/chat/channels/{id}/join', [ChannelController::class, 'join']);
            $r->post('/chat/channels/{id}/leave', [ChannelController::class, 'leave']);
            $r->post('/chat/channels/{id}/archive', [ChannelController::class, 'archive']);
            $r->post('/chat/channels/{id}/unarchive', [ChannelController::class, 'unarchive']);
            $r->post('/chat/{id}/notify', [ChatController::class, 'notify']);
            $r->post('/chat/{id}/favorite', [ChatController::class, 'favorite']);
            $r->get('/chat/{id}', [ChatController::class, 'show']);
            $r->post('/chat/{id}', [ChatController::class, 'send']);
            $r->post('/chat/{id}/members', [ChatController::class, 'addMembers']);
            $r->post('/chat/{id}/rename', [ChatController::class, 'rename']);
            $r->post('/chat/{id}/leave', [ChatController::class, 'leave']);
            $r->get('/api/chat/updates', [ChatController::class, 'updates']);
            $r->get('/api/chat/conversations/{id}/history', [ChatController::class, 'history']);
            $r->post('/api/chat/conversations/{id}/messages', [ChatController::class, 'apiSend']);
            $r->post('/api/chat/conversations/{id}/read', [ChatController::class, 'read']);
            $r->post('/api/chat/conversations/{id}/viewing', [ChatController::class, 'viewing']);
            $r->post('/api/chat/conversations/{id}/attachments', [ChatController::class, 'upload']);
            $r->get('/chat/attachments/{id}', [ChatController::class, 'download']);
            $r->get('/chat/attachments/{id}/thumb', [ChatController::class, 'thumb']);
            $r->post('/api/chat/messages/{id}/edit', [ChatController::class, 'editMessage']);
            $r->post('/api/chat/messages/{id}/delete', [ChatController::class, 'deleteMessage']);
            $r->post('/api/chat/messages/{id}/reactions', [ChatController::class, 'reactMessage']);
        });

        $r->group(['perm:admin.access'], static function (Router $r) {
            $r->get('/admin', [AdminController::class, 'dashboard']);
            $r->get('/admin/audit', [AdminController::class, 'audit'], ['perm:audit.view']);

            $r->get('/admin/users', [UsersController::class, 'index'], ['perm:users.view']);
            $r->get('/admin/users/{id}', [UsersController::class, 'show'], ['perm:users.view']);
            $r->group(['perm:users.manage'], static function (Router $r) {
                $r->get('/admin/users/create', [UsersController::class, 'create']);
                $r->get('/admin/users/import', [UsersController::class, 'import']);
                $r->post('/admin/users/import', [UsersController::class, 'importStore']);
                $r->post('/admin/users', [UsersController::class, 'store']);
                $r->get('/admin/users/{id}/edit', [UsersController::class, 'edit']);
                $r->post('/admin/users/{id}', [UsersController::class, 'update']);
                $r->post('/admin/users/{id}/status', [UsersController::class, 'toggleStatus']);
                $r->post('/admin/users/{id}/reset-link', [UsersController::class, 'sendReset']);
                $r->post('/admin/users/{id}/temp-password', [UsersController::class, 'tempPassword']);
                $r->post('/admin/users/{id}/photo', [UsersController::class, 'uploadPhoto']);
                $r->post('/admin/users/{id}/photo/delete', [UsersController::class, 'deletePhoto']);
                $r->get('/admin/users/{id}/handover', [UsersController::class, 'handover']);
                $r->post('/admin/users/{id}/handover/done', [UsersController::class, 'handoverDone']);
            });
            $r->post('/admin/users/{id}/sessions/revoke', [UsersController::class, 'revokeSessions'], ['perm:sessions.manage']);
            $r->post('/admin/users/{id}/2fa/reset', [UsersController::class, 'resetTwoFactor'], ['perm:users.manage']);

            $r->group(['perm:organization.manage'], static function (Router $r) {
                $r->get('/admin/departments', [OrganizationController::class, 'departments']);
                $r->get('/admin/departments/create', [OrganizationController::class, 'departmentForm']);
                $r->post('/admin/departments', [OrganizationController::class, 'saveDepartment']);
                $r->get('/admin/departments/{id}/edit', [OrganizationController::class, 'departmentForm']);
                $r->post('/admin/departments/{id}', [OrganizationController::class, 'saveDepartment']);
                $r->get('/admin/positions', [OrganizationController::class, 'positions']);
                $r->get('/admin/positions/create', [OrganizationController::class, 'positionForm']);
                $r->post('/admin/positions', [OrganizationController::class, 'savePosition']);
                $r->get('/admin/positions/{id}/edit', [OrganizationController::class, 'positionForm']);
                $r->post('/admin/positions/{id}', [OrganizationController::class, 'savePosition']);
            });

            $r->group(['perm:backups.manage'], static function (Router $r) {
                $r->get('/admin/backups', [AdminController::class, 'backups']);
                $r->post('/admin/backups', [AdminController::class, 'runBackup']);
                $r->post('/admin/backups/download', [AdminController::class, 'downloadBackup']);
            });

            $r->group(['perm:roles.manage'], static function (Router $r) {
                $r->get('/admin/roles', [RolesController::class, 'index']);
                $r->get('/admin/roles/create', [RolesController::class, 'form']);
                $r->post('/admin/roles', [RolesController::class, 'save']);
                $r->get('/admin/roles/{id}/edit', [RolesController::class, 'form']);
                $r->post('/admin/roles/{id}', [RolesController::class, 'save']);
                $r->post('/admin/roles/{id}/delete', [RolesController::class, 'delete']);
            });
        });
    });
};
