<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Bootstrap\App;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\ProposalRepository;

final class BroadcastingController
{
    public function auth(Request $request): Response
    {
        $app = App::getInstance();
        $broadcaster = $app->getBroadcaster();

        if (!$broadcaster) {
            return Response::error('Broadcasting not configured', 503);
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

        // Authorize channels based on channel name pattern
        $authorized = $this->authorizeChannel($channelName, $user, $app);

        if (!$authorized) {
            return Response::error('Forbidden', 403);
        }

        $auth = $broadcaster->authorize($socketId, $channelName);

        return Response::json($auth, 200);
    }

    private function authorizeChannel(string $channelName, $user, $app): bool
    {
        // Remove 'private-' prefix for pattern matching (Echo sends with prefix)
        $cleanName = str_starts_with($channelName, 'private-') ? substr($channelName, 8) : $channelName;

        // Handle proposals channel (all authenticated users)
        if ($cleanName === 'proposals') {
            return true;
        }

        // Handle proposal.{id} or proposals.{id}
        if (preg_match('/^(?:proposal|proposals)\.(\d+)$/', $cleanName, $matches)) {
            $proposalId = (int)$matches[1];
            $proposalRepo = new ProposalRepository($app->getDatabase());
            $proposal = $proposalRepo->findById($proposalId);
            
            if (!$proposal) {
                return false;
            }

            return $user->isAdmin() || $user->isReviewer() || $proposal->user_id === $user->id;
        }

        // Handle user.{id}
        if (preg_match('/^user\.(\d+)$/', $cleanName, $matches)) {
            $userId = (int)$matches[1];
            return $user->id === $userId;
        }

        return false;
    }
}
