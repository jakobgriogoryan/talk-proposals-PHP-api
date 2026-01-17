<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Bootstrap\App;
use App\Http\Middleware\Middleware;
use App\Http\Request;
use App\Http\Response;

final class VerifyCsrfToken implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $method = $request->getMethod();
        
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        $app = App::getInstance();
        $session = $app->getSession();
        
        $token = $session->get('_token');
        $headerToken = $request->header('X-XSRF-TOKEN');
        $cookieToken = $_COOKIE['XSRF-TOKEN'] ?? null;
        
        $providedToken = $headerToken ?? $cookieToken;
        $providedToken = $providedToken ? urldecode($providedToken) : null;

        if (!$token || !$providedToken || !hash_equals($token, $providedToken)) {
            return Response::error('CSRF token mismatch', 419);
        }

        return $next($request);
    }
}
