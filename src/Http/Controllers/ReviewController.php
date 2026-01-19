<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Bootstrap\App;
use App\Http\Request;
use App\Http\Response;
use App\Jobs\SendProposalReviewedNotificationJob;
use App\Repositories\ReviewRepository;
use App\Repositories\ProposalRepository;
use App\Helpers\CacheHelper;
use App\Validation\Validator;

final class ReviewController
{
    public function ratingOptions(): Response
    {
        $ratings = [
            ['value' => 1, 'label' => '1 - Poor'],
            ['value' => 2, 'label' => '2 - Fair'],
            ['value' => 3, 'label' => '3 - Good'],
            ['value' => 4, 'label' => '4 - Very Good'],
            ['value' => 5, 'label' => '5 - Excellent'],
            ['value' => 10, 'label' => '10 - Outstanding'],
        ];

        return Response::success('Rating options retrieved successfully', ['ratings' => $ratings]);
    }

    public function index(Request $request): Response
    {
        $app = App::getInstance();
        $reviewRepo = new ReviewRepository($app->getDatabase());
        $proposalRepo = new ProposalRepository($app->getDatabase());

        $proposalId = (int)$request->route('proposal');
        $perPage = min((int)($request->get('per_page') ?? 10), 50);
        $page = (int)($request->get('page') ?? 1);

        $proposal = $proposalRepo->findById($proposalId);
        if (!$proposal) {
            return Response::error('Proposal not found', 404);
        }

        $result = $reviewRepo->findByProposal($proposalId, $perPage, $page);

        return Response::success('Reviews retrieved successfully', [
            'reviews' => array_map(fn($review) => $review->toArray(), $result['data']),
            'pagination' => [
                'current_page' => $result['current_page'],
                'last_page' => $result['last_page'],
                'per_page' => $result['per_page'],
                'total' => $result['total'],
            ],
        ]);
    }

    public function store(Request $request): Response
    {
        $app = App::getInstance();
        $db = $app->getDatabase();
        $cache = $app->getCache();
        $broadcaster = $app->getBroadcaster();

        $user = $request->user();
        if (!$user || (!$user->isReviewer())) {
            return Response::error('Unauthorized - Only reviewers can create reviews', 403);
        }

        $proposalId = (int)$request->route('proposal');
        $data = $request->all();

        $validator = Validator::make($data, [
            'rating' => 'required|in:1,2,3,4,5,10',
            'comment' => 'nullable|string',
        ], [
            'rating.required' => 'Please select a rating for this proposal.',
            'rating.in' => 'The rating must be one of: 1, 2, 3, 4, 5, 10.',
        ]);

        if ($validator->fails()) {
            return Response::validationError($validator->errors());
        }

        $reviewRepo = new ReviewRepository($db);
        $proposalRepo = new ProposalRepository($db);

        $proposal = $proposalRepo->findById($proposalId);
        if (!$proposal) {
            return Response::error('Proposal not found', 404);
        }

        // Check for duplicate review
        $existing = $reviewRepo->findByProposalAndReviewer($proposalId, $user->id);
        if ($existing) {
            return Response::error('You have already reviewed this proposal', 422);
        }

        $db->beginTransaction();
        try {
            $review = $reviewRepo->create([
                'proposal_id' => $proposalId,
                'reviewer_id' => $user->id,
                'rating' => (int)$data['rating'],
                'comment' => $data['comment'] ?? null,
            ]);

            $db->commit();

            CacheHelper::forgetProposalRelated($cache, $proposalId);
            CacheHelper::forgetTopRated($cache, 10);

            // Queue notification job
            $queue = $app->getQueue();
            $queue->push('default', new SendProposalReviewedNotificationJob($proposalId, $review->id));

            // Broadcast event (non-blocking, matches Laravel ProposalReviewed::broadcastWith)
            // Note: Laravel uses 'proposal.{id}' but frontend listens to 'proposals.{id}' (both supported in Laravel)
            if ($broadcaster) {
                $broadcaster->safeBroadcast(
                    ['private-proposals', 'private-proposals.' . $proposalId, 'private-user.' . $proposal->user_id],
                    '.proposal.reviewed',
                    [
                        'proposal' => ['id' => $proposal->id, 'title' => $proposal->title],
                        'review' => ['id' => $review->id, 'rating' => $review->rating, 'reviewer' => ['id' => $user->id, 'name' => $user->name]],
                        'message' => 'New review added to proposal: ' . $proposal->title,
                    ],
                    $user->id,
                    $proposalId
                );
            }

            return Response::success('Review created successfully', ['review' => $review->toArray()], 201);
        } catch (\Exception $e) {
            $db->rollBack();
            error_log('Error creating review: ' . $e->getMessage());
            return Response::error('Failed to create review', 500);
        }
    }

    public function show(Request $request): Response
    {
        $app = App::getInstance();
        $reviewRepo = new ReviewRepository($app->getDatabase());

        $reviewId = (int)$request->route('review');
        $review = $reviewRepo->findById($reviewId);

        if (!$review) {
            return Response::error('Review not found', 404);
        }

        return Response::success('Review retrieved successfully', ['review' => $review->toArray()]);
    }

    public function update(Request $request): Response
    {
        $app = App::getInstance();
        $db = $app->getDatabase();
        $cache = $app->getCache();

        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            return Response::error('Unauthorized - Only admins can update reviews', 403);
        }

        $reviewId = (int)$request->route('review');
        $data = $request->all();

        $validator = Validator::make($data, [
            'rating' => 'required|in:1,2,3,4,5,10',
            'comment' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return Response::validationError($validator->errors());
        }

        $reviewRepo = new ReviewRepository($db);

        $review = $reviewRepo->findById($reviewId);
        if (!$review) {
            return Response::error('Review not found', 404);
        }

        $db->beginTransaction();
        try {
            $updatedReview = $reviewRepo->update($reviewId, [
                'rating' => (int)$data['rating'],
                'comment' => $data['comment'] ?? null,
            ]);

            $db->commit();

            CacheHelper::forgetProposalRelated($cache, $review->proposal_id);
            CacheHelper::forgetTopRated($cache, 10);

            return Response::success('Review updated successfully', ['review' => $updatedReview->toArray()]);
        } catch (\Exception $e) {
            $db->rollBack();
            error_log('Error updating review: ' . $e->getMessage());
            return Response::error('Failed to update review', 500);
        }
    }
}
