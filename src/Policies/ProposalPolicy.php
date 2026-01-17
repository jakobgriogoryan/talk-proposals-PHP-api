<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Proposal;
use App\Models\User;

final class ProposalPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Proposal $proposal): bool
    {
        if ($user->isSpeaker() && !$user->isAdmin()) {
            return $user->id === $proposal->user_id;
        }
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isSpeaker();
    }

    public function update(User $user, Proposal $proposal): bool
    {
        return $user->id === $proposal->user_id || $user->isAdmin();
    }

    public function delete(User $user, Proposal $proposal): bool
    {
        return $user->id === $proposal->user_id || $user->isAdmin();
    }

    public function updateStatus(User $user, Proposal $proposal): bool
    {
        return $user->isAdmin();
    }

    public function downloadFile(User $user, Proposal $proposal): bool
    {
        if ($user->isSpeaker() && !$user->isAdmin()) {
            return $user->id === $proposal->user_id;
        }
        return $user->isReviewer() || $user->isAdmin();
    }
}
