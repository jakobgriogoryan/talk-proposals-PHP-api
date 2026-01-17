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

        return $response;
    }
}
