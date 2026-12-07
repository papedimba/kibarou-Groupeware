<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Chat\ChatRepository;
use App\Modules\Directory\DirectoryRepository;

/**
 * Recherche globale (lot 11) : chaque module cherche avec ses propres règles d'accès (aucune requête nouvelle sur les données),
 * 5 résultats par type au plus, avec un lien vers la recherche complète du module.
 */
final class SearchController extends Controller
{
    private const PER_TYPE = 5;

    public function index(Request $request): Response
    {
        $q = trim(mb_substr($request->str('q'), 0, 100));
        $user = $this->user();
        $uid = (int) $user['id'];
        $groups = [];
        if (mb_strlen($q) >= 2) {
            if (can('directory.view')) {
                $groups['people'] = array_slice((new DirectoryRepository($this->app->db()))->members($q), 0, self::PER_TYPE);
            }
            if (can('chat.use')) {
                $groups['messages'] = (new ChatRepository($this->app->db()))->search($uid, $q, self::PER_TYPE);
            }
            if (can('documents.use')) {
                $groups['documents'] = array_slice($this->app->documents()->search($user, $q)['files'], 0, self::PER_TYPE);
            }
            if (can('tasks.use')) {
                $groups['tasks'] = $this->app->tasks()->search($uid, $q, self::PER_TYPE);
            }
            if (can('announcements.view')) {
                $groups['announcements'] = array_slice($this->app->announcements()->list($user, 'current', $q), 0, self::PER_TYPE);
            }
        }
        return $this->view('search/index', ['currentPath' => '/search', 'q' => $q, 'searchQuery' => $q, 'groups' => $groups]);
    }
}
