<?php

declare(strict_types=1);

namespace App\Modules\Webmail;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\SecurityHeaders;

final class WebmailController extends Controller
{
    /** Ouvre le webmail, connecté directement si cPanel le permet. */
    public function open(Request $request): Response
    {
        $webmail = $this->app->webmail();
        // Lien venu d'un autre site : pas de session cPanel créée à l'insu de la personne ; un clic sur le bouton (même site) l'ouvre.
        if ($request->header('Sec-Fetch-Site') === 'cross-site') {
            $this->app->logger()->info('Webmail : ouverture demandée depuis un autre site, confirmation affichée');
            return $this->view('webmail/confirm', ['currentPath' => '/courriel']);
        }
        $sso = $webmail->open($this->user(), $request->ip());
        if ($sso === null) {
            return Response::redirect($webmail->url());
        }
        $response = $this->view('webmail/open', ['currentPath' => '/courriel', 'sso' => $sso]);
        // Le formulaire part vers le webmail : seule origine ajoutée à form-action.
        $u = parse_url($sso['action']);
        $origin = strtolower(($u['scheme'] ?? 'https') . '://' . ($u['host'] ?? '')) . (isset($u['port']) ? ':' . $u['port'] : '');
        $response->headers['Content-Security-Policy'] = str_replace("form-action 'self'", "form-action 'self' $origin", SecurityHeaders::CSP);
        return $response;
    }
}
