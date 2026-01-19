<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Bootstrap\App;
use App\Http\Middleware\Middleware;
use App\Http\Request;
use App\Http\Response;

final class StartSession implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $app = App::getInstance();
        $session = $app->getSession();
        $session->start();

        $response = $next($request);
        $session->save();

                // Set XSRF-TOKEN cookie for frontend access (if token exists)
        $token = $session->get('_token');
        if ($token) {
            $config = $app->getConfig();
            $cookieName = 'XSRF-TOKEN';
            $cookieValue = urlencode($token);
            setcookie($cookieName, $cookieValue, [
                'expires' => time() + ($config->get('session.lifetime', 120) * 60),
                'path' => '/',
                'domain' => $config->get('session.domain'),
                'secure' => $config->get('session.secure', false),
                'httponly' => false, // JS needs to read it
                'samesite' => $config->get('session.same_site', 'lax'),
            ]);
        }

        return $response;
    }
}
