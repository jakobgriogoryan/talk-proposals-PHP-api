<?php

declare(strict_types=1);

namespace App\Broadcasting;

use App\Database\Database;
use App\Models\User;
use App\Repositories\ProposalRepository;

/**
 * Channel authorization logic for broadcasting.
 * Extracted for reusability and testability.
 */
final class BroadcastAuthorizer
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * Authorize a channel subscription request.
     *
     * Channel patterns:
     * - `proposals` → any authenticated user
     * - `proposal.{id}` OR `proposals.{id}` → admin OR reviewer OR proposal owner
     * - `user.{id}` → only that user
     *
     * @param User $user The authenticated user requesting access
     * @param string $channelName Channel name (may include 'private-' prefix from Echo)
     * @return bool True if authorized, false otherwise
     */
    public function authorize(User $user, string $channelName): bool
    {
        // Remove 'private-' prefix for pattern matching (Echo sends with prefix)
        $cleanName = str_starts_with($channelName, 'private-') 
            ? substr($channelName, 8) 
            : $channelName;

        // Handle proposals channel (all authenticated users)
        if ($cleanName === 'proposals') {
            return true;
        }

        // Handle proposal.{id} or proposals.{id}
        if (preg_match('/^(?:proposal|proposals)\.(\d+)$/', $cleanName, $matches)) {
            $proposalId = (int)$matches[1];
            $proposalRepo = new ProposalRepository($this->db);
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

        // Unknown channel pattern
        return false;
    }
}
