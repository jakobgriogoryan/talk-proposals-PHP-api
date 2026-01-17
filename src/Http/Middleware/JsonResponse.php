<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Middleware\Middleware;
use App\Http\Request;
use App\Http\Response;

final class JsonResponse implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $response = $next($request);
        
        if (!$response instanceof Response) {
            return Response::json(['status' => 'error', 'message' => 'Invalid response'], 500);
        }

        return $response;
    }
}
