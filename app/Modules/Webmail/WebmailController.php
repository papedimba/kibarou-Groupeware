<?php

declare(strict_types=1);

namespace App\Modules\Webmail;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;

final class WebmailController extends Controller
{
    /** Ouvre le webmail, connecté directement si cPanel le permet. */
    public function open(Request $request): Response
    {
        $webmail = $this->app->webmail();
        $sso = $webmail->open($this->user(), $request->ip());
        if ($sso === null) {
            return Response::redirect($webmail->url());
        }
        $response = $this->view('webmail/open', ['currentPath' => '/webmail', 'sso' => $sso]);
        // Le formulaire part vers le webmail : seule origine ajoutée à form-action.
        $origin = (string) preg_replace('#^(https?://[^/]+).*$#', '$1', $sso['action']);
        $response->headers['Content-Security-Policy'] = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
            . "object-src 'none'; base-uri 'self'; form-action 'self' $origin; frame-ancestors 'none'";
        return $response;
    }
}
