<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Bootstrap\App;
use App\Broadcasting\BroadcastAuthorizer;
use App\Http\Request;
use App\Http\Response;

final class BroadcastingController
{
    public function auth(Request $request): Response
    {
        $app = App::getInstance();
        $broadcaster = $app->getBroadcaster();

        // Return 403 instead of 503 when broadcasting is not configured
        // This prevents error notifications - broadcasting is optional
        if (!$broadcaster) {
            return Response::error('Broadcasting not configured', 403);
        }

        $data = $request->all();
        $socketId = $data['socket_id'] ?? '';
        $channelName = $data['channel_name'] ?? '';

        if (!$socketId || !$channelName) {
            return Response::error('Missing socket_id or channel_name', 422);
        }

        $user = $request->user();
        if (!$user) {
            return Response::error('Unauthorized', 401);
        }

        // Authorize channels using extracted authorizer
        $authorizer = new BroadcastAuthorizer($app->getDatabase());
        $authorized = $authorizer->authorize($user, $channelName);

        if (!$authorized) {
            return Response::error('Forbidden', 403);
        }

        $auth = $broadcaster->authorize($socketId, $channelName);

        return Response::json($auth, 200);
    }
}
