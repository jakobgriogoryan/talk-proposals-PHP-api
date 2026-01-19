<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Bootstrap\App;
use App\Http\Middleware\Middleware;
use App\Http\Request;
use App\Http\Response;

final class Authenticate implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $app = App::getInstance();
        $session = $app->getSession();
        
        $userId = $session->get('user_id');
        if (!$userId) {
            return Response::error('Unauthenticated', 401);
        }

        $userRepo = new \App\Repositories\UserRepository($app->getDatabase());
        $user = $userRepo->findById((int)$userId);
        
        if (!$user) {
            return Response::error('Unauthenticated', 401);
        }

        $request->setUser($user);

        return $next($request);
    }
}
