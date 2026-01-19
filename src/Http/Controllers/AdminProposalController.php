<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Bootstrap\App;
use App\Http\Request;
use App\Http\Response;
use App\Jobs\SendProposalStatusChangedNotificationJob;
use App\Repositories\ProposalRepository;
use App\Policies\ProposalPolicy;
use App\Helpers\CacheHelper;
use App\Validation\Validator;
use App\Constants\PaginationConstants;

final class AdminProposalController
{
    public function index(Request $request): Response
    {
        $app = App::getInstance();
        $proposalRepo = new ProposalRepository($app->getDatabase());

        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            return Response::error('Forbidden - Admin only', 403);
        }

        $filters = [];

        $search = $request->get('search');
        if ($search) {
            $filters['search'] = $search;
        }

        $status = $request->get('status');
        if ($status && in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $filters['status'] = $status;
        }

        $userId = $request->get('user_id');
        if ($userId) {
            $filters['user_id'] = (int)$userId;
        }

        $tags = $request->get('tags');
        if ($tags) {
            $tagIds = is_array($tags) ? $tags : explode(',', $tags);
            $filters['tags'] = array_map('intval', array_filter($tagIds));
        }

        $perPage = min((int)($request->get('per_page') ?? PaginationConstants::DEFAULT_PER_PAGE), PaginationConstants::MAX_PER_PAGE);
        $page = (int)($request->get('page') ?? 1);

        $result = $proposalRepo->search($filters, $perPage, $page);

        return Response::success('Proposals retrieved successfully', [
            'proposals' => array_map(fn($p) => $p->toArray(), $result['data']),
            'pagination' => [
                'current_page' => $result['current_page'],
                'last_page' => $result['last_page'],
                'per_page' => $result['per_page'],
                'total' => $result['total'],
            ],
        ]);
    }

    public function updateStatus(Request $request): Response
    {
        $app = App::getInstance();
        $db = $app->getDatabase();
        $cache = $app->getCache();
        $broadcaster = $app->getBroadcaster();
        $proposalRepo = new ProposalRepository($app->getDatabase());

        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            return Response::error('Forbidden - Admin only', 403);
        }

        $proposalId = (int)$request->route('proposal');
        $proposal = $proposalRepo->findById($proposalId);

        if (!$proposal) {
            return Response::error('Proposal not found', 404);
        }

        $data = $request->all();

        $validator = Validator::make($data, [
            'status' => 'required|in:pending,approved,rejected',
        ], [
            'status.required' => 'The status field is required.',
            'status.in' => 'The status must be one of: pending, approved, rejected.',
        ]);

        if ($validator->fails()) {
            return Response::validationError($validator->errors());
        }

        $oldStatus = $proposal->status;
        $newStatus = $data['status'];

        $db->beginTransaction();
        try {
            $proposal = $proposalRepo->update($proposalId, ['status' => $newStatus]);

            $db->commit();

            CacheHelper::forgetProposalRelated($cache, $proposalId);

            // Queue notification job if status changed
            if ($oldStatus !== $newStatus) {
                $queue = $app->getQueue();
                $queue->push('default', new SendProposalStatusChangedNotificationJob($proposalId, $oldStatus, $newStatus));
            }

            if ($broadcaster && $oldStatus !== $newStatus) {
                // Broadcast to: proposals (admin/reviewer), proposals.{id} (specific), and user.{owner_id} (speaker)
                $channels = ['private-proposals', 'private-proposals.' . $proposalId];
                
                // Also broadcast to the proposal owner's user channel so speakers get notified
                if ($proposal->user_id) {
                    $channels[] = 'private-user.' . $proposal->user_id;
                }
                
                $broadcaster->safeBroadcast(
                    $channels,
                    '.ProposalStatusChanged',
                    [
                        'proposal_id' => $proposal->id,
                        'new_status' => $newStatus,
                        'old_status' => $oldStatus,
                        'proposal' => $proposal->toArray(),
                        'message' => "Proposal '{$proposal->title}' status changed from {$oldStatus} to {$newStatus}",
                    ],
                    $user->id,
                    $proposalId
                );
            }

            return Response::success('Proposal status updated successfully', ['proposal' => $proposal->toArray()]);
        } catch (\Exception $e) {
            $db->rollBack();
            error_log('Error updating proposal status: ' . $e->getMessage());
            return Response::error('Failed to update proposal status', 500);
        }
    }
}
